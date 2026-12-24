<?php

declare(strict_types=1);

namespace App\Billing;

use App\Mail\Mailer;
use App\Tenancy\Registry;

/**
 * F7.2 — billing email, with a row for every attempt.
 *
 * Port of `application/libraries/Tenancy/BillingNotifier.php`. Deliberately
 * small: one HTML body builder, the `Mailer` seam, and a row in
 * `billing_notices` for every try — so "did we tell them?" is a query, not a
 * memory.
 *
 * FAILS GENTLY, NEVER SILENTLY. A business with no email on file, or a box
 * without a mail transport, records the notice as `skipped` with the reason and
 * the console shows that row. Nothing here may throw into a request that is
 * otherwise doing useful work — the money matters more than the email about it,
 * which is PaySync's rule for its own notifier.
 */
final class BillingNotifier
{
    public function __construct(
        private readonly Registry $registry,
        private readonly Mailer $mailer,
        private readonly string $brand,
        private readonly string $baseDomain,
    ) {
    }

    /**
     * Send one notice and record the attempt.
     *
     * @param  array<string,mixed> $tenant tenants row (contact_email, name, tenant_key)
     * @return array{ok:bool,status:string,detail:string}
     */
    public function send(array $tenant, string $notice, string $subject, string $bodyHtml, ?int $invoiceId = null): array
    {
        $to = trim((string) ($tenant['contact_email'] ?? ''));

        if ($to === '' || filter_var($to, \FILTER_VALIDATE_EMAIL) === false) {
            return $this->log($tenant, $notice, '', 'skipped', 'No billing email on this business.', $invoiceId);
        }

        try {
            $sent = $this->mailer->send($to, $subject, $bodyHtml, $this->brand, 'billing@' . $this->baseDomain);
        } catch (\Throwable $e) {
            return $this->log($tenant, $notice, $to, 'failed', substr($e->getMessage(), 0, 255), $invoiceId);
        }

        return $this->log(
            $tenant,
            $notice,
            $to,
            $sent ? 'sent' : 'failed',
            $sent ? 'Delivered to ' . $to : 'The mail transport refused the message.',
            $invoiceId
        );
    }

    /**
     * True when this notice already went out for this invoice inside the window
     * — the guard that stops two workers emailing twice.
     */
    public function recentlySent(int $tenantId, string $notice, ?int $invoiceId = null, int $hours = 20): bool
    {
        $sql = 'SELECT COUNT(*) FROM billing_notices WHERE tenant_id = ? AND notice = ?'
            . ' AND created_datetime >= ?';
        $params = [$tenantId, $notice, date('Y-m-d H:i:s', time() - ($hours * 3600))];

        if ($invoiceId === null) {
            $sql .= ' AND invoice_id IS NULL';
        } else {
            $sql .= ' AND invoice_id = ?';
            $params[] = $invoiceId;
        }

        return (int) $this->registry->landlordConnection()->fetchOne($sql, $params) > 0;
    }

    /**
     * A plain, brand-neutral HTML body. Deliberately inline styles: email
     * clients cannot be trusted with a stylesheet.
     *
     * @param array<int,string>    $paragraphs
     * @param array<string,string> $facts label => value
     */
    public function body(string $title, array $paragraphs, array $facts = [], string $ctaLabel = '', string $ctaUrl = ''): string
    {
        $e = static fn (string $v): string => htmlspecialchars($v, \ENT_QUOTES, 'UTF-8');

        $html = '<div style="font:15px/1.6 -apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;color:#0f172a;max-width:560px;margin:0 auto;padding:24px">';
        $html .= '<p style="margin:0 0 4px;font-size:11px;letter-spacing:.16em;text-transform:uppercase;color:#0f766e">' . $e($this->brand) . '</p>';
        $html .= '<h1 style="margin:0 0 16px;font-size:22px;line-height:1.25">' . $e($title) . '</h1>';

        foreach ($paragraphs as $paragraph) {
            $html .= '<p style="margin:0 0 12px;color:#334155">' . nl2br($e($paragraph)) . '</p>';
        }

        if ($facts !== []) {
            $html .= '<table style="width:100%;border-collapse:collapse;margin:16px 0;font-size:14px">';

            foreach ($facts as $label => $value) {
                $html .= '<tr><td style="padding:6px 0;color:#64748b">' . $e((string) $label) . '</td>'
                    . '<td style="padding:6px 0;text-align:right;font-weight:600">' . $e((string) $value) . '</td></tr>';
            }

            $html .= '</table>';
        }

        if ($ctaLabel !== '' && $ctaUrl !== '') {
            $html .= '<p style="margin:20px 0"><a href="' . $e($ctaUrl) . '" style="display:inline-block;'
                . 'background:#0f766e;color:#fff;text-decoration:none;padding:12px 20px;border-radius:8px;'
                . 'font-weight:700">' . $e($ctaLabel) . '</a></p>';
        }

        $html .= '<p style="margin:24px 0 0;font-size:12px;color:#94a3b8">' . $e($this->brand) . '.ng &middot; 0806 662 0283</p>';
        $html .= '</div>';

        return $html;
    }

    /** @param array<string,mixed> $tenant */
    public function shopUrl(array $tenant, string $path = '/subscription'): string
    {
        $scheme = str_starts_with($this->baseDomain, 'localhost') ? 'http' : 'https';

        return $scheme . '://' . (string) $tenant['tenant_key'] . '.' . $this->baseDomain . $path;
    }

    /**
     * @param  array<string,mixed> $tenant
     * @return array{ok:bool,status:string,detail:string}
     */
    private function log(array $tenant, string $notice, string $to, string $status, string $detail, ?int $invoiceId): array
    {
        try {
            $this->registry->landlordConnection()->insert('billing_notices', [
                'tenant_id' => (int) ($tenant['id'] ?? 0),
                'invoice_id' => empty($invoiceId) ? null : $invoiceId,
                'notice' => substr($notice, 0, 60),
                'channel' => 'email',
                'sent_to' => substr($to, 0, 190),
                'status' => $status,
                'detail' => $detail === '' ? null : substr($detail, 0, 255),
                'created_datetime' => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable) {
            // A registry we cannot write to must not fail the money path.
        }

        return ['ok' => $status === 'sent', 'status' => $status, 'detail' => $detail];
    }
}
