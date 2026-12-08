<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Dailyreport_model extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    // Compile (and save/update) the daily report for a date + outlet (0 = all).
    public function compile($date, $outlet_id = 0)
    {
        $start = $date . ' 00:00:00';
        $end   = $date . ' 23:59:59';

        $outlet_where = '';
        if ($outlet_id > 0) {
            $outlet_where = ' AND o.outlet_id = ' . (int) $outlet_id;
        }
        $expense_outlet_where = '';
        if ($outlet_id > 0) {
            $expense_outlet_where = ' AND outlet_id = ' . (int) $outlet_id;
        }
        $po_outlet_where = '';
        if ($outlet_id > 0) {
            $po_outlet_where = ' AND po.outlet_id = ' . (int) $outlet_id;
        }

        // 1) Total sales.
        $sales = $this->db->query("SELECT COALESCE(SUM(grandtotal), 0) AS t FROM orders o WHERE o.ordered_datetime >= '$start' AND o.ordered_datetime <= '$end' AND o.status = 1" . $outlet_where)->row()->t;

        // 2) Stock-in (value of purchase-order items received today).
        $stock_in = $this->db->query("SELECT COALESCE(SUM(poi.received_qty * poi.cost), 0) AS t FROM purchase_order_items poi JOIN purchase_order po ON po.id = poi.po_id WHERE po.received_datetime >= '$start' AND po.received_datetime <= '$end'" . $po_outlet_where)->row()->t;

        // 3) Expenses.
        $expenses = $this->db->query("SELECT COALESCE(SUM(amount), 0) AS t FROM expenses WHERE created_datetime >= '$start' AND created_datetime <= '$end' AND status = 1" . $expense_outlet_where)->row()->t;

        // 4) Cash / transfer / other payment split (from order_payments).
        $cash     = $this->db->query("SELECT COALESCE(SUM(payment_amount), 0) AS t FROM order_payments WHERE created_datetime >= '$start' AND created_datetime <= '$end' AND status = 1 AND payment_method_id = 1")->row()->t;
        $transfer = $this->db->query("SELECT COALESCE(SUM(payment_amount), 0) AS t FROM order_payments WHERE created_datetime >= '$start' AND created_datetime <= '$end' AND status = 1 AND payment_method_id = 8")->row()->t;
        $other    = $this->db->query("SELECT COALESCE(SUM(payment_amount), 0) AS t FROM order_payments WHERE created_datetime >= '$start' AND created_datetime <= '$end' AND status = 1 AND payment_method_id NOT IN (1, 8)")->row()->t;

        // 4b) POS terminal payments (a subset of "other") — split out for the
        // owner's sales slip. Same time basis as the three buckets above.
        $pos = $this->db->query("SELECT COALESCE(SUM(payment_amount), 0) AS t FROM order_payments WHERE created_datetime >= '$start' AND created_datetime <= '$end' AND status = 1 AND payment_method_id = 10")->row()->t;

        // 5) Cashier accountability.
        $cashiers = $this->db->query("
            SELECT o.created_user_id, COALESCE(u.fullname, 'Unknown') AS name, COUNT(o.id) AS orders, COALESCE(SUM(o.grandtotal), 0) AS sales
            FROM orders o
            LEFT JOIN users u ON u.id = o.created_user_id
            WHERE o.ordered_datetime >= '$start' AND o.ordered_datetime <= '$end' AND o.status = 1" . $outlet_where . "
            GROUP BY o.created_user_id, u.fullname
            ORDER BY sales DESC
        ")->result_array();

        // 6) Repayments received today (customer ledger credits).
        $repayments = $this->db->query("SELECT COALESCE(SUM(amount), 0) AS t FROM customer_ledger WHERE entry_type = 'credit' AND deleted_at IS NULL AND created_datetime >= '$start' AND created_datetime <= '$end'")->row()->t;

        // 7) New credit sales today (debits given out today).
        $debits = $this->db->query("SELECT COALESCE(SUM(grandtotal - paid_amt), 0) AS t FROM orders o WHERE o.vt_status = 0 AND o.status = 1 AND o.ordered_datetime >= '$start' AND o.ordered_datetime <= '$end'" . $outlet_where)->row()->t;

        // 8) Total outstanding balance — the sum of every customer's balance, using
        // the ONE rule in Constant_model (carry + orders due + ledger debits - ledger
        // credits). The old formula (orders due minus ledger credits) ignored the
        // carry and the deposit-used debits, so it drifted: a customer who paid in
        // advance and then spent it made the whole business show -150 outstanding.
        $outstanding = 0.0;
        if (isset($this->Constant_model) && is_object($this->Constant_model)) {
            foreach ($this->Constant_model->customer_balances() as $parts) {
                $outstanding += (float) $parts['balance'];
            }
        }

        // 9) Items sold today (aggregated by product).
        $sales_items = $this->db->query("
            SELECT COALESCE(oi.product_name, '') AS name, SUM(oi.qty) AS qty, SUM(oi.qty * oi.price) AS amount
            FROM order_items oi
            JOIN orders o ON o.id = oi.order_id
            WHERE o.ordered_datetime >= '$start' AND o.ordered_datetime <= '$end' AND o.status = 1" . $outlet_where . "
            GROUP BY oi.product_code, oi.product_name
            ORDER BY qty DESC
        ")->result_array();

        // 10) Stock received today (received purchase-order items).
        $stock_items = $this->db->query("
            SELECT COALESCE(p.name, '') AS name, SUM(poi.received_qty) AS qty, poi.cost AS cost, SUM(poi.received_qty * poi.cost) AS total
            FROM purchase_order_items poi
            JOIN purchase_order po ON po.id = poi.po_id
            LEFT JOIN products p ON p.code = poi.product_code
            WHERE po.received_datetime >= '$start' AND po.received_datetime <= '$end' AND poi.received_qty > 0" . $po_outlet_where . "
            GROUP BY p.name, poi.cost
            ORDER BY qty DESC
        ")->result_array();

        // 11) Expense details (category + reason + amount).
        $expense_items = $this->db->query("
            SELECT COALESCE(ec.name, '') AS category, e.amount AS amount, e.reason AS reason
            FROM expenses e
            LEFT JOIN expense_categories ec ON ec.id = e.expense_category
            WHERE e.created_datetime >= '$start' AND e.created_datetime <= '$end' AND e.status = 1" . $expense_outlet_where . "
            ORDER BY e.id ASC
        ")->result_array();

        // 12) Repayment details (customer + method + amount + note).
        $repayment_items = $this->db->query("
            SELECT COALESCE(c.fullname, '') AS customer, cl.amount AS amount, COALESCE(cl.payment_method_name, '') AS method, cl.note AS note
            FROM customer_ledger cl
            LEFT JOIN customers c ON c.id = cl.customer_id
            WHERE cl.entry_type = 'credit' AND cl.deleted_at IS NULL AND cl.created_datetime >= '$start' AND cl.created_datetime <= '$end'
            ORDER BY cl.id ASC
        ")->result_array();

        // 13) Returns / refunds today (return orders are stored as orders.status = 2).
        $returns = $this->db->query("SELECT COALESCE(SUM(-1 * grandtotal), 0) AS t FROM orders o WHERE o.ordered_datetime >= '$start' AND o.ordered_datetime <= '$end' AND o.status = 2" . $outlet_where)->row()->t;

        // 14) Tax collected today.
        $tax = $this->db->query("SELECT COALESCE(SUM(tax), 0) AS t FROM orders o WHERE o.ordered_datetime >= '$start' AND o.ordered_datetime <= '$end' AND o.status = 1" . $outlet_where)->row()->t;

        // 15) Full payment-method breakdown.
        $payment_methods = $this->db->query("
            SELECT COALESCE(payment_method_name, '') AS method, SUM(payment_amount) AS amount
            FROM order_payments
            WHERE created_datetime >= '$start' AND created_datetime <= '$end' AND status = 1
            GROUP BY payment_method_name
            ORDER BY amount DESC
        ")->result_array();

        // 16) Returned items.
        $return_items = $this->db->query("
            SELECT COALESCE(p.name, '') AS name, SUM(ri.qty) AS qty, SUM(ri.qty * ri.price) AS amount
            FROM return_items ri
            JOIN orders o ON o.id = ri.order_id
            LEFT JOIN products p ON p.code = ri.product_code
            WHERE o.ordered_datetime >= '$start' AND o.ordered_datetime <= '$end' AND o.status = 2
            GROUP BY p.name
            ORDER BY qty DESC
        ")->result_array();

        // 17) Purchase orders created today.
        $po_created_items = $this->db->query("
            SELECT po_number AS number, supplier_name AS supplier, grandTotal AS total, status AS status
            FROM purchase_order
            WHERE created_datetime >= '$start' AND created_datetime <= '$end'
            ORDER BY id ASC
        ")->result_array();

        // 18) Top customers today.
        $top_customers = $this->db->query("
            SELECT COALESCE(customer_name, '') AS name, SUM(grandtotal) AS total
            FROM orders o
            WHERE o.ordered_datetime >= '$start' AND o.ordered_datetime <= '$end' AND o.status = 1" . $outlet_where . "
            GROUP BY customer_name
            ORDER BY total DESC
            LIMIT 5
        ")->result_array();

        // 18b) Per-product stock ledger for the owner's "with items" slip: opening /
        // add / sold / closing / days-left / value. Only products that moved today
        // are listed (sold, received or returned) so the sheet stays short, and the
        // result is snapshotted so the printed paper never silently changes. Skipped
        // entirely on installs without the column (no wasted reverse-stock queries).
        $item_ledger = $this->db->field_exists('item_ledger', 'daily_reports')
            ? $this->_item_ledger($date, $start, $end, $outlet_id)
            : array();

        $data = array(
            'report_date'        => $date,
            'outlet_id'          => $outlet_id,
            'total_sales'        => $sales,
            'total_stock_in'     => $stock_in,
            'total_expenses'     => $expenses,
            'cash_total'         => $cash,
            'transfer_total'     => $transfer,
            'other_payment_total'=> $other,
            'total_repayments'   => $repayments,
            'total_debits'       => $debits,
            'outstanding_balance'=> $outstanding,
            'total_returns'      => $returns,
            'total_tax'          => $tax,
            'sales_items'        => json_encode($sales_items),
            'stock_in_items'     => json_encode($stock_items),
            'expense_items'      => json_encode($expense_items),
            'repayment_items'    => json_encode($repayment_items),
            'payment_methods'    => json_encode($payment_methods),
            'return_items'       => json_encode($return_items),
            'po_created_items'   => json_encode($po_created_items),
            'top_customers'      => json_encode($top_customers),
            'cashier_data'       => json_encode($cashiers),
            'created_datetime'   => date('Y-m-d H:i:s', time()),
        );

        // Additive columns — write only when present so the model keeps working on
        // installs that have not run db_upgrade_042 yet.
        if ($this->db->field_exists('pos_total', 'daily_reports')) {
            $data['pos_total'] = $pos;
        }
        if ($this->db->field_exists('item_ledger', 'daily_reports')) {
            $data['item_ledger'] = json_encode($item_ledger);
        }

        // 19) Running cost + margin — RESTAURANT MODE ONLY.
        // A kitchen cannot cost a plate, so the margin is net sales minus the day's
        // running cost, which is a separate book from expenses. The figures are added
        // to the snapshot only when restaurant mode is on; every other install writes
        // exactly the columns it wrote before.
        if ($this->db->table_exists('restaurant_running_costs')
            && $this->db->field_exists('running_cost', 'daily_reports')) {
            $this->load->model('Constant_model');

            if ($this->Constant_model->get_restaurant_mode()) {
                $sheet = $this->Constant_model->running_cost_sheet($outlet_id, $date);

                $running_cost = $sheet ? (float) $sheet['total'] : 0.0;
                $net_sales    = (float) $sales - (float) $returns;
                $margin       = round($net_sales - $running_cost, 2);

                $data['running_cost'] = $running_cost;
                $data['gross_margin'] = $margin;
                $data['margin_pct']   = ($net_sales > 0) ? round(($margin / $net_sales) * 100, 2) : 0.0;
            }
        }

        $existing = $this->db->get_where('daily_reports', array('report_date' => $date, 'outlet_id' => $outlet_id))->row();
        if ($existing) {
            $this->db->where('id', $existing->id);
            $this->db->update('daily_reports', $data);
            $this->db->save_queries = false;

            return $existing->id;
        }

        $this->db->insert('daily_reports', $data);
        $this->db->save_queries = false;

        return $this->db->insert_id();
    }

    public function get_report($date, $outlet_id = 0)
    {
        return $this->db->get_where('daily_reports', array('report_date' => $date, 'outlet_id' => $outlet_id))->row();
    }

    public function list_reports($limit = 30)
    {
        $this->db->order_by('report_date', 'DESC');
        $this->db->order_by('outlet_id', 'ASC');
        $this->db->limit($limit);
        $result = $this->db->get('daily_reports')->result();
        $this->db->save_queries = false;

        return $result;
    }

    // Stock at the END of a given day for one product, summing every inventory row.
    // The `inventory` table may legally hold several rows per (product_code, outlet_id)
    // — the true stock is the SUM, never the first row. This mirrors
    // Inventory_model::get_stock_at_date() (reverse-walk from today's stock) but is
    // duplicate-safe and sums across all outlets when outlet_id is 0.
    private function _stock_at_date_sum($product_code, $outlet_id, $date)
    {
        $target_end = $date . ' 23:59:59';

        $this->db->select('COALESCE(SUM(qty), 0) AS qty');
        $this->db->where('product_code', $product_code);
        if ($outlet_id > 0) {
            $this->db->where('outlet_id', $outlet_id);
        }
        $current = (float) $this->db->get('inventory')->row()->qty;

        $this->db->select('COALESCE(SUM(oi.qty), 0) AS qty');
        $this->db->from('order_items oi');
        $this->db->join('orders o', 'o.id = oi.order_id');
        $this->db->where('oi.product_code', $product_code);
        if ($outlet_id > 0) {
            $this->db->where('o.outlet_id', $outlet_id);
        }
        $this->db->where('o.ordered_datetime >', $target_end);
        $this->db->where('o.status', 1);
        $sales_after = (float) $this->db->get()->row()->qty;

        $this->db->select('COALESCE(SUM(poi.received_qty), 0) AS qty');
        $this->db->from('purchase_order_items poi');
        $this->db->join('purchase_order po', 'po.id = poi.po_id');
        $this->db->where('poi.product_code', $product_code);
        if ($outlet_id > 0) {
            $this->db->where('po.outlet_id', $outlet_id);
        }
        $this->db->where('po.received_datetime >', $target_end);
        $purchases_after = (float) $this->db->get()->row()->qty;

        $this->db->select('COALESCE(SUM(ri.qty), 0) AS qty');
        $this->db->from('return_items ri');
        $this->db->join('orders o', 'o.id = ri.order_id');
        $this->db->where('ri.product_code', $product_code);
        if ($outlet_id > 0) {
            $this->db->where('o.outlet_id', $outlet_id);
        }
        $this->db->where('o.updated_datetime >', $target_end);
        $this->db->where('o.status', 2);
        $returns_after = (float) $this->db->get()->row()->qty;

        $historic = $current + $sales_after - $purchases_after - $returns_after;

        return $historic < 0 ? 0.0 : $historic;
    }

    // Build the day's per-product ledger: opening, add (received + returned), sold,
    // closing, days-left (closing ÷ 7-day average sold), retail value and a variance
    // flag when opening + add − sold does not match the reverse-computed closing stock.
    private function _item_ledger($date, $start, $end, $outlet_id)
    {
        $prev_date = date('Y-m-d', strtotime($date . ' -1 day'));

        // Sold today, by product code.
        $this->db->select('oi.product_code, COALESCE(oi.product_name, "") AS name, SUM(oi.qty) AS qty');
        $this->db->from('order_items oi');
        $this->db->join('orders o', 'o.id = oi.order_id');
        $this->db->where('o.ordered_datetime >=', $start);
        $this->db->where('o.ordered_datetime <=', $end);
        $this->db->where('o.status', 1);
        if ($outlet_id > 0) {
            $this->db->where('o.outlet_id', $outlet_id);
        }
        $this->db->group_by('oi.product_code, oi.product_name');
        $sold = $this->db->get()->result_array();

        // Received today (purchase order), by product code.
        $this->db->select('poi.product_code, COALESCE(p.name, poi.product_code) AS name, SUM(poi.received_qty) AS qty');
        $this->db->from('purchase_order_items poi');
        $this->db->join('purchase_order po', 'po.id = poi.po_id');
        $this->db->join('products p', 'p.code = poi.product_code', 'left');
        $this->db->where('po.received_datetime >=', $start);
        $this->db->where('po.received_datetime <=', $end);
        $this->db->where('poi.received_qty >', 0);
        if ($outlet_id > 0) {
            $this->db->where('po.outlet_id', $outlet_id);
        }
        $this->db->group_by('poi.product_code, p.name');
        $received = $this->db->get()->result_array();

        // Returned (restocked) today, by product code.
        $this->db->select('ri.product_code, COALESCE(p.name, ri.product_code) AS name, SUM(ri.qty) AS qty');
        $this->db->from('return_items ri');
        $this->db->join('orders o', 'o.id = ri.order_id');
        $this->db->join('products p', 'p.code = ri.product_code', 'left');
        $this->db->where('o.ordered_datetime >=', $start);
        $this->db->where('o.ordered_datetime <=', $end);
        $this->db->where('o.status', 2);
        if ($outlet_id > 0) {
            $this->db->where('o.outlet_id', $outlet_id);
        }
        $this->db->group_by('ri.product_code, p.name');
        $returns = $this->db->get()->result_array();

        $move = array();
        foreach ($sold as $r) {
            $c = $r['product_code'];
            if (!isset($move[$c])) {
                $move[$c] = array('name' => $r['name'], 'sold' => 0.0, 'add' => 0.0);
            }
            $move[$c]['sold'] += (float) $r['qty'];
        }
        foreach ($received as $r) {
            $c = $r['product_code'];
            if (!isset($move[$c])) {
                $move[$c] = array('name' => $r['name'], 'sold' => 0.0, 'add' => 0.0);
            }
            $move[$c]['add'] += (float) $r['qty'];
        }
        foreach ($returns as $r) {
            $c = $r['product_code'];
            if (!isset($move[$c])) {
                $move[$c] = array('name' => $r['name'], 'sold' => 0.0, 'add' => 0.0);
            }
            $move[$c]['add'] += (float) $r['qty'];
        }

        if (empty($move)) {
            return array();
        }

        $codes = array_keys($move);

        // Canonical names + retail prices for the moved products.
        $this->db->select('code, name, retail_price');
        $this->db->where_in('code', $codes);
        $prods = $this->db->get('products')->result_array();
        $name_map = array();
        $price_map = array();
        foreach ($prods as $p) {
            $name_map[$p['code']] = $p['name'];
            $price_map[$p['code']] = (float) $p['retail_price'];
        }

        // 7-day sold volume for the "days left" figure.
        $seven_start = date('Y-m-d', strtotime($date . ' -6 day')) . ' 00:00:00';
        $this->db->select('oi.product_code, SUM(oi.qty) AS qty');
        $this->db->from('order_items oi');
        $this->db->join('orders o', 'o.id = oi.order_id');
        $this->db->where('o.ordered_datetime >=', $seven_start);
        $this->db->where('o.ordered_datetime <=', $end);
        $this->db->where('o.status', 1);
        if ($outlet_id > 0) {
            $this->db->where('o.outlet_id', $outlet_id);
        }
        $this->db->group_by('oi.product_code');
        $seven_rows = $this->db->get()->result_array();
        $seven_map = array();
        foreach ($seven_rows as $r) {
            $seven_map[$r['product_code']] = (float) $r['qty'];
        }

        $ledger = array();
        foreach ($move as $code => $m) {
            $name = (isset($name_map[$code]) && $name_map[$code] !== '') ? $name_map[$code] : $m['name'];

            $opening = $this->_stock_at_date_sum($code, $outlet_id, $prev_date);
            $closing_cross = $this->_stock_at_date_sum($code, $outlet_id, $date);

            $sold_qty = $m['sold'];
            $add_qty = $m['add'];
            $closing = $opening + $add_qty - $sold_qty;

            $variance = $closing_cross - $closing;
            if (abs($variance) < 0.001) {
                $variance = null;
            }

            $avg = isset($seven_map[$code]) ? ($seven_map[$code] / 7.0) : 0.0;
            $days_left = null;
            if ($avg > 0) {
                $days_left = ($closing > 0) ? round($closing / $avg) : 0;
            }

            $price = isset($price_map[$code]) ? $price_map[$code] : 0.0;
            $opening_value = $opening * $price;
            $sold_value = $sold_qty * $price;
            $closing_value = $closing * $price;

            $ledger[] = array(
                'code' => $code,
                'name' => $name,
                'opening' => $opening,
                'add' => $add_qty,
                'sold' => $sold_qty,
                'closing' => $closing,
                'days_left' => $days_left,
                'price' => $price,
                'opening_value' => $opening_value,
                'sold_value' => $sold_value,
                'closing_value' => $closing_value,
                'value' => $closing_value,
                'variance' => $variance,
            );
        }

        usort($ledger, function ($a, $b) {
            return strcmp($a['name'], $b['name']);
        });

        return $ledger;
    }
}
