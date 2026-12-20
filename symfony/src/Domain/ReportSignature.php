<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * The mark that lets a scanned paper prove where it came from.
 *
 * A printed report cannot carry a live token — a reprint of the same day must
 * come out identical — so the signature is derived from the snapshot itself:
 * the business, the day, the outlet, the compiled row and its headline figures.
 * Recompiling the day produces a new signature, which is honest: the paper that
 * was handed over is no longer the paper on file.
 *
 * Nothing secret is printed. The value is a truncated HMAC, and the verifier
 * page recomputes it from the stored row and compares with hash_equals().
 */
final class ReportSignature
{
    /** Characters of the hex digest that are printed in the link. */
    public const LENGTH = 24;

    /**
     * @param array<string,mixed> $report one `daily_reports` row
     */
    public static function sign(array $report, string $tenantKey, string $secret): string
    {
        $payload = implode('|', [
            'daily-report',
            $tenantKey,
            (string) ($report['report_date'] ?? ''),
            (string) ($report['outlet_id'] ?? '0'),
            (string) ($report['id'] ?? ''),
            (string) ($report['created_datetime'] ?? ''),
            self::money($report['total_sales'] ?? 0),
            self::money($report['total_repayments'] ?? 0),
            self::money($report['outstanding_balance'] ?? 0),
            self::money($report['owed_by_customers'] ?? 0),
            self::money($report['customer_deposits'] ?? 0),
        ]);

        return substr(hash_hmac('sha256', $payload, $secret), 0, self::LENGTH);
    }

    /**
     * @param array<string,mixed> $report
     */
    public static function matches(string $given, array $report, string $tenantKey, string $secret): bool
    {
        if ($given === '') {
            return false;
        }

        return hash_equals(self::sign($report, $tenantKey, $secret), strtolower($given));
    }

    private static function money(mixed $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
