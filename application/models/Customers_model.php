<?php
//defined('BASEPATH') OR exit('No direct script access allowed');

class Customers_model extends CI_Model
{
    public function __construct()
    {
        // Call the Model constructor
        parent::__construct();
        $this->load->database();
    }

    // Shared WHERE fragment for the optional customer search box.
    // $term is escaped by the Query Builder, never concatenated.
    private function _apply_search($term)
    {
        if ($term === null || trim((string) $term) === '') {
            return;
        }
        $term = trim((string) $term);

        $this->db->group_start();
        $this->db->like('fullname', $term);
        $this->db->or_like('mobile', $term);
        // `email` is missing on some drifted installs — only use it when present.
        if ($this->db->field_exists('email', 'customers')) {
            $this->db->or_like('email', $term);
        }
        $this->db->group_end();
    }

    public function record_customers_count($term = null)
    {
        $this->_apply_search($term);

        $this->db->order_by('id', 'DESC');
        $query = $this->db->get('customers');
        $this->db->save_queries = false;

        return $query->num_rows();
    }

    public function fetch_customers_data($limit, $start, $term = null)
    {
        $this->_apply_search($term);

        $this->db->order_by('id', 'DESC');
        $query = $this->db->get('customers');

        $result = $query->result();

        // The walk-in account (site_setting.default_customer_id) is a real account
        // with real sales on it, so it must be findable without knowing its id —
        // and it must never fall to page 3 as customers are added. Same rule the
        // till uses in Pos::loadCustomer: that row sorts first.
        $default_id = $this->_default_customer_id();
        if ($default_id > 0 && count($result) > 1) {
            usort($result, function ($a, $b) use ($default_id) {
                $a_default = ((int) $a->id === $default_id);
                $b_default = ((int) $b->id === $default_id);
                if ($a_default !== $b_default) {
                    return $a_default ? -1 : 1;
                }
                return ((int) $b->id) - ((int) $a->id);
            });
        }

        $this->db->save_queries = false;

        return $result;
    }

    /**
     * The customer the POS falls back to (settings -> walk-in customer).
     * 0 when the install has never set one.
     */
    private function _default_customer_id()
    {
        if (!$this->db->field_exists('default_customer_id', 'site_setting')) {
            return 0;
        }

        $row = $this->db->select('default_customer_id')->get_where('site_setting', array('id' => '1'))->row();

        return $row ? (int) $row->default_customer_id : 0;
    }

    // ========================================================================
    // Account position (used by the customer delete guard)
    // ========================================================================

    /**
     * `customer_ledger.deleted_at` exists on every install that has run
     * db_upgrade_004, but guard it: a missing column must not take down the
     * whole customers page.
     */
    private function _ledger_live()
    {
        return $this->db->field_exists('deleted_at', 'customer_ledger')
            ? ' AND deleted_at IS NULL'
            : '';
    }

    /**
     * What is on ONE customer's account.
     *
     * The arithmetic is deliberately identical to the rest of the application
     * (Pos::loadCustomer, customers_balance, print_invoice, print_deposit):
     *
     *     balance = SUM(unpaid orders)     <- what the customer still owes
     *             + SUM(ledger debits)     <- manual debit adjustments
     *             - SUM(ledger credits)    <- payments received / deposits
     *
     *     > 0  outstanding  (the customer owes the shop)
     *     < 0  in credit    (the shop holds their money)
     *     == 0 settled
     *
     * If this ever drifts from the balance page, the delete guard would disagree
     * with what the operator sees — so do not "improve" it here alone.
     *
     * @return array balance, outstanding, ledger_debits, ledger_credits,
     *               orders, ledger_rows
     */
    public function customer_totals_one($customer_id)
    {
        $id = (int) $customer_id;

        $blank = array(
            'balance'        => 0.0,
            'outstanding'    => 0.0,
            'ledger_debits'  => 0.0,
            'ledger_credits' => 0.0,
            'carry'          => 0.0,
            'orders'         => 0,
            'ledger_rows'    => 0,
        );

        if ($id <= 0 || !$this->db->table_exists('customers')) {
            return $blank;
        }

        $this->load->model('Constant_model');

        // Cases: the table may not exist on a drifted install.
        $carry_row = $this->Constant_model->customer_carry($id);
        $carry     = $carry_row ? (float) $carry_row->carry_amount : 0.0;

        // Same per-customer rule as Constant_model::customer_balance_parts() — the
        // delete guard must never disagree with the balance the operator sees.
        $order_where = $carry_row
            ? "customer_id = ? AND status = '1' AND id > " . (int) $carry_row->order_id_mark
            : "customer_id = ? AND status = '1' AND vt_status = '0'";

        $orders = $this->db->query(
            "SELECT COUNT(*) AS n,
                    COALESCE(SUM(GREATEST(grandtotal - COALESCE(paid_amt, 0), 0)), 0) AS outstanding
               FROM orders
              WHERE " . $order_where,
            array($id)
        )->row();

        $outstanding  = $orders ? (float) $orders->outstanding : 0.0;
        $order_count  = $orders ? (int) $orders->n : 0;

        $debits = 0.0;
        $credits = 0.0;
        $ledger_rows = 0;

        if ($this->db->table_exists('customer_ledger')) {
            $led = $this->db->query(
                "SELECT COUNT(*) AS n,
                        COALESCE(SUM(CASE WHEN entry_type = 'debit'  THEN amount ELSE 0 END), 0) AS debits,
                        COALESCE(SUM(CASE WHEN entry_type = 'credit' THEN amount ELSE 0 END), 0) AS credits
                   FROM customer_ledger
                  WHERE customer_id = ?" . $this->_ledger_live(),
                array($id)
            )->row();

            if ($led) {
                $debits      = (float) $led->debits;
                $credits     = (float) $led->credits;
                $ledger_rows = (int) $led->n;
            }
        }

        $this->db->save_queries = false;

        return array(
            'balance'        => round($carry + $outstanding + $debits - $credits, 2),
            'outstanding'    => round($outstanding, 2),
            'ledger_debits'  => round($debits, 2),
            'ledger_credits' => round($credits, 2),
            'carry'          => round($carry, 2),
            'orders'         => $order_count,
            'ledger_rows'    => $ledger_rows,
        );
    }

