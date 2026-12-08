<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Subscriptions (landlord tier).
 *
 * One row = one sold period, carrying a snapshot of the plan's name and price
 * at the moment it was sold. A renewal or plan change INSERTS a new row; it
 * never edits an old one, so what a customer paid last year stays readable.
 *
 * THE PERIOD STARTS WHEN THE MONEY IS RECORDED, NOT WHEN THE INVOICE IS RAISED.
 * A new agreement opens `past_due` with NO dates; its invoice states the period
 * the payment will buy, and `settle_period()` copies that onto the subscription
 * when the transfer is entered. A period that began on an unpaid invoice would
 * sell the customer less than the term they are paying for — resolved the same
 * way as the PaySync reference (OrganisationBilling::assignPlan + Settlement).
 *
 * `status` is the COMMERCIAL state and is deliberately separate from
 * `tenants.status` (operational): a tenant can be active and overdue, or
 * provisioned and never billed.
 *
 * Stage S4.
 */
class Subscription_model extends CI_Model
{
    /** @var CI_DB_driver */
    protected $ll;

    /** Statuses that mean "an agreement is in play". */
    private static $open_statuses = array('trialing', 'active', 'past_due', 'suspended');

    public function __construct()
    {
        parent::__construct();
        $this->ll = $this->load->database('landlord', TRUE);
    }

    /**
     * The tenant's current agreement: the latest period, paid or awaiting
     * payment (what the detail page shows). An unpaid agreement has no dates,
     * so it sorts by id rather than by a NULL period end.
     *
     * @param int $tenant_id
     * @return object|null
     */
    public function current($tenant_id)
    {
        return $this->ll
            ->where('tenant_id', (int) $tenant_id)
            ->where_in('status', self::$open_statuses)
            ->order_by('COALESCE(period_end, \'9999-12-31\')', 'DESC', false)
            ->order_by('id', 'DESC')
            ->limit(1)
            ->get('subscriptions')
            ->row();
    }

    /**
     * @param int $tenant_id
     * @return object[]
     */
    public function history($tenant_id)
    {
        return $this->ll
            ->where('tenant_id', (int) $tenant_id)
            ->order_by('id', 'DESC')
            ->get('subscriptions')
            ->result();
    }

    /**
     * Open a new agreement: close whatever was in play, then insert the new
     * period as `past_due` with NO dates. The invoice raised alongside it states
     * the period the payment will buy.
     *
     * @param int    $tenant_id
     * @param object $plan       plans row
     * @param string $cycle      monthly|yearly
     * @param string $note
     * @return int subscription id
     */
    public function open_agreement($tenant_id, $plan, $cycle, $note = '')
    {
        $cycle = ($cycle === 'yearly') ? 'yearly' : 'monthly';
        $price = ($cycle === 'yearly') ? $plan->price_yearly : $plan->price_monthly;
        $now   = date('Y-m-d H:i:s');

        // A change of plan closes the previous agreement instead of editing it.
        $this->ll->where('tenant_id', (int) $tenant_id)
            ->where_in('status', self::$open_statuses)
            ->update('subscriptions', array(
                'status'           => 'closed',
                'cancelled_at'     => $now,
                'updated_datetime' => $now,
            ));

        $this->ll->insert('subscriptions', array(
            'tenant_id'        => (int) $tenant_id,
            'plan_id'          => (int) $plan->id,
            'plan_code'        => $plan->code,
            'plan_name'        => $plan->name,
            'price_snapshot'   => number_format((float) $price, 2, '.', ''),
            'currency'         => empty($plan->currency) ? 'NGN' : $plan->currency,
            'billing_cycle'    => $cycle,
            'period_start'     => null,
            'period_end'       => null,
            'grace_days'       => 7,
            'status'           => 'past_due',
            'note'             => $note,
            'created_datetime' => $now,
        ));

        $id = (int) $this->ll->insert_id();

        // The registry keeps the tenant's current plan for fast listing; the
        // subscription row remains the price-of-record.
        $this->ll->where('id', (int) $tenant_id)->update('tenants', array(
            'plan_id'          => (int) $plan->id,
            'updated_datetime' => $now,
        ));

        return $id;
    }

