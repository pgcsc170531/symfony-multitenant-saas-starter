<?php

namespace App\Domain;

/**
 * A basket and its money — the till's arithmetic, ported from `Pos::insertSale()`.
 *
 * This class holds NO database access and no side effects: it takes the lines and
 * the payment split, and answers the questions the sale needs answers to
 * (what is the discount, is it paid, does any line sell below cost, what is still
 * owed). That makes the money testable without a database, which is the only way a
 * till's maths can be *proved* rather than assumed.
 *
 * The rules below are deliberately identical to the legacy code. Where they differ
 * by being stricter, the comment says so and why.
 */
final class Sale
{
    public const DEBIT_METHOD_ID = '6';

    /** @var array<int,array{code:string,price:float,qty:float,set:string}> */
    public readonly array $lines;

    /** Sum of price × qty per line — the "sub total" the till shows. */
    public readonly float $subTotal;

    public readonly float $totalQty;

    /**
     * @param array<int,array<string,mixed>> $lines
     *
     * @throws SaleRefused when the basket cannot be priced
     */
    public function __construct(
        array $lines,
        public readonly string $discountRaw = '',
        public readonly float $grandTotal = 0.0,
        public readonly float $tax = 0.0,
        public readonly string $customerId = '0',
        public readonly string $paidBy = '',
        public readonly float $paidCash = 0.0,
        public readonly float $paidPos = 0.0,
        public readonly float $paidBank = 0.0,
        public readonly float $depositUsed = 0.0,
        public readonly string $returnChange = '',
        public readonly string $cardNumber = '',
        public readonly string $cheque = '',
        public readonly string $walkInName = '',
        public readonly string $suspendId = '0',
    ) {
        $clean = [];
        $subTotal = 0.0;
        $qty = 0.0;

        foreach ($lines as $line) {
            $code = trim((string) ($line['code'] ?? ''));

            if ($code === '') {
                continue;   // the legacy loop also skips empty rows
            }

            $price = round((float) ($line['price'] ?? 0), 4);
            $qtyLine = round((float) ($line['qty'] ?? 0), 4);

            if ($qtyLine <= 0) {
                throw new SaleRefused("Quantity for $code must be more than zero.");
            }

            if ($price < 0) {
                throw new SaleRefused("Price for $code cannot be negative.");
            }

            $clean[] = [
                'code' => $code,
                'price' => $price,
                'qty' => $qtyLine,
                'set' => trim((string) ($line['set'] ?? '')),
            ];

            $subTotal += $price * $qtyLine;
            $qty += $qtyLine;
        }

        if ($clean === []) {
            throw new SaleRefused('Add at least one product before taking payment.');
        }

        $this->lines = $clean;
        $this->subTotal = round($subTotal, 2);
        $this->totalQty = round($qty, 3);
    }

    /**
     * The discount in money.
     *
     * The till sends either an amount ("250") or a percentage ("10%") — both shapes
     * are accepted here, and a percentage is taken off the SUM OF THE LINES, which is
     * exactly what the legacy code does (it re-sums the posted lines rather than
     * trusting the posted sub total).
     */
    public function discountAmount(): float
    {
        $raw = trim($this->discountRaw);

        if ($raw === '') {
            return 0.0;
        }

        if (str_contains($raw, '%')) {
            $pct = (float) str_replace('%', '', $raw);

            return round($this->subTotal * ($pct / 100), 2);
        }

        return round((float) $raw, 2);
    }

    public function isPercentageDiscount(): bool
    {
        return str_contains(trim($this->discountRaw), '%');
    }

    /**
     * What the customer actually has to pay.
     *
     * The till posts this figure, so it is the authoritative one — but it must be
     * consistent with the basket. "Do not change the business logic" is not a licence
     * to file a total that does not match the items: a mismatch means the till's own
     * arithmetic is wrong, and it is refused here instead of being written down as
     * truth (see `assertInternallyConsistent()`).
     */
    public function payable(): float
    {
        return round($this->grandTotal, 2);
    }

