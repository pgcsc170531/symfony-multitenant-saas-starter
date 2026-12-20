<?php

declare(strict_types=1);

namespace App\Tests\Domain;

use App\Domain\ReportSignature;
use PHPUnit\Framework\TestCase;

/**
 * The mark on the printed day that lets a scanned paper be checked.
 *
 * What is pinned here is the shape of the guarantee: the same snapshot always
 * signs the same way (a reprint must not change the paper), any moved figure
 * breaks it, and another business's snapshot cannot pass with it.
 */
final class ReportSignatureTest extends TestCase
{
    private const SECRET = 'test-secret';

    /** @return array<string,mixed> one `daily_reports` row as the repository returns it */
    private function row(array $overrides = []): array
    {
        return array_merge([
            'id' => 41,
            'report_date' => '2026-12-20',
            'outlet_id' => 0,
            'created_datetime' => '2026-12-20 21:04:11',
            'total_sales' => 4500.0,
            'total_repayments' => 2175.0,
            'outstanding_balance' => 1450.0,
            'owed_by_customers' => 1450.0,
            'customer_deposits' => 1900.0,
        ], $overrides);
    }

    public function testTheSameSnapshotAlwaysSignsTheSameWay(): void
    {
        $first = ReportSignature::sign($this->row(), 'demo', self::SECRET);

        self::assertSame(ReportSignature::LENGTH, strlen($first));
        self::assertSame($first, ReportSignature::sign($this->row(), 'demo', self::SECRET));
        self::assertTrue(ReportSignature::matches($first, $this->row(), 'demo', self::SECRET));
    }

    public function testMoneyIsNormalisedSoFormattingCannotChangeTheMark(): void
    {
        // 4500 and "4,500.00" are the same figure to an accountant and to the
        // signature: the payload formats the number itself.
        $plain = ReportSignature::sign($this->row(), 'demo', self::SECRET);

        self::assertSame(
            $plain,
            ReportSignature::sign($this->row(['total_sales' => '4500.00']), 'demo', self::SECRET)
        );
    }

    public function testAMovedFigureBreaksTheMark(): void
    {
        $signed = ReportSignature::sign($this->row(), 'demo', self::SECRET);

        self::assertFalse(
            ReportSignature::matches($signed, $this->row(['total_sales' => 4500.01]), 'demo', self::SECRET)
        );
        self::assertFalse(
            ReportSignature::matches($signed, $this->row(['customer_deposits' => 0.0]), 'demo', self::SECRET)
        );
        self::assertFalse(
            ReportSignature::matches($signed, $this->row(['created_datetime' => '2026-12-20 21:04:12']), 'demo', self::SECRET)
        );
    }

    public function testAnotherBusinessOrAnotherSecretCannotReuseIt(): void
    {
        $signed = ReportSignature::sign($this->row(), 'demo', self::SECRET);

        self::assertFalse(ReportSignature::matches($signed, $this->row(), 'acme', self::SECRET));
        self::assertFalse(ReportSignature::matches($signed, $this->row(), 'demo', 'other-secret'));
    }

    public function testAnEmptyOrUppercaseValueIsHandledTheSameWay(): void
    {
        $signed = ReportSignature::sign($this->row(), 'demo', self::SECRET);

        self::assertTrue(
            ReportSignature::matches(strtoupper($signed), $this->row(), 'demo', self::SECRET),
            'a link typed in capitals still verifies'
        );
        self::assertFalse(ReportSignature::matches('', $this->row(), 'demo', self::SECRET));
    }
}
