<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * KYA-HI POS — Online Store back-office model.
 * -----------------------------------------------------------------------
 * Access requests, incoming orders, payment confirmation and the POS
 * mirroring step (stock deduction + orders/order_items) that runs only
 * when an admin confirms an order.
 */
class Shopadmin_model extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
        $this->load->model('Constant_model');
    }

    // ---------------------------------------------------------------
    // Access requests (customer activation)
    // ---------------------------------------------------------------

    public function access_requests($status = 'pending')
    {
        if ($status === 'all') {
            $rows = $this->db->order_by('id', 'DESC')->get('shop_access_requests')->result();
        } else {
            $rows = $this->db->order_by('id', 'DESC')->get_where('shop_access_requests', array('status' => $status))->result();
        }
        $this->db->save_queries = false;

        return $rows;
    }

    public function access_request($id)
    {
        if (!$this->db->table_exists('shop_access_requests')) {
            return null;
        }
        $row = $this->db->get_where('shop_access_requests', array('id' => $id))->row();
        $this->db->save_queries = false;

        return $row;
    }

    public function search_customers($q)
    {
        if (empty($q)) {
            return array();
        }
        $like = $this->db->escape_like_str($q);
        $this->db->group_start();
        $this->db->like('fullname', $like);
        $this->db->or_like('mobile', $like);
        $this->db->group_end();
        $this->db->order_by('id', 'DESC');
        $this->db->limit(20);
        $rows = $this->db->get('customers')->result();
        $this->db->save_queries = false;

        return $rows;
    }

    public function activate_access($request_id, $customer_id, $user_id)
    {
        if (!$this->db->table_exists('shop_access_requests')) {
            return array('success' => false, 'message' => 'Database upgrade missing: shop_access_requests. Please run db_upgrade_022_legacy_shop_activation.sql.');
        }
        if (!$this->db->field_exists('shop_password_hash', 'customers')) {
            return array('success' => false, 'message' => 'Database upgrade missing: customers.shop_password_hash. Please run db_upgrade_022_legacy_shop_activation.sql.');
        }

        $request = $this->access_request($request_id);
        if (!$request) {
            return array('success' => false, 'message' => 'Request not found.');
        }

        $pin  = (string) rand(1000, 9999);
        $hash = shop_pin_hash($pin);

        // Create the customer when the admin did not link one.
        if ((int) $customer_id <= 0) {
            $new_customer = array(
                'fullname'         => $request->fullname,
                'email'            => '',
                'mobile'           => $request->mobile,
                'created_user_id'  => $user_id,
                'created_datetime' => date('Y-m-d H:i:s', time()),
                'current_balance'  => 0,
            );
            // Older live databases may not have this column yet.
            if ($this->db->field_exists('branch', 'customers')) {
                $new_customer['branch'] = 0;
            }

            $this->db->insert('customers', $new_customer);
            $customer_id = $this->db->insert_id();
        }

        $this->db->where('id', $customer_id);
        $this->db->update('customers', array(
            'shop_password_hash'  => $hash,
            'shop_access_status'  => 'active',
            'shop_password_is_temp' => '1',
        ));

        $this->db->where('id', $request_id);
        $this->db->update('shop_access_requests', array(
            'customer_id'        => (int) $customer_id,
            'status'             => 'approved',
            'reviewed_user_id'   => $user_id,
            'reviewed_datetime'  => date('Y-m-d H:i:s', time()),
        ));

        $this->db->save_queries = false;

        return array('success' => true, 'pin' => $pin, 'customer_id' => (int) $customer_id);
    }

    public function reject_access($request_id, $user_id)
    {
        $this->db->where('id', $request_id);
        $this->db->update('shop_access_requests', array(
            'status'            => 'rejected',
            'reviewed_user_id'  => $user_id,
            'reviewed_datetime' => date('Y-m-d H:i:s', time()),
        ));
        $this->db->save_queries = false;

        return array('success' => true, 'message' => 'Request rejected.');
    }

    // ---------------------------------------------------------------
    // Storefront customers (customers who have a shop account)
    // ---------------------------------------------------------------

    public function shop_customers($status = 'all')
    {
        $select = 'id, fullname, mobile, email, current_balance, shop_access_status, shop_password_is_temp, created_datetime';
        if ($this->db->field_exists('shop_price_mode', 'customers')) {
            $select .= ', shop_price_mode';
        }
        $this->db->select($select);
        $this->db->where('shop_access_status IS NOT NULL', null, false);
        $this->db->where("shop_access_status <> ''", null, false);
        $this->db->where('shop_access_status !=', 'none');
        if ($status === 'active' || $status === 'disabled') {
            $this->db->where('shop_access_status', $status);
        }
        $this->db->order_by('id', 'DESC');
        $rows = $this->db->get('customers')->result();
        $this->db->save_queries = false;

        return $rows;
    }

    public function set_customer_shop_access($customer_id, $status)
    {
        $customer_id = (int) $customer_id;
        if ($customer_id <= 0 || !in_array($status, array('active', 'disabled'), true)) {
            return false;
        }

        $this->db->where('id', $customer_id);
        $this->db->update('customers', array('shop_access_status' => $status));
        $this->db->save_queries = false;

        return true;
    }

    public function set_customer_price_mode($customer_id, $mode)
    {
        $customer_id = (int) $customer_id;
        if ($customer_id <= 0 || !in_array($mode, array('retail', 'wholesale'), true)) {
            return false;
        }
        if (!$this->db->field_exists('shop_price_mode', 'customers')) {
            return false;
        }

        $this->db->where('id', $customer_id);
        $this->db->update('customers', array('shop_price_mode' => $mode));
        $this->db->save_queries = false;

        return true;
    }

    public function reset_customer_pin($customer_id, $user_id)
    {
        $customer_id = (int) $customer_id;
        if ($customer_id <= 0) {
            return array('success' => false, 'message' => 'Invalid customer.');
        }

        $customer = $this->db->get_where('customers', array('id' => $customer_id))->row();
        if (!$customer) {
            return array('success' => false, 'message' => 'Customer not found.');
        }

        $pin  = (string) rand(1000, 9999);
        $hash = shop_pin_hash($pin);

        $this->db->where('id', $customer_id);
        $this->db->update('customers', array(
            'shop_password_hash'    => $hash,
            'shop_password_is_temp' => '1',
            'shop_access_status'    => 'active',
        ));
        $this->db->save_queries = false;

        return array('success' => true, 'pin' => $pin);
    }

    // ---------------------------------------------------------------
    // Orders
    // ---------------------------------------------------------------

    public function orders($status = null, $limit = 100)
    {
        $this->db->order_by('id', 'DESC');
        $this->db->limit($limit);
        if ($status !== null && $status !== 'all') {
            $this->db->where('status', $status);
        }
        $rows = $this->db->get('shop_orders')->result();

        foreach ($rows as $r) {
            $this->db->select('COALESCE(SUM(qty), 0) AS cnt', false);
            $this->db->where('order_id', $r->id);
            $item = $this->db->get('shop_order_items')->row();
            $r->item_count = $item ? (int) $item->cnt : 0;
        }

        $this->db->save_queries = false;

        return $rows;
    }

    public function order_detail($id)
    {
        $order = $this->db->get_where('shop_orders', array('id' => $id))->row();
        if (!$order) {
            return null;
        }

        $order->items    = $this->db->get_where('shop_order_items', array('order_id' => $id))->result();
        $order->payments = $this->db->get_where('shop_order_payments', array('order_id' => $id))->result();
        $order->customer = $this->db->get_where('customers', array('id' => $order->customer_id))->row();
        if ($order->assigned_shipper_id) {
            $order->shipper = $this->db->get_where('users', array('id' => $order->assigned_shipper_id))->row();
        }

        $this->db->save_queries = false;

        return $order;
    }

    public function pending_payments()
    {
        $this->db->where('payment_status', 'pending_confirmation');
        $this->db->order_by('id', 'DESC');
        $rows = $this->db->get('shop_orders')->result();

        foreach ($rows as $r) {
            $this->db->order_by('id', 'DESC');
            $this->db->limit(1);
            $pay = $this->db->get_where('shop_order_payments', array('order_id' => $r->id))->row();
            $r->latest_payment = $pay;
        }

        $this->db->save_queries = false;

        return $rows;
    }

    public function shippers()
    {
        $rows = $this->db->get_where('users', array('role_id' => '7', 'status' => '1'))->result();
        $this->db->save_queries = false;

        return $rows;
    }

    // ---------------------------------------------------------------
    // Payment confirmation
    // ---------------------------------------------------------------

    public function decline_payment($order_id, $note, $user_id)
    {
        $this->db->where('order_id', $order_id);
        $this->db->update('shop_order_payments', array(
            'status'              => 'declined',
            'note'                => $note,
            'confirmed_user_id'   => $user_id,
            'confirmed_datetime'  => date('Y-m-d H:i:s', time()),
        ));

        $this->db->where('id', $order_id);
        $this->db->update('shop_orders', array(
            'payment_status'     => 'declined',
            'updated_user_id'    => $user_id,
            'updated_datetime'   => date('Y-m-d H:i:s', time()),
        ));

        $this->db->save_queries = false;

        return array('success' => true, 'message' => 'Payment declined.');
    }

    // Confirm payment -> mark paid + confirm order + mirror to POS.
    public function confirm_payment($order_id, $user_id)
    {
        $result = $this->confirm_and_mirror($order_id, $user_id, false);

        if ($result['success']) {
            $this->db->where('order_id', $order_id);
            $this->db->update('shop_order_payments', array(
                'status'             => 'paid',
                'confirmed_user_id'  => $user_id,
                'confirmed_datetime' => date('Y-m-d H:i:s', time()),
            ));
        }

        return $result;
    }

    // Confirm a COD order (collected) -> mirror to POS.
    public function confirm_order($order_id, $user_id)
    {
        return $this->confirm_and_mirror($order_id, $user_id, false);
    }

    // Confirm but only fulfill available stock; shortfall becomes a
    // customer credit (customer_ledger).
    public function confirm_available_only($order_id, $user_id)
    {
        return $this->confirm_and_mirror($order_id, $user_id, true);
    }

    // Hold / keep pending.
    public function hold_order($order_id, $note, $user_id)
    {
        $this->db->where('id', $order_id);
        $this->db->update('shop_orders', array(
            'note'             => $note,
            'updated_user_id'  => $user_id,
            'updated_datetime' => date('Y-m-d H:i:s', time()),
        ));
        $this->db->save_queries = false;

        return array('success' => true, 'message' => 'Order held as pending.');
    }

    public function cancel_order($order_id, $user_id)
    {
        $this->db->where('id', $order_id);
        $this->db->update('shop_orders', array(
            'status'           => 'cancelled',
            'updated_user_id'  => $user_id,
            'updated_datetime'=> date('Y-m-d H:i:s', time()),
        ));

        $this->notify_order_stage($order_id, 'cancelled', 'Your order has been cancelled.');

        $this->db->save_queries = false;

        return array('success' => true, 'message' => 'Order cancelled.');
    }

    // ---------------------------------------------------------------
    // POS mirroring (the critical part)
    // ---------------------------------------------------------------

    private function confirm_and_mirror($order_id, $user_id, $available_only)
    {
        $order = $this->order_detail($order_id);
        if (!$order) {
            return array('success' => false, 'message' => 'Order not found.');
        }
        if ($order->status === 'confirmed' || !empty($order->pos_order_id)) {
            return array('success' => false, 'message' => 'Order already confirmed.');
        }
        if (empty($order->items)) {
            return array('success' => false, 'message' => 'Order has no items.');
        }

        $outlet_id = shop_online_outlet_id();
        $outlet = $this->db->get_where('outlets', array('id' => $outlet_id))->row();
        $user = $this->db->get_where('users', array('id' => $user_id))->row();

        $shortfalls = array();
        $lines      = array();
        $credit     = 0.0;

        foreach ($order->items as $item) {
            $stock = $this->stock_qty($item->product_code, $outlet_id);
            $available_qty = min((int) $item->qty, (int) floor($stock));

            if ($available_qty < (int) $item->qty) {
                $shortfall = array(
                    'name'      => $item->product_name,
                    'requested' => (int) $item->qty,
                    'available' => (int) floor($stock),
                );
                $shortfalls[] = $shortfall;

                if ($available_only) {
                    $credit += round($item->price * ((int) $item->qty - $available_qty), 2);
                }
            }

            if ($available_qty > 0) {
                $lines[] = array(
                    'product_code'     => $item->product_code,
                    'product_name'     => $item->product_name,
                    'product_category' => 0,
                    'cost'             => 0.0,
                    'price'            => $item->price,
                    'qty'              => $available_qty,
                );
            }
        }

        if (count($shortfalls) > 0 && !$available_only) {
            return array(
                'success'   => false,
                'message'   => 'Some items have insufficient stock.',
                'data'      => array('shortfalls' => $shortfalls),
            );
        }

        if (count($lines) === 0) {
            return array('success' => false, 'message' => 'No available items to fulfil.');
        }

        // Fill in product details (category + cost) for each line.
        foreach ($lines as $idx => $line) {
            $product = $this->db->get_where('products', array('code' => $line['product_code']))->row();
            if ($product) {
                $lines[$idx]['product_category'] = $product->category;
                $lines[$idx]['cost']             = $product->purchase_price;
            }
        }

        $tm = date('Y-m-d H:i:s', time());

        $customer = $order->customer;
        $cust_email = ($customer && !empty($customer->email)) ? $customer->email : '';

        $total_items = 0;
        foreach ($lines as $line) {
            $total_items += $line['qty'];
        }

        // Payment method mapping (POS conventions: 1 = Cash, 8 = Transfer).
        if ($order->payment_mode === 'bank_transfer') {
            $pay_method_id   = 8;
            $pay_method_name = 'BANK TRANSFER';
        } else {
            $pay_method_id   = 1;
            $pay_method_name = 'Cash';
        }

        $outlet_name    = $outlet ? $outlet->name : '';
        $outlet_address = $outlet ? $outlet->address : '';
        $outlet_contact = $outlet ? $outlet->contact_number : '';
        $outlet_footer  = $outlet ? $outlet->receipt_footer : '';

        $this->db->insert('orders', array(
            'customer_id'          => (int) $order->customer_id,
            'customer_name'        => $order->customer_name,
            'customer_email'       => $cust_email,
            'customer_mobile'      => $order->customer_mobile,
            'ordered_datetime'     => $tm,
            'outlet_id'            => $outlet_id,
            'outlet_name'          => $outlet_name,
            'outlet_address'       => $outlet_address,
            'outlet_contact'       => $outlet_contact,
            'outlet_receipt_footer'=> $outlet_footer,
            'gift_card'            => '',
            'subtotal'             => $order->subtotal,
            'discount_total'       => 0,
            'discount_percentage'  => '',
            'tax'                  => 0,
            'grandtotal'           => $order->grandtotal,
            'total_items'          => $total_items,
            'payment_method'       => $pay_method_id,
            'payment_method_name'  => $pay_method_name,
            'cheque_number'        => '',
            'paid_amt'             => $order->grandtotal,
            'return_change'        => 0,
            'created_user_id'      => $user_id,
            'fullname'             => $user ? $user->fullname : '',
            'created_datetime'     => $tm,
            'updated_user_id'      => '0',
            'updated_datetime'     => '0000-00-00 00:00:00',
            'vt_status'            => '1',
            'status'               => '1',
            'refund_status'        => '0',
            'remark'               => '',
            'card_number'          => '',
            'current_balance'      => '',
        ));
        $pos_order_id = $this->db->insert_id();

        foreach ($lines as $line) {
            $this->db->insert('order_items', array(
                'order_id'         => $pos_order_id,
                'product_code'     => $line['product_code'],
                'product_name'     => $line['product_name'],
                'product_category' => $line['product_category'],
                'cost'             => $line['cost'],
                'price'            => $line['price'],
                'qty'              => $line['qty'],
                'created_user_id'  => $user_id,
                'created_datetime' => $tm,
                'updated_user_id'  => '0',
                'updated_datetime' => '0000-00-00 00:00:00',
                'status'           => '1',
            ));

            $this->deduct_stock($line['product_code'], $outlet_id, $line['qty']);
        }

        // Record the payment on the POS order.
        $this->db->insert('order_payments', array(
            'order_id'           => $pos_order_id,
            'payment_method_id'  => $pay_method_id,
            'payment_method_name'=> $pay_method_name,
            'payment_amount'     => $order->grandtotal,
            'number'             => '',
            'created_user_id'    => $user_id,
            'created_datetime'   => $tm,
            'updated_user_id'    => '0',
            'updated_datetime'   => '0000-00-00 00:00:00',
            'status'             => '1',
            'unpaid_amt'         => 0,
        ));

        // Shortfall -> customer credit (only in "available only" mode).
        // Through the shared funnel: records the customer's old vt_status balance on
        // their first deposit and stores the outstanding this row produced.
        if ($available_only && $credit > 0) {
            $this->load->model('Constant_model');

            $this->Constant_model->post_ledger_entry(array(
                'customer_id'       => (int) $order->customer_id,
                'entry_type'        => 'credit',
                'amount'            => $credit,
                'payment_method_id' => null,
                'payment_method_name'=> 'Online Store Shortfall',
                'reference_id'      => 'SHOP-' . $order->order_number,
                'note'              => 'Credit for out-of-stock items on online order ' . $order->order_number,
                'created_user_id'   => $user_id,
                'created_datetime'  => $tm,
            ));
        }

        $this->db->where('id', $order_id);
        $this->db->update('shop_orders', array(
            'pos_order_id'      => $pos_order_id,
            'status'            => 'confirmed',
            'payment_status'    => 'paid',
            'updated_user_id'   => $user_id,
            'updated_datetime'  => $tm,
        ));

        $this->notify_order_stage($order_id, 'payment_confirmed', 'Payment confirmed for your order ' . $order->order_number . '.');

        $this->db->save_queries = false;

        return array(
            'success'      => true,
            'message'      => 'Order confirmed.',
            'data'         => array(
                'pos_order_id' => $pos_order_id,
                'shortfalls'   => $shortfalls,
                'credit'       => $credit,
            ),
        );
    }

    private function stock_qty($product_code, $outlet_id)
    {
        $this->db->select('COALESCE(SUM(qty), 0) AS qty', false);
        $this->db->where('product_code', $product_code);
        $this->db->where('outlet_id', $outlet_id);
        $row = $this->db->get('inventory')->row();
        $this->db->save_queries = false;

        return $row ? (float) $row->qty : 0.0;
    }

    private function deduct_stock($product_code, $outlet_id, $qty)
    {
        $qty = (int) $qty;
        if ($qty <= 0) {
            return;
        }

        // MyISAM-safe conditional UPDATE (never go negative).
        $this->db->where('product_code', $product_code);
        $this->db->where('outlet_id', $outlet_id);
        $this->db->set('qty', 'qty - ' . $qty, false);
        $this->db->update('inventory');

        // Keep daily count in sync (same helper the POS uses).
        if (isset($this->Constant_model) && method_exists($this->Constant_model, 'update_daily_count')) {
            $date = date('Y-m-d H:i:s', time());
            $new_qty = $this->stock_qty($product_code, $outlet_id);
            $this->Constant_model->update_daily_count($product_code, $date, $new_qty);
        }

        $this->db->save_queries = false;
    }

    // Record a customer-facing notification for an order-stage change.
    private function notify_order_stage($order_id, $stage, $message)
    {
        if (!function_exists('shop_notify')) {
            return;
        }

        $order = $this->db->get_where('shop_orders', array('id' => (int) $order_id))->row();
        if (!$order) {
            return;
        }

        shop_notify((int) $order->customer_id, (int) $order->id, $order->order_number, $stage, $message);
    }

    // ---------------------------------------------------------------
    // Shipping
    // ---------------------------------------------------------------

    public function assign_shipper($order_id, $shipper_id, $user_id)
    {
        $this->db->where('id', $order_id);
        $this->db->update('shop_orders', array(
            'assigned_shipper_id' => (int) $shipper_id,
            'status'              => 'processing',
            'updated_user_id'     => $user_id,
            'updated_datetime'    => date('Y-m-d H:i:s', time()),
        ));

        $this->notify_order_stage($order_id, 'processing', 'Your order is now being processed.');

        $this->db->save_queries = false;

        return array('success' => true, 'message' => 'Shipper assigned.');
    }

    public function mark_shipped($order_id, $user_id)
    {
        $this->db->where('id', $order_id);
        $this->db->update('shop_orders', array(
            'status'             => 'shipped',
            'shipped_datetime'   => date('Y-m-d H:i:s', time()),
            'updated_user_id'    => $user_id,
            'updated_datetime'   => date('Y-m-d H:i:s', time()),
        ));

        $this->notify_order_stage($order_id, 'shipped', 'Your order has been shipped.');

        $this->db->save_queries = false;

        return array('success' => true, 'message' => 'Marked as shipped.');
    }

    public function mark_delivered($order_id, $user_id)
    {
        $this->db->where('id', $order_id);
        $this->db->update('shop_orders', array(
            'status'               => 'delivered',
            'delivered_datetime'   => date('Y-m-d H:i:s', time()),
            'updated_user_id'      => $user_id,
            'updated_datetime'     => date('Y-m-d H:i:s', time()),
        ));

        $this->notify_order_stage($order_id, 'delivered', 'Your order has been delivered.');

        $this->db->save_queries = false;

        return array('success' => true, 'message' => 'Marked as delivered.');
    }

    public function mark_ready_pickup($order_id, $user_id)
    {
        $this->db->where('id', $order_id);
        $this->db->update('shop_orders', array(
            'status'            => 'ready_for_pickup',
            'updated_user_id'   => $user_id,
            'updated_datetime'  => date('Y-m-d H:i:s', time()),
        ));

        $this->notify_order_stage($order_id, 'ready_for_pickup', 'Your order is ready for pickup.');

        $this->db->save_queries = false;

        return array('success' => true, 'message' => 'Marked as ready for pickup.');
    }

    public function mark_picked_up($order_id, $user_id)
    {
        $this->db->where('id', $order_id);
        $this->db->update('shop_orders', array(
            'status'            => 'picked_up',
            'updated_user_id'   => $user_id,
            'updated_datetime'  => date('Y-m-d H:i:s', time()),
        ));

        $this->notify_order_stage($order_id, 'picked_up', 'Your order has been picked up.');

        $this->db->save_queries = false;

        return array('success' => true, 'message' => 'Marked as picked up.');
    }
}
