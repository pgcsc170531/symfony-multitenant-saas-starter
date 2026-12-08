<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Dunning — the reminders nobody was sending (landlord tier, stage S9).
 *
 * Ported from edus's `SubscriptionRemindersCommand`, which already survived the
 * two mistakes this kind of job makes:
 *
 *   1. It runs twice (two cron entries, a retry, a manual click) and emails the
 *      customer twice. Guarded here per invoice per day through
 *      `billing_notices` AND `invoices.last_reminder_at`, so either one alone
 *      is enough to stop a duplicate.
 *   2. It reminds about the wrong thing. A shop is told its period is ending
 *      (T-14 / T-7 / T-1) only while it is still valid, and is chased for money
 *      only once the invoice is actually due.
 *
 * It never suspends anything. `BillingEnforcer` owns that, and keeps owning it:
 * a reminder job that can also cut a customer off is a job nobody dares run.
 */
class Dunning
{
    /** Days before expiry that trigger a renewal notice (edus's schedule). */
    const RENEWAL_DAYS = array(14, 7, 1);

    /** Days after the due date for the three chase stages. */
    const CHASE_DAYS = array(0, 3, 7);

    /** @var CI_Controller */
    private $ci;

    /** @var CI_DB_driver */
    private $ll;

    /** @var BillingSettings */
    private $settings;

    /** @var BillingNotifier */
    private $notifier;

    public function __construct()
    {
        $this->ci = &get_instance();
        $this->ll = $this->ci->load->database('landlord', TRUE);

        $this->ci->load->model('landlord/Invoice_model', 'invoices');

        require_once APPPATH . 'libraries/Tenancy/BillingSettings.php';
        require_once APPPATH . 'libraries/Tenancy/BillingNotifier.php';

        $this->settings = new BillingSettings();
        $this->notifier = new BillingNotifier();
    }

    /**
     * @return bool
     */
    public function transport_ready()
    {
        return $this->notifier->transport_ready();
    }

    /**
     * @param bool $dry_run when true, report what would be sent and send nothing
     * @return array{enabled:bool,transport:bool,actions:array,counts:array}
     */
    public function run($dry_run = false)
    {
        $enabled = $this->settings->flag('reminders_enabled');

        if (!$enabled) {
            return array(
                'enabled'   => false,
                'transport' => $this->notifier->transport_ready(),
                'actions'   => array(),
                'counts'    => array('renewal' => 0, 'chase' => 0, 'skipped' => 0),
            );
        }

        $actions = array('renewal' => 0, 'chase' => 0, 'skipped' => 0);
        $list    = array();

        $list = array_merge($list, $this->renewals($dry_run, $actions));
        $list = array_merge($list, $this->trials($dry_run, $actions));
        $list = array_merge($list, $this->chases($dry_run, $actions));

        return array(
            'enabled'   => true,
            'transport' => $this->notifier->transport_ready(),
            'actions'   => $list,
            'counts'    => $actions,
        );
    }

    /* ===================================================================== */
    /* "Your period ends on …"                                               */
    /* ===================================================================== */

    /**
     * @param bool  $dry
     * @param array $counts
     * @return array
     */
    private function renewals($dry, array &$counts)
    {
        $out = array();

        foreach (self::RENEWAL_DAYS as $days) {
            $target = date('Y-m-d', strtotime('+' . $days . ' days'));

            $rows = $this->ll->query(
                'SELECT t.*, s.id AS subscription_id, s.period_end, s.plan_name, s.price_snapshot, s.billing_cycle'
                . ' FROM subscriptions s INNER JOIN tenants t ON t.id = s.tenant_id'
                . ' WHERE s.status IN (\'trialing\',\'active\',\'past_due\')'
                . '   AND s.period_end = ?'
                . '   AND t.status = \'active\'',
                array($target)
            )->result();

            foreach ($rows as $tenant) {
                $notice = 'renewal_t' . $days;

                if ($this->notifier->recently_sent($tenant->id, $notice, null, 20)) {
                    $counts['skipped']++;
                    $out[] = $this->line($tenant, $notice, 'skipped', 'Already reminded today');
                    continue;
                }

                $action = $this->line($tenant, $notice, 'would_send',
                    'Period ends ' . $tenant->period_end . ' (' . $days . ' day(s))');

                if (!$dry) {
                    $result = $this->notifier->send(
                        $tenant,
                        $notice,
                        'Your ' . APP_BRAND . ' period ends in ' . $days . ' day' . ($days === 1 ? '' : 's'),
                        $this->notifier->body(
                            'Your period ends on ' . $tenant->period_end,
                            array(
                                'Hello ' . $this->first_name($tenant) . ',',
                                'Your ' . $tenant->plan_name . ' plan on ' . APP_BRAND . ' renews in '
                                . $days . ' day' . ($days === 1 ? '' : 's') . '. Renewing before the end date keeps '
                                . 'your shop, your records and your staff accounts exactly as they are.',
                                'If you have already paid, thank you — you can ignore this message.',
                            ),
                            array(
                                'Business'    => $tenant->name,
                                'Plan'        => $tenant->plan_name,
                                'Period ends' => $tenant->period_end,
                                'Amount'      => $this->money($tenant->price_snapshot),
                            ),
                            'Open billing',
                            $this->shop_url($tenant->tenant_key, '/subscription')
                        ),
                        null
                    );

                    $action['result'] = $result['status'];
                    $action['detail'] = $result['detail'];

                    if ($result['ok']) {
                        $counts['renewal']++;
                    } else {
                        $counts['skipped']++;
                    }
                }

                $out[] = $action;
            }
        }

        return $out;
    }

