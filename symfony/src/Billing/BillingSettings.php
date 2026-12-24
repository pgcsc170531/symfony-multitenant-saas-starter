<?php

declare(strict_types=1);

namespace App\Billing;

use App\Tenancy\Registry;
use Doctrine\DBAL\Connection;

/**
 * F7.2 — the platform's own billing settings (registry `landlord_settings`).
 *
 * Port of `application/libraries/Tenancy/BillingSettings.php`. The VAT rate, the
 * payment term, the currency and the bank lines an invoice prints are the
 * PLATFORM's, never a business's `site_setting` — the same separation PaySync
 * keeps between an organisation's profile and the landlord's billing desk.
 *
 * Every read falls back to the legacy default, so a registry that has never
 * opened the settings screen still raises a correct invoice (VAT 0, 7 days,
 * NGN) instead of failing on a missing row.
 */
final class BillingSettings
{
    /** @var array<string,string> the legacy defaults (`BillingSettings::defaults()`) */
    private const DEFAULTS = [
        'company_name' => 'Salepoint',
        'company_address' => '',
        'company_phone' => '0806 662 0283',
        'company_email' => 'billing@salepoint.ng',
        'bank_name' => '',
        'bank_account_name' => '',
        'bank_account_number' => '',
        'vat_rate' => '0',
        'due_days' => '7',
        'grace_days' => '7',
        'trial_days' => '14',
        // How far ahead a renewal PROPOSAL is raised for review (never sent).
        'renewal_lead_days' => '30',
        'reminders_enabled' => '1',
        'online_payments' => '0',
        'currency' => 'NGN',
        'gateway_fee_percent' => '0',
        'gateway_fee_flat' => '0',
    ];

    /** @var array<string,string>|null */
    private ?array $values = null;

    public function __construct(private readonly Registry $registry)
    {
    }

    private function db(): Connection
    {
        return $this->registry->landlordConnection();
    }

    public function get(string $key, mixed $default = null): string
    {
        $all = $this->all();

        if (isset($all[$key]) && $all[$key] !== '') {
            return $all[$key];
        }

        return $default === null ? '' : (string) $default;
    }

    public function int(string $key): int
    {
        return (int) $this->get($key, '0');
    }

    public function decimal(string $key): float
    {
        return (float) $this->get($key, '0');
    }

    public function flag(string $key): bool
    {
        return $this->get($key, '0') === '1';
    }

    /**
     * Write a set of settings (the `/landlord/billing` screen).
     *
     * Only the keys the caller names are touched, so a form that shows four of
     * the fifteen settings cannot silently reset the other eleven. The memoised
     * copy is dropped so the same request reads back what it just wrote.
     *
     * @param array<string,string> $values key => value
     */
    public function put(array $values): int
    {
        $now = date('Y-m-d H:i:s');
        $written = 0;

        foreach ($values as $key => $value) {
            $key = trim((string) $key);

            if ($key === '' || preg_match('/^[a-z0-9_]{1,64}$/', $key) !== 1) {
                continue;
            }

            $this->db()->executeStatement(
                'INSERT INTO landlord_settings (skey, svalue, updated_datetime) VALUES (?, ?, ?)'
                . ' ON DUPLICATE KEY UPDATE svalue = VALUES(svalue), updated_datetime = VALUES(updated_datetime)',
                [$key, (string) $value, $now]
            );

            $written++;
        }

        $this->values = null;

        return $written;
    }

    /** @return array<string,string> */
    public function all(): array
    {
        if ($this->values !== null) {
            return $this->values;
        }

        $values = self::DEFAULTS;

        try {
            foreach ($this->db()->fetchAllAssociative('SELECT skey, svalue FROM landlord_settings') as $row) {
                $values[(string) $row['skey']] = (string) $row['svalue'];
            }
        } catch (\Throwable) {
            // A registry without the settings table is a fresh install: the
            // defaults are the answer, not an exception on the invoice screen.
        }

        return $this->values = $values;
    }

    /**
     * The invoice footer: who to pay and how. Empty lines are dropped, so a
     * platform with no bank details prints nothing rather than a label with a
     * blank next to it — which is exactly how money gets sent to the wrong
     * account.
     *
     * @return array<int,string>
     */
    public function bankLines(): array
    {
        $lines = [];

        $holder = $this->get('bank_account_name');
        $name = $this->get('bank_name');
        $number = $this->get('bank_account_number');

        if ($holder !== '') {
            $lines[] = 'Account name: ' . $holder;
        }
        if ($name !== '') {
            $lines[] = 'Bank: ' . $name;
        }
        if ($number !== '') {
            $lines[] = 'Account number: ' . $number;
        }

        return $lines;
    }
}
