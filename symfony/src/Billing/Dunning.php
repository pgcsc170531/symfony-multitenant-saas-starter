<?php

declare(strict_types=1);

namespace App\Billing;

use App\Tenancy\Registry;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * F7.3 — dunning: the reminders nobody was sending.
 *
 * Port of `application/libraries/Tenancy/Dunning.php` (stage S9), which itself
 * came from edus's `SubscriptionRemindersCommand` and already survived the two
 * mistakes this kind of job makes:
 *
 *   1. It runs twice (two cron entries, a retry, a manual click) and emails the
 *      customer twice. Guarded per notice per day through `billing_notices` AND
 *      `invoices.last_reminder_at`, so either one alone stops the duplicate.
 *   2. It reminds about the wrong thing. A shop is told its period is ending
 *      (T-14 / T-7 / T-1) only while it is still valid, and is chased for money
 *      only once the invoice is actually due.
 *
 * It never suspends anything. `BillingEnforcer` owns that and keeps owning it:
 * a reminder job that can also cut a customer off is a job nobody dares run.
 *
 * Three notices, twelve days apart at most:
 *   renewal_t14 · renewal_t7 · renewal_t1   the paid period is ending
 *   trial_t7 · trial_t1                     the free trial is ending
 *   invoice_chase_1/2/3                     an issued invoice is due / late
 */
final class Dunning
{
    /** Days before expiry that trigger a renewal notice. */
    public const RENEWAL_DAYS = [14, 7, 1];

    /** Days before a trial ends: the two moments that change what happens next. */
    public const TRIAL_SOON_DAYS = [7, 1];

    /** Days after the due date for the three chase stages. */
    public const CHASE_DAYS = [0, 3, 7];

    public function __construct(
        private readonly Registry $registry,
        private readonly BillingSettings $settings,
        private readonly BillingNotifier $notifier,
        #[Autowire('%env(SP_BRAND)%')] private readonly string $brand,
    ) {
    }

    private function db(): Connection
    {
        return $this->registry->landlordConnection();
    }

    /**
     * Which chase stage a late invoice is on today (0 = not chased yet, 3 = the
     * last one).
     *
     * Pure on purpose: the threshold arithmetic is the part that goes wrong, and
     * it can be tested without a database.
     */
    public static function chaseStage(int $daysLate): int
    {
        $stage = 0;

        foreach (self::CHASE_DAYS as $index => $threshold) {
            if ($daysLate >= $threshold) {
                $stage = $index + 1;
            }
        }

        return $stage;
    }

    /**
     * Walk every business that should be reminded, and say what happened.
     *
     * @param bool $dryRun when true, report what would be sent and send nothing
     *
     * @return array{enabled:bool,actions:array<int,array<string,string>>,counts:array<string,int>}
     */
    public function run(bool $dryRun = false, string $today = ''): array
    {
        $counts = ['renewal' => 0, 'chase' => 0, 'skipped' => 0];

        if (!$this->settings->flag('reminders_enabled')) {
            return ['enabled' => false, 'actions' => [], 'counts' => $counts];
        }

        $today = $today !== '' ? $today : date('Y-m-d');

        $actions = array_merge(
            $this->renewals($today, $dryRun, $counts),
            $this->trials($today, $dryRun, $counts),
            $this->chases($today, $dryRun, $counts)
        );

        // A dry run sends nothing, so the live counters stay at zero — the
        // summary still has to say what WOULD go out, or the report reads as
        // "nothing to remind anybody about" on a day with six reminders.
        if ($dryRun) {
            $counts = ['renewal' => 0, 'chase' => 0, 'skipped' => 0];

            foreach ($actions as $action) {
                if ($action['result'] === 'skipped') {
                    $counts['skipped']++;
                } elseif (str_starts_with((string) $action['notice'], 'invoice_chase_')) {
                    $counts['chase']++;
                } else {
                    $counts['renewal']++;
                }
            }
        }

        return ['enabled' => true, 'actions' => $actions, 'counts' => $counts];
    }