    /* ===================================================================== */
    /* "Your trial ends on …"                                                */
    /* ===================================================================== */

    /**
     * A trial is not an agreement, so `renewals()` cannot see it: a shop that
     * has never paid has `trial_ends` and no subscription row. T-7 and T-1 are
     * the two moments where a reminder changes what happens next.
     *
     * @param bool  $dry
     * @param array $counts
     * @return array
     */
    private function trials($dry, array &$counts)
    {
        $out = array();

        foreach (array(7, 1) as $days) {
            $target = date('Y-m-d', strtotime('+' . $days . ' days'));

            $rows = $this->ll->query(
                'SELECT t.* FROM tenants t'
                . ' WHERE t.status = \'active\' AND t.trial_ends = ?'
                . '   AND NOT EXISTS (SELECT 1 FROM subscriptions s'
                . '        WHERE s.tenant_id = t.id AND s.status IN (\'trialing\',\'active\',\'past_due\'))',
                array($target)
            )->result();

            foreach ($rows as $tenant) {
                $notice = 'trial_t' . $days;

                if ($this->notifier->recently_sent($tenant->id, $notice, null, 20)) {
                    $counts['skipped']++;
                    continue;
                }

                $action = $this->line($tenant, $notice, 'would_send',
                    'Trial ends ' . $tenant->trial_ends . ' (' . $days . ' day(s))');

                if (!$dry) {
                    $result = $this->notifier->send(
                        $tenant,
                        $notice,
                        'Your ' . APP_BRAND . ' trial ends in ' . $days . ' day' . ($days === 1 ? '' : 's'),
                        $this->notifier->body(
                            'Your trial ends on ' . $tenant->trial_ends,
                            array(
                                'Hello ' . $this->first_name($tenant) . ',',
                                'Your free trial of ' . APP_BRAND . ' ends in ' . $days . ' day'
                                . ($days === 1 ? '' : 's') . '. Everything you have entered stays yours, and
'
                                . 'settling a plan keeps the shop, the staff accounts and the records exactly as they are.',
                                'Reply to this message or call us and we will agree the plan that fits.',
                            ),
                            array(
                                'Business'   => $tenant->name,
                                'Trial ends' => $tenant->trial_ends,
                            ),
                            'Open billing',
                            $this->shop_url($tenant->tenant_key, '/subscription')
                        ),
                        null
                    );

                    $action['result'] = $result['status'];
                    $action['detail'] = $result['detail'];

                    if ($result['ok']) {
                        $counts['renewal']++;
                    } else {
                        $counts['skipped']++;
                    }
                }

                $out[] = $action;
            }
        }

        return $out;
    }

    /* ===================================================================== */
    /* "Invoice … is due"                                                    */
    /* ===================================================================== */

