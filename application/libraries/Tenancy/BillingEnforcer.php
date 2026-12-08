<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * BillingEnforcer — makes the subscription matter (stage S8).
 *
 * Until this existed, `tenants.status` changed only when an operator clicked
 * Suspend. A shop could stop paying and keep selling forever, which makes the
 * billing model decorative. This class is the missing clock:
 *
 *   paid period covers today        → active
 *   period ended, inside grace      → past_due, the shop keeps trading
 *   grace expired                   → suspended (TenantGate makes it read-only)
 *   a later payment covers today    → back to active, automatically
 *
 * The grace window is per-agreement (`subscriptions.grace_days`, 7 by default)
 * and is the same idea edus uses as ACTIVE → GRACE → EXPIRED, except the money
 * rule stays PaySync's: a period is only "paid" when an invoice settles it.
 *
 * It never deletes anything. A suspended shop can still sign in, read, report
 * and print (stage S3), which is the difference between a billing problem and
 * a data loss.
 *
 * Run daily by the worker (`php index.php worker enforce live`) or from the
 * console, with a dry run first.
 */
class BillingEnforcer
{
    /** Grace when an agreement does not carry one. */
    const DEFAULT_GRACE_DAYS = 7;

    /** @var CI_Controller */
    private $ci;

    /** @var CI_DB_driver registry */
    private $ll;

    public function __construct()
    {
        $this->ci = &get_instance();
        $this->ll = $this->ci->load->database('landlord', TRUE);
    }

    /**
     * Walk every business and apply the ladder.
     *
     * @param string $actor
     * @param bool   $dry_run
     * @return array{checked:int,dry_run:bool,actions:array}
     */
    public function run($actor = 'system', $dry_run = false)
    {
        $tenants = $this->ll
            ->where_in('status', array('active', 'suspended'))
            ->order_by('id', 'ASC')
            ->get('tenants')
            ->result();

        $actions = array();

        foreach ($tenants as $tenant) {
            $decision = $this->evaluate($tenant);

            if ($decision === null) {
                continue;
            }

            $decision['tenant_id']    = (int) $tenant->id;
            $decision['tenant_key']   = $tenant->tenant_key;
            $decision['business']     = $tenant->name;
            $decision['tenant_state'] = $tenant->status;

            $actions[] = $decision;

            if (!$dry_run) {
                $this->apply($tenant, $decision, $actor);
            }
        }

        return array(
            'checked'  => count($tenants),
            'dry_run'  => (bool) $dry_run,
            'actions'  => $actions,
        );
    }

    /**
     * What should happen to this business today?
     *
     * @param object $tenant
     * @return array|null null when there is nothing to say
     */
    private function evaluate($tenant)
    {
        $today = date('Y-m-d');

        $subscription = $this->current_agreement($tenant->id);
        $grace        = $subscription ? max(0, (int) $subscription->grace_days) : self::DEFAULT_GRACE_DAYS;

        if ($subscription && !empty($subscription->period_end)) {
            $anchor = $subscription->period_end;
            $source = 'subscription';
        } elseif ($subscription) {
            // An unpaid agreement has no dates by design (PlatformBilling):
            // the grace window runs from the day it was opened.
            $anchor = date('Y-m-d', strtotime($subscription->created_datetime
                . ' +' . $grace . ' days'));
            $source = 'unpaid_invoice';
        } elseif (!empty($tenant->trial_ends)) {
            $anchor = $tenant->trial_ends;
            $source = 'trial';
        } elseif (!empty($tenant->provisioned_at)) {
            $anchor = date('Y-m-d', strtotime($tenant->provisioned_at . ' +14 days'));
            $source = 'trial';
        } else {
            // Registered by hand and never provisioned: nothing to enforce.
            return null;
        }

        $days  = (int) floor((strtotime($anchor . ' 00:00:00') - strtotime($today . ' 00:00:00')) / 86400);
        $grace_until = date('Y-m-d', strtotime($anchor . ' +' . $grace . ' days'));

        /* Paid and in date — recover a business that was suspended for money. */
        if ($days >= 0) {
            if ($tenant->status === 'suspended') {
                return array(
                    'action'   => 'resume',
                    'source'   => $source,
                    'anchor'   => $anchor,
                    'days'     => $days,
                    'reason'   => 'Period paid through ' . $anchor . '; access restored.',
                    'subscription_id' => $subscription ? (int) $subscription->id : null,
                );
            }

            if ($subscription && $subscription->status === 'past_due' && $source === 'subscription') {
                return array(
                    'action'   => 'recovered',
                    'source'   => $source,
                    'anchor'   => $anchor,
                    'days'     => $days,
                    'reason'   => 'Within the paid period again (through ' . $anchor . ').',
                    'subscription_id' => (int) $subscription->id,
                );
            }

            // An agreement with no paid period stays past_due while the grace
            // window runs; it is not "recovered" until money buys a period.
            return null;
        }

        // Already off. Only a paid period brings a business back (handled above),
        // so there is nothing to repeat every night — and a manual suspension for
        // another reason is left alone rather than relabelled as billing.
        if ($tenant->status === 'suspended') {
            return null;
        }

        $overdue = -$days;

        /* Inside the grace window: warned, still trading. */
        if ($overdue <= $grace) {
            $reason = ($source === 'unpaid_invoice')
                ? 'Invoice not paid yet; grace until ' . $grace_until . '.'
                : 'Payment overdue since ' . $anchor . '; grace until ' . $grace_until . '.';

            $already = ($tenant->status_reason === $reason)
                && ($subscription === null || $subscription->status === 'past_due');

            if ($already) {
                return null;
            }

            return array(
                'action'   => 'grace',
                'source'   => $source,
                'anchor'   => $anchor,
                'days'     => $days,
                'reason'   => $reason,
                'subscription_id' => $subscription ? (int) $subscription->id : null,
            );
        }

        /* Grace over: read-only until money arrives. */
        return array(
            'action'   => 'suspend',
            'source'   => $source,
            'anchor'   => $anchor,
            'days'     => $days,
            'reason'   => 'Ended ' . $anchor . '; grace expired ' . $grace_until . '.',
            'subscription_id' => $subscription ? (int) $subscription->id : null,
        );
    }