    public function expectedPayable(): float
    {
        return round($this->subTotal - $this->discountAmount() + $this->tax, 2);
    }

    /** Sum of every tender offered, exactly as the legacy code adds them up. */
    public function allPaid(): float
    {
        return round($this->paidCash + $this->paidPos + $this->paidBank + $this->depositUsed, 2);
    }

    /** '1' = fully paid, '0' = open (debit or partial). The column's own meaning. */
    public function vtStatus(): string
    {
        return $this->allPaid() >= $this->payable() ? '1' : '0';
    }

    public function isFullyPaid(): bool
    {
        return $this->vtStatus() === '1';
    }

    public function unpaid(): float
    {
        return max(0.0, round($this->payable() - $this->allPaid(), 2));
    }

    public function isDebit(): bool
    {
        return $this->paidBy === self::DEBIT_METHOD_ID;
    }

    /**
     * The first line priced under its purchase cost — or null when every line is
     * at or above cost. Port of `Pos::_first_line_below_cost()`.
     *
     * @param  array<string,array{name:string,cost:float}> $costs product code => name + purchase price
     * @return array{code:string,name:string,cost:float,price:float}|null
     */
    public function firstLineBelowCost(array $costs): ?array
    {
        foreach ($this->lines as $line) {
            $product = $costs[$line['code']] ?? null;

            if ($product === null) {
                continue;   // unknown product: not our business to judge here
            }

            $cost = (float) $product['cost'];

            if ($cost > 0 && $line['price'] < $cost) {
                return [
                    'code' => $line['code'],
                    'name' => (string) $product['name'],
                    'cost' => $cost,
                    'price' => $line['price'],
                ];
            }
        }

        return null;
    }

    /**
     * The discount floor: a sale may reduce profit, never turn into a loss.
     * Port of `Pos::_discount_below_cost()` — including the 0.004 tolerance that
     * absorbs a rounded cent.
     *
     * @param  array<string,array{name:string,cost:float}> $costs
     * @return array{cost:float,net:float,max:float}|null
     */
    public function discountBelowCost(array $costs): ?array
    {
        $cost = 0.0;

        foreach ($this->lines as $line) {
            $product = $costs[$line['code']] ?? null;

            if ($product !== null) {
                $cost += (float) $product['cost'] * $line['qty'];
            }
        }

        if ($cost <= 0) {
            return null;   // nothing on file to protect
        }

        $net = $this->subTotal - $this->discountAmount();

        if ($net + 0.004 < $cost) {
            return [
                'cost' => round($cost, 2),
                'net' => round($net, 2),
                'max' => max(0.0, round($this->subTotal - $cost, 2)),
            ];
        }

        return null;
    }

    /**
     * The basket must add up before a single row is written.
     *
     * A till that posts a total its own lines do not support would create an order
     * whose receipt and whose items disagree — the one inconsistency a shop cannot
     * untangle later. A 1-cent tolerance covers the till's own rounding.
     */
    public function assertInternallyConsistent(): void
    {
        $expected = $this->expectedPayable();
        $posted = $this->payable();

        if (abs($expected - $posted) > 0.01) {
            throw new SaleRefused(sprintf(
                'The total (%s) does not match the items (%s). Nothing was saved — reload the till and try again.',
                number_format($posted, 2),
                number_format($expected, 2)
            ));
        }
    }

    /**
     * How much of the customer's credit this sale may use.
     *
     * Credit pays for what this sale is worth and no more; anything left over stays
     * on the account instead of being swallowed (the ledger debit written for this
     * sale mirrors the same figure, so the two can never diverge).
     */
    public function cappedDeposit(float $availableCredit): float
    {
        $credit = max(0.0, $availableCredit);
        $used = max(0.0, $this->depositUsed);

        return round(min($used, $credit, $this->payable()), 2);
    }
}