    /**
     * The same figures for EVERY customer, in three grouped queries instead of
     * one per row — the customers list must stay fast at 200+ customers.
     *
     * @return array customer_id => customer_totals_one() shape
     */
    public function customer_totals()
    {
        $out = array();

        $ensure = function ($id) use (&$out) {
            if (!isset($out[$id])) {
                $out[$id] = array(
                    'balance'        => 0.0,
                    'outstanding'    => 0.0,
                    'ledger_debits'  => 0.0,
                    'ledger_credits' => 0.0,
                    'carry'          => 0.0,
                    'orders'         => 0,
                    'ledger_rows'    => 0,
                );
            }
            return $id;
        };

        $this->load->model('Constant_model');

        // Customers who have already received money: their recorded old-system balance.
        foreach ($this->Constant_model->customer_carries() as $cid => $carry) {
            $ensure($cid);
            $out[$cid]['carry'] = (float) $carry->carry_amount;
        }

        $o = $this->db->query(
            "SELECT o.customer_id, COUNT(*) AS n,
                    COALESCE(SUM(GREATEST(o.grandtotal - COALESCE(o.paid_amt, 0), 0)), 0) AS outstanding
               FROM orders o
               " . $this->Constant_model->carry_join_sql() . "
              WHERE o.status = '1' AND (" . $this->Constant_model->orders_due_where_sql() . ")
              GROUP BY o.customer_id"
        );
        foreach ($o->result() as $row) {
            $ensure($row->customer_id);
            $out[$row->customer_id]['orders']      = (int) $row->n;
            $out[$row->customer_id]['outstanding'] = (float) $row->outstanding;
        }

        if ($this->db->table_exists('customer_ledger')) {
            $live = $this->_ledger_live();

            $ld = $this->db->query(
                "SELECT customer_id, COUNT(*) AS n, COALESCE(SUM(amount), 0) AS amt
                   FROM customer_ledger
                  WHERE entry_type = 'debit'" . $live . '
                  GROUP BY customer_id'
            );
            foreach ($ld->result() as $row) {
                $ensure($row->customer_id);
                $out[$row->customer_id]['ledger_rows']   += (int) $row->n;
                $out[$row->customer_id]['ledger_debits'] = (float) $row->amt;
            }

            $cr = $this->db->query(
                "SELECT customer_id, COUNT(*) AS n, COALESCE(SUM(amount), 0) AS amt
                   FROM customer_ledger
                  WHERE entry_type = 'credit'" . $live . '
                  GROUP BY customer_id'
            );
            foreach ($cr->result() as $row) {
                $ensure($row->customer_id);
                $out[$row->customer_id]['ledger_rows']    += (int) $row->n;
                $out[$row->customer_id]['ledger_credits'] = (float) $row->amt;
            }
        }

        foreach ($out as $id => $t) {
            $out[$id]['balance'] = round($t['carry'] + $t['outstanding'] + $t['ledger_debits'] - $t['ledger_credits'], 2);
        }

        $this->db->save_queries = false;

        return $out;
    }
}