    /**
     * The **Send reminder** button on a console row: one business, one message,
     * right now.
     *
     * It is deliberately NOT a second rule: the notice it picks is the one the
     * daily job would pick (period ending → renewal, trial ending → trial), and
     * it goes through the same `recentlySent` guard, so pressing the button
     * three times sends one email.
     *
     * @param array<string,mixed> $tenant
     *
     * @return array{ok:bool,notice:string,detail:string}
     */
    public function remindTenant(array $tenant, bool $dryRun = false, string $today = ''): array
    {
        $today = $today !== '' ? $today : date('Y-m-d');
        $tenantId = (int) ($tenant['id'] ?? 0);

        if ($tenantId <= 0) {
            return ['ok' => false, 'notice' => '', 'detail' => 'No such business.'];
        }

        if (!$this->settings->flag('reminders_enabled')) {
            return ['ok' => false, 'notice' => '', 'detail' => 'Reminders are switched off in the billing settings.'];
        }

        $subscription = $this->db()->fetchAssociative(
            'SELECT id, status, period_end, plan_name, price_snapshot, billing_cycle'
            . ' FROM subscriptions WHERE tenant_id = ?'
            . "   AND status IN ('trialing','active','past_due')"
            . ' ORDER BY id DESC LIMIT 1',
            [$tenantId]
        );

        if ($subscription !== false && !empty($subscription['period_end'])) {
            $periodEnd = (string) $subscription['period_end'];
            $days = $this->daysUntil($periodEnd, $today);

            if ($days < 0) {
                return ['ok' => false, 'notice' => '', 'detail' => 'That period has already ended — the ladder deals with it.'];
            }

            if ($days > 14) {
                return ['ok' => false, 'notice' => '', 'detail' => 'That period ends on ' . $periodEnd . '; nothing to remind yet.'];
            }

            $notice = 'renewal_reminder';

            if ($this->notifier->recentlySent($tenantId, $notice, null, 20)) {
                return ['ok' => true, 'notice' => $notice, 'detail' => 'Already reminded today.'];
            }

            if ($dryRun) {
                return ['ok' => true, 'notice' => $notice, 'detail' => 'Period ends ' . $periodEnd . ' (' . $days . ' day(s))'];
            }

            $result = $this->notifier->send(
                $tenant,
                $notice,
                'Your ' . $this->brand . ' period ends in ' . $days . ' day' . ($days === 1 ? '' : 's'),
                $this->notifier->body(
                    'Your period ends on ' . $periodEnd,
                    [
                        'Hello ' . $this->firstName($tenant) . ',',
                        'Your ' . ($subscription['plan_name'] ?? 'plan') . ' plan on ' . $this->brand
                        . ' renews in ' . $days . ' day' . ($days === 1 ? '' : 's') . '. Renewing before the end date '
                        . 'keeps your shop, your records and your staff accounts exactly as they are.',
                        'If you have already paid, thank you — you can ignore this message.',
                    ],
                    [
                        'Business' => (string) ($tenant['name'] ?? ''),
                        'Period ends' => $periodEnd,
                        'Amount' => $this->money($subscription['price_snapshot'] ?? 0),
                    ],
                    'Open billing',
                    $this->notifier->shopUrl($tenant, '/subscription')
                )
            );

            return ['ok' => $result['ok'], 'notice' => $notice, 'detail' => $result['detail']];
        }

        // No agreement: a trial is the only other thing that can end.
        if (!empty($tenant['trial_ends'])) {
            $trialEnd = (string) $tenant['trial_ends'];
            $days = $this->daysUntil($trialEnd, $today);

            if ($days < 0 || $days > 14) {
                return ['ok' => false, 'notice' => '', 'detail' => 'The trial ends on ' . $trialEnd . '; nothing to remind yet.'];
            }

            $notice = 'trial_reminder';

            if ($this->notifier->recentlySent($tenantId, $notice, null, 20)) {
                return ['ok' => true, 'notice' => $notice, 'detail' => 'Already reminded today.'];
            }

            if ($dryRun) {
                return ['ok' => true, 'notice' => $notice, 'detail' => 'Trial ends ' . $trialEnd . ' (' . $days . ' day(s))'];
            }

            $result = $this->notifier->send(
                $tenant,
                $notice,
                'Your ' . $this->brand . ' trial ends in ' . $days . ' day' . ($days === 1 ? '' : 's'),
                $this->notifier->body(
                    'Your trial ends on ' . $trialEnd,
                    [
                        'Hello ' . $this->firstName($tenant) . ',',
                        'Your free trial of ' . $this->brand . ' ends in ' . $days . ' day'
                        . ($days === 1 ? '' : 's') . '. Everything you have entered stays yours, and settling a '
                        . 'plan keeps the shop, the staff accounts and the records exactly as they are.',
                        'Reply to this message or call us and we will agree the plan that fits.',
                    ],
                    [
                        'Business' => (string) ($tenant['name'] ?? ''),
                        'Trial ends' => $trialEnd,
                    ],
                    'Open billing',
                    $this->notifier->shopUrl($tenant, '/subscription')
                )
            );

            return ['ok' => $result['ok'], 'notice' => $notice, 'detail' => $result['detail']];
        }

        return ['ok' => false, 'notice' => '', 'detail' => 'Nothing is ending on this business.'];
    }