    /**
     * Start (or extend) the paid period. The new term begins at the latest of:
     * the day the money arrived, the first day the invoice said it would buy
     * (`$not_before`), and the day after this agreement's own period ends — so
     * paying early never loses days, paying late is not back-dated, and a
     * renewal can never overlap the term it extends.
     *
     * @param int         $subscription_id
     * @param string      $paid_date Y-m-d
     * @param string|null $not_before Y-m-d from the invoice's period_start
     * @return string|null new period end (Y-m-d), or null when the row is gone
     */
    public function settle_period($subscription_id, $paid_date, $not_before = null)
    {
        $sub = $this->ll->where('id', (int) $subscription_id)->get('subscriptions')->row();

        if (empty($sub)) {
            return null;
        }

        $paid_ts = strtotime($paid_date . ' 00:00:00');
        if ($paid_ts === false) {
            $paid_ts = strtotime(date('Y-m-d'));
        }

        $start_ts = $paid_ts;

        if (!empty($not_before)) {
            $anchor_ts = strtotime($not_before . ' 00:00:00');
            if ($anchor_ts !== false && $anchor_ts > $start_ts) {
                $start_ts = $anchor_ts;
            }
        }

        if (!empty($sub->period_end)) {
            $after_end_ts = strtotime($sub->period_end . ' +1 day');
            if ($after_end_ts !== false && $after_end_ts > $start_ts) {
                $start_ts = $after_end_ts;
            }
        }

        $days = ($sub->billing_cycle === 'yearly') ? 365 : 30;
        $end  = date('Y-m-d', strtotime('+' . ($days - 1) . ' days', $start_ts));

        $this->ll->where('id', (int) $sub->id)->update('subscriptions', array(
            'status'           => 'active',
            'period_start'     => date('Y-m-d', $start_ts),
            'period_end'       => $end,
            'cancelled_at'     => null,
            'updated_datetime' => date('Y-m-d H:i:s'),
        ));

        return $end;
    }

    /**
     * Monthly run rate per currency. A platform that one day sells in NGN and
     * GHS must never add the two together, so the dashboard shows one figure
     * per currency instead of a single number that means nothing.
     *
     * @return array<string,float> currency => monthly amount
     */
    public function run_rate_by_currency()
    {
        $sql = 'SELECT s.currency, COALESCE(SUM(CASE WHEN s.billing_cycle = \'yearly\''
             . ' THEN s.price_snapshot / 12 ELSE s.price_snapshot END), 0) AS mrr'
             . ' FROM subscriptions s'
             . ' INNER JOIN (SELECT tenant_id, MAX(id) AS id FROM subscriptions'
             . '             WHERE status IN (\'trialing\',\'active\',\'past_due\')'
             . '             GROUP BY tenant_id) latest'
             . ' ON latest.id = s.id'
             . ' GROUP BY s.currency'
             . ' ORDER BY s.currency';

        $out = array();

        foreach ($this->ll->query($sql)->result() as $row) {
            $out[empty($row->currency) ? 'NGN' : $row->currency] = (float) $row->mrr;
        }

        return $out;
    }

    /**
     * Monthly run rate for the dashboard, from the latest agreement of every
     * tenant (yearly prices divided by twelve).
     *
     * @return float
     */
    public function monthly_run_rate()
    {
        $sql = 'SELECT COALESCE(SUM(CASE WHEN s.billing_cycle = \'yearly\''
             . ' THEN s.price_snapshot / 12 ELSE s.price_snapshot END), 0) AS mrr'
             . ' FROM subscriptions s'
             . ' INNER JOIN (SELECT tenant_id, MAX(id) AS id FROM subscriptions'
             . '             WHERE status IN (\'trialing\',\'active\',\'past_due\')'
             . '             GROUP BY tenant_id) latest'
             . ' ON latest.id = s.id';

        $row = $this->ll->query($sql)->row();

        return empty($row) ? 0.0 : (float) $row->mrr;
    }
}