    /**
     * @param object $tenant
     * @param array  $decision
     * @param string $actor
     */
    private function apply($tenant, array $decision, $actor)
    {
        $now = date('Y-m-d H:i:s');

        switch ($decision['action']) {
            case 'suspend':
                $this->ll->where('id', (int) $tenant->id)->update('tenants', array(
                    'status'           => 'suspended',
                    'status_reason'    => $this->trim($decision['reason'], 190),
                    'updated_datetime' => $now,
                ));

                if (!empty($decision['subscription_id'])) {
                    $this->ll->where('id', (int) $decision['subscription_id'])
                             ->update('subscriptions', array(
                                 'status'           => 'suspended',
                                 'updated_datetime' => $now,
                             ));
                }

                $this->audit('billing.suspended', $tenant, $decision, $actor);
                break;

            case 'grace':
                $this->ll->where('id', (int) $tenant->id)->update('tenants', array(
                    'status_reason'    => $this->trim($decision['reason'], 190),
                    'updated_datetime' => $now,
                ));

                if (!empty($decision['subscription_id'])) {
                    $this->ll->where('id', (int) $decision['subscription_id'])
                             ->update('subscriptions', array(
                                 'status'           => 'past_due',
                                 'updated_datetime' => $now,
                             ));
                }

                $this->audit('billing.grace', $tenant, $decision, $actor);
                break;

            case 'resume':
            case 'recovered':
                $this->ll->where('id', (int) $tenant->id)->update('tenants', array(
                    'status'           => 'active',
                    'status_reason'    => null,
                    'updated_datetime' => $now,
                ));

                if (!empty($decision['subscription_id'])) {
                    $this->ll->where('id', (int) $decision['subscription_id'])
                             ->update('subscriptions', array(
                                 'status'           => 'active',
                                 'updated_datetime' => $now,
                             ));
                }

                $this->audit('billing.' . $decision['action'], $tenant, $decision, $actor);
                break;
        }
    }

    /**
     * @param int $tenant_id
     * @return object|null
     */
    private function current_agreement($tenant_id)
    {
        return $this->ll
            ->where('tenant_id', (int) $tenant_id)
            ->where_in('status', array('trialing', 'active', 'past_due'))
            ->order_by('id', 'DESC')
            ->limit(1)
            ->get('subscriptions')
            ->row();
    }

    /**
     * @param string $action
     * @param object $tenant
     * @param array  $decision
     * @param string $actor
     */
    private function audit($action, $tenant, array $decision, $actor)
    {
        $this->ll->insert('landlord_audit', array(
            'actor_id'         => 0,
            'actor_email'      => $this->trim((string) $actor, 190),
            'action'           => $action,
            'target_type'      => 'tenant',
            'target_id'        => (int) $tenant->id,
            'detail'           => $decision['reason'] . ' (source: ' . $decision['source'] . ')',
            'ip'               => '',
            'user_agent'       => '',
            'created_datetime' => date('Y-m-d H:i:s'),
        ));
    }

    /**
     * @param string $value
     * @param int    $limit
     * @return string
     */
    private function trim($value, $limit)
    {
        $value = (string) $value;

        return strlen($value) > $limit ? substr($value, 0, $limit) : $value;
    }
}