    /** Days from `$today` to `$date` (negative when the date has passed). */
    private function daysUntil(string $date, string $today): int
    {
        return (int) round(
            ((int) strtotime($date . ' 00:00:00') - (int) strtotime($today . ' 00:00:00')) / 86400
        );
    }

    /* ------------------------------------------------------------------ renewals */

    /**
     * "Your period ends on …" at T-14, T-7 and T-1 — only while the shop is
     * still `active` and its agreement is still one of the live states.
     *
     * @param array<string,int> $counts
     *
     * @return array<int,array<string,string>>
     */
    private function renewals(string $today, bool $dryRun, array &$counts): array
    {
        $out = [];

        foreach (self::RENEWAL_DAYS as $days) {
            $target = date('Y-m-d', (int) strtotime($today . ' +' . $days . ' days'));

            $rows = $this->db()->fetchAllAssociative(
                'SELECT t.*, s.id AS subscription_id, s.period_end, s.plan_name,'
                . '       s.price_snapshot, s.billing_cycle'
                . ' FROM subscriptions s INNER JOIN tenants t ON t.id = s.tenant_id'
                . " WHERE s.status IN ('trialing','active','past_due')"
                . '   AND s.period_end = ?'
                . "   AND t.status = 'active'",
                [$target]
            );

            foreach ($rows as $tenant) {
                $notice = 'renewal_t' . $days;

                if ($this->notifier->recentlySent((int) $tenant['id'], $notice, null, 20)) {
                    $counts['skipped']++;
                    $out[] = $this->line($tenant, $notice, 'skipped', 'Already reminded today');

                    continue;
                }

                $action = $this->line(
                    $tenant,
                    $notice,
                    'would_send',
                    'Period ends ' . $tenant['period_end'] . ' (' . $days . ' day(s))'
                );

                if (!$dryRun) {
                    $result = $this->notifier->send(
                        $tenant,
                        $notice,
                        'Your ' . $this->brand . ' period ends in ' . $days . ' day' . ($days === 1 ? '' : 's'),
                        $this->notifier->body(
                            'Your period ends on ' . $tenant['period_end'],
                            [
                                'Hello ' . $this->firstName($tenant) . ',',
                                'Your ' . $tenant['plan_name'] . ' plan on ' . $this->brand . ' renews in '
                                . $days . ' day' . ($days === 1 ? '' : 's') . '. Renewing before the end date keeps '
                                . 'your shop, your records and your staff accounts exactly as they are.',
                                'If you have already paid, thank you — you can ignore this message.',
                            ],
                            [
                                'Business' => (string) $tenant['name'],
                                'Plan' => (string) $tenant['plan_name'],
                                'Period ends' => (string) $tenant['period_end'],
                                'Amount' => $this->money($tenant['price_snapshot']),
                            ],
                            'Open billing',
                            $this->notifier->shopUrl($tenant, '/subscription')
                        )
                    );

                    $action = $this->record($action, $result, $counts, 'renewal');
                }

                $out[] = $action;
            }
        }

        return $out;
    }

    /* -------------------------------------------------------------------- trials */

