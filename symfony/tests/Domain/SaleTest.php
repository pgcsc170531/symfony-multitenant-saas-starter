<?php

namespace App\Tests\Domain;

use App\Domain\Sale;
use App\Domain\SaleRefused;
use PHPUnit\Framework\TestCase;

/**
 * The till's arithmetic, proved without a database.
 *
 * Every case here was first reproduced by hand against BOTH applications (a real
 * sale through `Pos::insertSale` and the same sale through `POST /api/pos/sale`,
 * compared row by row). They are pinned here so a future edit cannot quietly move
 * the price floor, the discount floor or the "is it paid" rule.
 */
final class SaleTest extends TestCase
{
    /** DEMO001: purchase 1000, retail 1500 — the demo shop's product. */
    private const COSTS = ['DEMO001' => ['name' => 'Demo Product', 'cost' => 1000.0]];

    private function sale(array $overrides = []): Sale
    {
        return new Sale(
            lines: $overrides['lines'] ?? [['code' => 'DEMO001', 'price' => 1500, 'qty' => 1]],
            discountRaw: $overrides['discount'] ?? '',
            grandTotal: $overrides['total'] ?? 1500.0,
            tax: $overrides['tax'] ?? 0.0,
            customerId: $overrides['customer'] ?? '46',
            paidBy: $overrides['paid_by'] ?? '1',
            paidCash: $overrides['paid'] ?? 1500.0,
            paidPos: $overrides['paid_pos'] ?? 0.0,
            paidBank: $overrides['paid_bank'] ?? 0.0,
            depositUsed: $overrides['deposit'] ?? 0.0,
        );
    }

    public function testSubTotalIsPriceTimesQuantity(): void
    {
        $sale = $this->sale(['lines' => [
            ['code' => 'DEMO001', 'price' => 1500, 'qty' => 2],
            ['code' => 'DEMO001', 'price' => 1400, 'qty' => 1],
        ], 'total' => 4400.0, 'paid' => 4400.0]);

        self::assertSame(4400.0, $sale->subTotal);
        self::assertSame(3.0, $sale->totalQty);
    }

    public function testPercentageDiscountIsTakenOffTheLines(): void
    {
        // 10 % of 1500 = 150 → 1350 payable.
        $sale = $this->sale(['discount' => '10%', 'total' => 1350.0, 'paid' => 1350.0]);

        self::assertSame(150.0, $sale->discountAmount());
        self::assertSame(1350.0, $sale->expectedPayable());
        self::assertTrue($sale->isPercentageDiscount());
    }

    public function testAmountDiscountIsTakenAsMoney(): void
    {
        $sale = $this->sale(['discount' => '100', 'total' => 1400.0, 'paid' => 1400.0]);

        self::assertSame(100.0, $sale->discountAmount());
        self::assertFalse($sale->isPercentageDiscount());
    }

    public function testAFullyPaidSaleIsPaid(): void
    {
        $sale = $this->sale();

        self::assertSame('1', $sale->vtStatus());
        self::assertSame(0.0, $sale->unpaid());
    }

    public function testAPartlyPaidSaleIsOpenAndCarriesTheDifference(): void
    {
        $sale = $this->sale(['paid' => 500.0]);

        self::assertSame('0', $sale->vtStatus());
        self::assertSame(1000.0, $sale->unpaid());
    }

    public function testEveryTenderCountsTowardsPaid(): void
    {
        $sale = $this->sale(['paid' => 500.0, 'paid_pos' => 400.0, 'paid_bank' => 350.0, 'deposit' => 250.0]);

        self::assertSame(1500.0, $sale->allPaid());
        self::assertTrue($sale->isFullyPaid());
    }

    public function testAPriceBelowCostIsRefused(): void
    {
        $sale = $this->sale(['lines' => [['code' => 'DEMO001', 'price' => 900, 'qty' => 1]], 'total' => 900.0, 'paid' => 900.0]);

        $hit = $sale->firstLineBelowCost(self::COSTS);

        self::assertNotNull($hit);
        self::assertSame(1000.0, $hit['cost']);
        self::assertSame(900.0, $hit['price']);
    }

    public function testAPriceEqualToCostIsAllowed(): void
    {
        $sale = $this->sale(['lines' => [['code' => 'DEMO001', 'price' => 1000, 'qty' => 1]], 'total' => 1000.0, 'paid' => 1000.0]);

        self::assertNull($sale->firstLineBelowCost(self::COSTS));
    }

    public function testADiscountThatWouldSellBelowCostIsRefused(): void
    {
        // 600 off 1500 leaves 900, under the 1000 cost.
        $sale = $this->sale(['discount' => '600', 'total' => 900.0, 'paid' => 900.0]);

        $hit = $sale->discountBelowCost(self::COSTS);

        self::assertNotNull($hit);
        self::assertSame(500.0, $hit['max']);   // the most this basket may take off
    }

    public function testADiscountDownToCostIsAllowed(): void
    {
        $sale = $this->sale(['discount' => '500', 'total' => 1000.0, 'paid' => 1000.0]);

        self::assertNull($sale->discountBelowCost(self::COSTS));
    }

    public function testATotalThatDoesNotMatchTheLinesIsRefused(): void
    {
        $sale = $this->sale(['total' => 1200.0, 'paid' => 1200.0]);

        $this->expectException(SaleRefused::class);

        $sale->assertInternallyConsistent();
    }

    public function testACentOfRoundingIsTolerated(): void
    {
        $sale = $this->sale(['total' => 1500.01, 'paid' => 1500.01]);

        $sale->assertInternallyConsistent();
        self::assertTrue(true);
    }

    public function testAnEmptyBasketIsRefused(): void
    {
        $this->expectException(SaleRefused::class);

        new Sale(lines: [], grandTotal: 0.0);
    }

    public function testAZeroQuantityLineIsRefused(): void
    {
        $this->expectException(SaleRefused::class);

        new Sale(lines: [['code' => 'DEMO001', 'price' => 1500, 'qty' => 0]]);
    }

    public function testDepositIsCappedByCreditAndByTheSaleValue(): void
    {
        $sale = $this->sale(['deposit' => 400.0]);

        // Only 250 of credit exists.
        self::assertSame(250.0, $sale->cappedDeposit(250.0));
        // Ample credit, but the sale is only worth 1500.
        self::assertSame(400.0, $sale->cappedDeposit(9999.0));
        // No credit at all.
        self::assertSame(0.0, $sale->cappedDeposit(0.0));
        // A negative deposit is not a deposit.
        self::assertSame(0.0, $this->sale(['deposit' => -50.0])->cappedDeposit(100.0));
    }
}