    /**
     * @param bool  $dry
     * @param array $counts
     * @return array
     */
    private function chases($dry, array &$counts)
    {
        $out = array();

        $rows = $this->ll->query(
            'SELECT i.*, t.name, t.tenant_key, t.contact_email, t.contact_name, t.id AS tenant_id'
            . ' FROM invoices i INNER JOIN tenants t ON t.id = i.tenant_id'
            . ' WHERE i.status = \'issued\' AND (i.total - i.amount_paid) > 0'
            . '   AND i.due_date <= CURDATE()'
            . ' ORDER BY i.due_date ASC'
        )->result();

        $today = strtotime(date('Y-m-d'));

        foreach ($rows as $invoice) {
            $late = (int) round(($today - strtotime($invoice->due_date . ' 00:00:00')) / 86400);

            // Highest stage whose threshold has passed.
            $stage = 0;
            foreach (self::CHASE_DAYS as $index => $threshold) {
                if ($late >= $threshold) {
                    $stage = $index + 1;
                }
            }

            if ($stage < 1) {
                continue;
            }

            $already = (int) $invoice->reminder_stage;

            if ($stage <= $already) {
                $counts['skipped']++;
                continue;
            }

            if (!empty($invoice->last_reminder_at)
                && substr((string) $invoice->last_reminder_at, 0, 10) === date('Y-m-d')) {
                $counts['skipped']++;
                continue;
            }

            $tenant = (object) array(
                'id'            => $invoice->tenant_id,
                'name'          => $invoice->name,
                'tenant_key'    => $invoice->tenant_key,
                'contact_email' => $invoice->contact_email,
                'contact_name'  => $invoice->contact_name,
            );

            $outstanding = round((float) $invoice->total - (float) $invoice->amount_paid, 2);
            $notice      = 'invoice_chase_' . $stage;

            $action = $this->line($tenant, $notice, 'would_send',
                $invoice->invoice_no . ' — ' . $this->money($outstanding) . ' outstanding, ' . $late . ' day(s) late');

            if (!$dry) {
                $result = $this->notifier->send(
                    $tenant,
                    $notice,
                    ($stage === 1 ? 'Invoice ' : 'Reminder: invoice ') . $invoice->invoice_no
                        . ' — ' . $this->money($outstanding) . ' outstanding',
                    $this->notifier->body(
                        $stage === 1 ? 'Invoice ' . $invoice->invoice_no . ' is due' : 'A reminder about invoice ' . $invoice->invoice_no,
                        array(
                            'Hello ' . $this->first_name($tenant) . ',',
                            $stage === 1
                                ? 'Invoice ' . $invoice->invoice_no . ' for ' . $tenant->name . ' is due today.'
                                : 'Invoice ' . $invoice->invoice_no . ' was due on ' . $invoice->due_date
                                  . ' and is still open.',
                            'You can settle it by bank transfer using the reference below, or pay online and keep '
                            . 'selling without interruption.',
                        ),
                        array_merge(array(
                            'Business'    => $tenant->name,
                            'Invoice'     => $invoice->invoice_no,
                            'Due date'    => $invoice->due_date,
                            'Outstanding' => $this->money($outstanding),
                        ), $this->bank_facts()),
                        'View the invoice',
                        $this->shop_url($tenant->tenant_key, '/subscription')
                    ),
                    (int) $invoice->id
                );

                $action['result'] = $result['status'];
                $action['detail'] = $result['detail'];

                if ($result['status'] === 'sent') {
                    $counts['chase']++;
                } else {
                    $counts['skipped']++;
                }

                // Advance the stage even when the transport is missing: the
                // console shows the skipped row, and a later SMTP fix must not
                // replay seven days of email in one minute.
                $this->ll->where('id', (int) $invoice->id)->update('invoices', array(
                    'reminder_stage'   => (int) $stage,
                    'last_reminder_at' => date('Y-m-d H:i:s'),
                ));
            }

            $out[] = $action;
        }

        return $out;
    }

    /* ===================================================================== */

    /**
     * @return array<string,string>
     */
    public function bank_facts()
    {
        $facts = array();
        $lines = $this->settings->bank_lines();

        foreach ($lines as $line) {
            $parts = explode(':', $line, 2);
            if (count($parts) === 2) {
                $facts[trim($parts[0])] = trim($parts[1]);
            }
        }

        return $facts;
    }

    /**
     * @param object $tenant
     * @param string $notice
     * @param string $result
     * @param string $detail
     * @return array
     */
    private function line($tenant, $notice, $result, $detail)
    {
        return array(
            'tenant' => isset($tenant->tenant_key) ? $tenant->tenant_key : '',
            'business' => isset($tenant->name) ? $tenant->name : '',
            'notice' => $notice,
            'result' => $result,
            'detail' => $detail,
        );
    }

    /**
     * @param object $tenant
     * @return string
     */
    private function first_name($tenant)
    {
        $name = isset($tenant->contact_name) ? trim((string) $tenant->contact_name) : '';

        if ($name === '') {
            return $tenant->name;
        }

        $parts = preg_split('/\s+/', $name);

        return $parts[0];
    }

    /**
     * @param float|string $amount
     * @return string
     */
    private function money($amount)
    {
        return $this->settings->get('currency', 'NGN') . ' ' . number_format((float) $amount, 2);
    }

    /**
     * @param string $key
     * @param string $path
     * @return string
     */
    private function shop_url($key, $path)
    {
        $base   = getenv('SP_BASE_DOMAIN');
        $base   = ($base === false || $base === '') ? 'salepoint.ng' : $base;
        $scheme = getenv('SP_ENV') === 'production' ? 'https' : 'http';

        return $scheme . '://' . $key . '.' . $base . $path;
    }
}