    /**
     * "Your trial ends on …" at T-7 and T-1. A trial is not an agreement, so
     * `renewals()` cannot see it: a shop that has never paid has `trial_ends`
     * and no subscription row.
     *
     * @param array<string,int> $counts
     *
     * @return array<int,array<string,string>>
     */
    private function trials(string $today, bool $dryRun, array &$counts): array
    {
        $out = [];

        foreach (self::TRIAL_SOON_DAYS as $days) {
            $target = date('Y-m-d', (int) strtotime($today . ' +' . $days . ' days'));

            $rows = $this->db()->fetchAllAssociative(
                'SELECT t.* FROM tenants t'
                . " WHERE t.status = 'active' AND t.trial_ends = ?"
                . '   AND NOT EXISTS (SELECT 1 FROM subscriptions s'
                . "        WHERE s.tenant_id = t.id AND s.status IN ('trialing','active','past_due'))",
                [$target]
            );

            foreach ($rows as $tenant) {
                $notice = 'trial_t' . $days;

                if ($this->notifier->recentlySent((int) $tenant['id'], $notice, null, 20)) {
                    $counts['skipped']++;

                    continue;
                }

                $action = $this->line(
                    $tenant,
                    $notice,
                    'would_send',
                    'Trial ends ' . $tenant['trial_ends'] . ' (' . $days . ' day(s))'
                );

                if (!$dryRun) {
                    $result = $this->notifier->send(
                        $tenant,
                        $notice,
                        'Your ' . $this->brand . ' trial ends in ' . $days . ' day' . ($days === 1 ? '' : 's'),
                        $this->notifier->body(
                            'Your trial ends on ' . $tenant['trial_ends'],
                            [
                                'Hello ' . $this->firstName($tenant) . ',',
                                'Your free trial of ' . $this->brand . ' ends in ' . $days . ' day'
                                . ($days === 1 ? '' : 's') . '. Everything you have entered stays yours, and '
                                . 'settling a plan keeps the shop, the staff accounts and the records exactly as they are.',
                                'Reply to this message or call us and we will agree the plan that fits.',
                            ],
                            [
                                'Business' => (string) $tenant['name'],
                                'Trial ends' => (string) $tenant['trial_ends'],
                            ],
                            'Open billing',
                            $this->notifier->shopUrl($tenant, '/subscription')
                        )
                    );

                    $action = $this->record($action, $result, $counts, 'renewal');
                }

                $out[] = $action;
            }
        }

        return $out;
    }

    /* ------------------------------------------------------------------- chases */

