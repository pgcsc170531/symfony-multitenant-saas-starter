<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Commercial settings for the platform (landlord tier, stage S9).
 *
 * What an operator must be able to change WITHOUT a deploy: the days until an
 * invoice is due, the grace window, the trial length, the VAT rate, the bank
 * details printed on every invoice, and whether online payment is offered.
 * This is the same split PaySync's `PaymentOptions` / `TransferPricing` make:
 * the commercial decision lives in the database, the SECRET lives in the
 * environment.
 *
 * Secrets are deliberately absent here. `PAYSTACK_PUBLIC_KEY` and
 * `PAYSTACK_SECRET_KEY` are read from the environment by
 * `Tenancy/Paystack.php`, so a database dump can never leak a live key.
 *
 * Every read is a handful of rows cached for the request; every write goes
 * through `save()`, which whitelists keys and validates ranges, so a typo in a
 * form cannot set a grace period of -400 days.
 */
class BillingSettings
{
    /** @var CI_Controller */
    private $ci;

    /** @var CI_DB_driver */
    private $ll;

    /** @var array|null request cache */
    private $values = null;

    /** Keys an operator may write, with the type used to validate them. */
    private $writable = array(
        'company_name'        => 'text',
        'company_address'     => 'text',
        'company_phone'       => 'text',
        'company_email'       => 'email',
        'bank_name'           => 'text',
        'bank_account_name'   => 'text',
        'bank_account_number' => 'text',
        'vat_rate'            => 'decimal',
        'due_days'            => 'int',
        'grace_days'          => 'int',
        'trial_days'          => 'int',
        'reminders_enabled'   => 'bool',
        'online_payments'     => 'bool',
        'currency'            => 'currency',
        'gateway_fee_percent' => 'decimal',
        'gateway_fee_flat'    => 'decimal',
    );

    public function __construct()
    {
        $this->ci = &get_instance();
        $this->ll = $this->ci->load->database('landlord', TRUE);
    }

    /**
     * @param string $key
     * @param mixed  $default
     * @return string
     */
    public function get($key, $default = null)
    {
        $all = $this->all();

        if (isset($all[$key]) && $all[$key] !== '') {
            return $all[$key];
        }

        return $default === null ? '' : $default;
    }

    /**
     * @return int
     */
    public function int($key)
    {
        return (int) $this->get($key, '0');
    }

    /**
     * @return float
     */
    public function decimal($key)
    {
        return (float) $this->get($key, '0');
    }

    /**
     * @return bool
     */
    public function flag($key)
    {
        return $this->get($key, '0') === '1';
    }

    /**
     * @return array<string,string>
     */
    public function all()
    {
        if ($this->values !== null) {
            return $this->values;
        }

        $values = $this->defaults();

        if ($this->ll->table_exists('landlord_settings')) {
            foreach ($this->ll->get('landlord_settings')->result() as $row) {
                $values[$row->skey] = $row->svalue;
            }
        }

        $this->values = $values;

        return $values;
    }

    /**
     * Save a subset of the writable keys. Unknown keys are ignored (not an
     * error: the form posts the whole settings object).
     *
     * @param array $input
     * @return array{ok:bool,message:string,saved:int}
     */
    public function save(array $input)
    {
        $saved = 0;

        foreach ($this->writable as $key => $type) {
            if (!array_key_exists($key, $input)) {
                continue;
            }

            $value = $this->clean($type, $input[$key]);

            if ($value === null) {
                return array('ok' => false, 'message' => 'The value for “' . $key . '” is not valid.', 'saved' => 0);
            }

            $this->ll->query(
                'INSERT INTO landlord_settings (skey, svalue, updated_datetime) VALUES (?, ?, NOW())'
                . ' ON DUPLICATE KEY UPDATE svalue = VALUES(svalue), updated_datetime = NOW()',
                array($key, $value)
            );

            $saved++;
        }

        $this->values = null;

        return array('ok' => true, 'message' => $saved . ' setting(s) saved.', 'saved' => $saved);
    }

    /**
     * The invoice footer: who to pay and how. Empty lines are dropped, so a
     * platform with no bank details prints nothing rather than a label with a
     * blank next to it, which is exactly how money gets sent to the wrong
     * account.
     *
     * @return array<int,string>
     */
    public function bank_lines()
    {
        $lines = array();

        $name   = $this->get('bank_name');
        $holder = $this->get('bank_account_name');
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

    /**
     * How a bank payer should quote the invoice.
     *
     * @param string $invoice_no
     * @return string
     */
    public function payment_reference_hint($invoice_no)
    {
        return 'Use ' . $invoice_no . ' as the transfer reference.';
    }

    /**
     * @return array<string,string>
     */
    private function defaults()
    {
        return array(
            'company_name'        => defined('APP_BRAND') ? APP_BRAND : 'Salepoint',
            'company_address'     => '',
            'company_phone'       => '0806 662 0283',
            'company_email'       => 'billing@salepoint.ng',
            'bank_name'           => '',
            'bank_account_name'   => '',
            'bank_account_number' => '',
            'vat_rate'            => '0',
            'due_days'            => '7',
            'grace_days'          => '7',
            'trial_days'          => '14',
            'reminders_enabled'   => '1',
            'online_payments'     => '0',
            'currency'            => 'NGN',
            'gateway_fee_percent' => '0',
            'gateway_fee_flat'    => '0',
        );
    }

    /**
     * @param string $type
     * @param mixed  $raw
     * @return string|null null when invalid
     */
    private function clean($type, $raw)
    {
        $raw = is_scalar($raw) ? trim((string) $raw) : '';

        switch ($type) {
            case 'int':
                if ($raw === '' || !preg_match('/^\d{1,3}$/', $raw)) {
                    return null;
                }

                return (string) (int) $raw;

            case 'decimal':
                if ($raw === '' || !is_numeric($raw) || (float) $raw < 0 || (float) $raw > 1000000) {
                    return null;
                }

                return number_format((float) $raw, 2, '.', '');

            case 'bool':
                return $raw === '1' ? '1' : '0';

            case 'currency':
                $raw = strtoupper($raw);

                return preg_match('/^[A-Z]{3}$/', $raw) ? $raw : null;

            case 'email':
                if ($raw === '') {
                    return '';
                }

                return filter_var($raw, FILTER_VALIDATE_EMAIL) ? $raw : null;

            default:
                return substr($raw, 0, 255);
        }
    }
}