    /**
     * An issued invoice with money still owed, due today or earlier: chase on
     * the day it is due, again three days late, and once more a week late — and
     * never twice on the same day, and never the same stage twice.
     *
     * @param array<string,int> $counts
     *
     * @return array<int,array<string,string>>
     */
    private function chases(string $today, bool $dryRun, array &$counts): array
    {
        $out = [];

        $rows = $this->db()->fetchAllAssociative(
            'SELECT i.*, t.name, t.tenant_key, t.contact_email, t.contact_name, t.id AS tenant_id'
            . ' FROM invoices i INNER JOIN tenants t ON t.id = i.tenant_id'
            . " WHERE i.status = 'issued' AND (i.total - i.amount_paid) > 0"
            . '   AND i.due_date <= ?'
            . ' ORDER BY i.due_date ASC',
            [$today]
        );

        foreach ($rows as $invoice) {
            $late = (int) round(
                ((int) strtotime($today . ' 00:00:00') - (int) strtotime((string) $invoice['due_date'] . ' 00:00:00')) / 86400
            );

            $stage = self::chaseStage($late);

            if ($stage < 1) {
                continue;
            }

            if ($stage <= (int) $invoice['reminder_stage']) {
                $counts['skipped']++;

                continue;
            }

            if (!empty($invoice['last_reminder_at'])
                && substr((string) $invoice['last_reminder_at'], 0, 10) === $today
            ) {
                $counts['skipped']++;

                continue;
            }

            $tenant = [
                'id' => (int) $invoice['tenant_id'],
                'name' => (string) $invoice['name'],
                'tenant_key' => (string) $invoice['tenant_key'],
                'contact_email' => (string) ($invoice['contact_email'] ?? ''),
                'contact_name' => (string) ($invoice['contact_name'] ?? ''),
            ];

            $outstanding = round((float) $invoice['total'] - (float) $invoice['amount_paid'], 2);
            $notice = 'invoice_chase_' . $stage;

            $action = $this->line(
                $tenant,
                $notice,
                'would_send',
                $invoice['invoice_no'] . ' — ' . $this->money($outstanding) . ' outstanding, ' . $late . ' day(s) late'
            );

            if (!$dryRun) {
                $result = $this->notifier->send(
                    $tenant,
                    $notice,
                    ($stage === 1 ? 'Invoice ' : 'Reminder: invoice ') . $invoice['invoice_no']
                        . ' — ' . $this->money($outstanding) . ' outstanding',
                    $this->notifier->body(
                        $stage === 1
                            ? 'Invoice ' . $invoice['invoice_no'] . ' is due'
                            : 'A reminder about invoice ' . $invoice['invoice_no'],
                        [
                            'Hello ' . $this->firstName($tenant) . ',',
                            $stage === 1
                                ? 'Invoice ' . $invoice['invoice_no'] . ' for ' . $tenant['name'] . ' is due today.'
                                : 'Invoice ' . $invoice['invoice_no'] . ' was due on ' . $invoice['due_date']
                                  . ' and is still open.',
                            'You can settle it by bank transfer using the reference below, or pay online and keep '
                            . 'selling without interruption.',
                        ],
                        $this->facts(array_merge([
                            'Business' => (string) $tenant['name'],
                            'Invoice' => (string) $invoice['invoice_no'],
                            'Due date' => (string) $invoice['due_date'],
                            'Outstanding' => $this->money($outstanding),
                        ])),
                        'View the invoice',
                        $this->notifier->shopUrl($tenant, '/subscription')
                    ),
                    (int) $invoice['id']
                );

                $action = $this->record($action, $result, $counts, 'chase', 'sent');

                // Advance the stage even when the transport is missing: the
                // console shows the skipped row, and a later SMTP fix must not
                // replay seven days of email in one minute.
                $this->db()->update('invoices', [
                    'reminder_stage' => $stage,
                    'last_reminder_at' => date('Y-m-d H:i:s'),
                ], ['id' => (int) $invoice['id']]);
            }

            $out[] = $action;
        }

        return $out;
    }

    /* ------------------------------------------------------------------ helpers */

    /** @return array<string,string> the bank lines as label => value */
    private function facts(array $base): array
    {
        foreach ($this->settings->bankLines() as $line) {
            $parts = explode(':', $line, 2);

            if (\count($parts) === 2) {
                $base[trim($parts[0])] = trim($parts[1]);
            }
        }

        return $base;
    }

    /**
     * @param array<string,string>                    $action
     * @param array{ok:bool,status:string,detail:string} $result
     * @param array<string,int>                       $counts
     *
     * @return array<string,string>
     */
    private function record(array $action, array $result, array &$counts, string $bucket, string $when = 'sent'): array
    {
        $action['result'] = $result['status'];
        $action['detail'] = $result['detail'];

        if ($result['status'] === $when) {
            $counts[$bucket]++;
        } else {
            $counts['skipped']++;
        }

        return $action;
    }

    /** @param array<string,mixed> $tenant @return array<string,string> */
    private function line(array $tenant, string $notice, string $result, string $detail): array
    {
        return [
            'tenant' => (string) ($tenant['tenant_key'] ?? ''),
            'business' => (string) ($tenant['name'] ?? ''),
            'notice' => $notice,
            'result' => $result,
            'detail' => $detail,
        ];
    }

    /** @param array<string,mixed> $tenant */
    private function firstName(array $tenant): string
    {
        $name = trim((string) ($tenant['contact_name'] ?? ''));

        if ($name === '') {
            return (string) ($tenant['name'] ?? 'there');
        }

        return (string) preg_split('/\s+/', $name)[0];
    }

    private function money(mixed $amount): string
    {
        return $this->settings->get('currency', 'NGN') . ' ' . number_format((float) $amount, 2);
    }
}
