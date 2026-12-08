<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * KYA-HI POS — Online Store model (customer-facing reads + order writing).
 * -----------------------------------------------------------------------
 * Read helpers (catalog, availability, best sellers, balance) and the
 * checkout order writer with the stock re-check gate. Never writes into
 * POS `orders`/`order_items` — that only happens at confirmation in
 * Shopadmin_model.
 */
class Shop_model extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    // ---------------------------------------------------------------
    // Settings & helpers
    // ---------------------------------------------------------------

    public function settings()
    {
        return shop_settings();
    }

    public function online_outlet()
    {
        $id = shop_online_outlet_id();
        $outlet = $this->db->get_where('outlets', array('id' => $id))->row();
        $this->db->save_queries = false;

        return $outlet;
    }

    public function categories()
    {
        $rows = $this->db->get_where('category', array('status' => '1'))->result();
        $this->db->save_queries = false;

        return $rows;
    }

    public function stock_qty($product_code, $outlet_id)
    {
        $this->db->select('COALESCE(SUM(qty), 0) AS qty', false);
        $this->db->where('product_code', $product_code);
        $this->db->where('outlet_id', $outlet_id);
        $row = $this->db->get('inventory')->row();
        $this->db->save_queries = false;

        return $row ? (float) $row->qty : 0.0;
    }

    public function availability($qty, $threshold = null)
    {
        if ($threshold === null) {
            $threshold = shop_low_stock_threshold();
        }

        $qty = (float) $qty;

        if ($qty <= 0) {
            return 'out_of_stock';
        }
        if ($qty <= $threshold) {
            return 'only_a_few';
        }

        return 'available';
    }

    // ---------------------------------------------------------------
    // Catalog
    // ---------------------------------------------------------------

    public function catalog($search = '', $category = 0, $limit = 60, $offset = 0)
    {
        $outlet_id = shop_online_outlet_id();
        $threshold = shop_low_stock_threshold();

        $sql = "SELECT p.id, p.code, p.name, p.thumbnail, p.retail_price, p.wholesale_price, p.category,
                c.name AS category_name, COALESCE(i.qty, 0) AS stock_qty
                FROM products p
                LEFT JOIN category c ON c.id = p.category
                LEFT JOIN (
                    SELECT product_code, SUM(qty) AS qty FROM inventory
                    WHERE outlet_id = " . (int) $outlet_id . " GROUP BY product_code
                ) i ON i.product_code = p.code
                WHERE p.status = '1'";

        if ((int) $category > 0) {
            $sql .= ' AND p.category = ' . (int) $category;
        }

        if (!empty($search)) {
            $like = $this->db->escape_like_str($search);
            $sql .= " AND (p.name LIKE '%" . $like . "%' OR p.code LIKE '%" . $like . "%')";
        }

        $sql .= ' ORDER BY p.name ASC LIMIT ' . (int) $offset . ', ' . (int) $limit;

        $rows = $this->db->query($sql)->result();

        foreach ($rows as $r) {
            $r->selling_price = shop_selling_price($r);
            $r->availability = $this->availability($r->stock_qty, $threshold);
        }

        $this->db->save_queries = false;

        return $rows;
    }

    public function catalog_count($search = '', $category = 0)
    {
        $this->db->from('products');
        $this->db->where('status', '1');

        if ((int) $category > 0) {
            $this->db->where('category', (int) $category);
        }

        if (!empty($search)) {
            $like = $this->db->escape_like_str($search);
            $this->db->group_start();
            $this->db->like('name', $like);
            $this->db->or_like('code', $like);
            $this->db->group_end();
        }

        $count = $this->db->count_all_results();
        $this->db->save_queries = false;

        return $count;
    }

    public function best_sellers($limit = 8)
    {
        $outlet_id = shop_online_outlet_id();
        $threshold = shop_low_stock_threshold();
        $since = date('Y-m-d H:i:s', time() - (90 * 86400));

        $sql = "SELECT p.id, p.code, p.name, p.thumbnail, p.retail_price, p.wholesale_price,
                COALESCE(SUM(oi.qty), 0) AS sold_qty
                FROM order_items oi
                JOIN products p ON p.code = oi.product_code
                WHERE oi.status = '1' AND oi.created_datetime >= '" . $since . "'
                  AND p.status = '1'
                GROUP BY oi.product_code
                ORDER BY sold_qty DESC
                LIMIT " . (int) $limit;

        $rows = $this->db->query($sql)->result();

        foreach ($rows as $r) {
            $r->selling_price = shop_selling_price($r);
            $r->stock_qty = $this->stock_qty($r->code, $outlet_id);
            $r->availability = $this->availability($r->stock_qty, $threshold);
        }

        $this->db->save_queries = false;

        return $rows;
    }

    public function product($id)
    {
        $row = $this->db->get_where('products', array('id' => $id, 'status' => '1'))->row();
        $this->db->save_queries = false;

        return $row;
    }

    // ---------------------------------------------------------------
    // Customers
    // ---------------------------------------------------------------

    public function get_customer($id)
    {
        $row = $this->db->get_where('customers', array('id' => $id))->row();
        $this->db->save_queries = false;

        return $row;
    }

    // Match on the last 10 digits (normalized). Most recently created wins.
    public function get_customer_by_mobile($mobile)
    {
        $normalized = normalize_phone($mobile);
        if ($normalized === '') {
            return null;
        }

        $this->db->where("mobile LIKE '%" . $normalized . "'", null, false);
        $this->db->order_by('id', 'DESC');
        $row = $this->db->get('customers')->row();
        $this->db->save_queries = false;

        return $row;
    }

    public function customer_outstanding($customer_id)
    {
        $this->load->model('Debit_model');

        return $this->Debit_model->customer_outstanding($customer_id);
    }

    public function recent_purchases($customer_id, $limit = 10)
    {
        $this->db->where('customer_id', $customer_id);
        $this->db->where('status', '1');
        $this->db->order_by('id', 'DESC');
        $this->db->limit($limit);
        $rows = $this->db->get('orders')->result();

        foreach ($rows as $r) {
            $this->db->select('COALESCE(SUM(qty), 0) AS cnt', false);
            $this->db->where('order_id', $r->id);
            $item = $this->db->get('order_items')->row();
            $r->item_count = $item ? (int) $item->cnt : 0;
        }

        $this->db->save_queries = false;

        return $rows;
    }

    public function customer_orders($customer_id, $limit = 30)
    {
        $this->db->where('customer_id', $customer_id);
        $this->db->order_by('id', 'DESC');
        $this->db->limit($limit);
        $rows = $this->db->get('shop_orders')->result();
        $this->db->save_queries = false;

        return $rows;
    }

    public function notifications($customer_id, $limit = 30)
    {
        if (!$this->db->table_exists('shop_notifications')) {
            return array();
        }

        $this->db->where('customer_id', (int) $customer_id);
        $this->db->order_by('id', 'DESC');
        $this->db->limit($limit);
        $rows = $this->db->get('shop_notifications')->result();
        $this->db->save_queries = false;

        return $rows;
    }

    public function mark_notifications_read($customer_id)
    {
        if (!$this->db->table_exists('shop_notifications')) {
            return;
        }

        $this->db->where('customer_id', (int) $customer_id);
        $this->db->where('read_at IS NULL', null, false);
        $this->db->update('shop_notifications', array('read_at' => date('Y-m-d H:i:s', time())));
        $this->db->save_queries = false;
    }

    public function mark_notification_read($customer_id, $notification_id)
    {
        if (!$this->db->table_exists('shop_notifications')) {
            return;
        }

        $this->db->where('id', (int) $notification_id);
        $this->db->where('customer_id', (int) $customer_id);
        $this->db->update('shop_notifications', array('read_at' => date('Y-m-d H:i:s', time())));
        $this->db->save_queries = false;
    }

    public function get_order($id)
    {
        $order = $this->db->get_where('shop_orders', array('id' => $id))->row();
        if ($order) {
            $order->items = $this->db->get_where('shop_order_items', array('order_id' => $id))->result();
            $order->payments = $this->db->get_where('shop_order_payments', array('order_id' => $id))->result();
        }
        $this->db->save_queries = false;

        return $order;
    }

    public function payment_methods()
    {
        $rows = $this->db->get_where('payment_method', array('status' => '1'))->result();
        $this->db->save_queries = false;

        return $rows;
    }

    // ---------------------------------------------------------------
    // Checkout (stock re-check gate + order creation)
    // ---------------------------------------------------------------

    public function generate_order_number()
    {
        $prefix = 'SO-' . date('Ymd') . '-';

        $this->db->like('order_number', $prefix, 'after');
        $this->db->from('shop_orders');
        $count = $this->db->count_all_results();
        $this->db->save_queries = false;

        return $prefix . str_pad((string) ($count + 1), 4, '0', STR_PAD_LEFT);
    }

    public function create_order($customer_id, $items, $fulfillment, $delivery_address, $delivery_city, $payment_mode)
    {
        $customer = $this->get_customer($customer_id);
        if (!$customer) {
            return array('success' => false, 'message' => 'Customer not found.');
        }

        if (!is_array($items) || count($items) === 0) {
            return array('success' => false, 'message' => 'Your cart is empty.');
        }

        $outlet_id = shop_online_outlet_id();
        $threshold = shop_low_stock_threshold();
        $policy    = shop_checkout_policy();

        $lines    = array();
        $subtotal = 0.0;
        $blocked  = array();

        foreach ($items as $item) {
            $pid = isset($item['product_id']) ? (int) $item['product_id'] : 0;
            $qty = isset($item['qty']) ? (int) $item['qty'] : 0;

            if ($pid <= 0 || $qty <= 0) {
                continue;
            }

            $product = $this->product($pid);
            if (!$product) {
                return array('success' => false, 'message' => 'A product in your cart no longer exists.');
            }

            $price = shop_selling_price($product);
            $stock = $this->stock_qty($product->code, $outlet_id);
            $avail = $this->availability($stock, $threshold);

            $stock_status = 'available';
            if ($qty > $stock) {
                $stock_status = ($stock <= 0) ? 'out_of_stock' : 'partial';
            }

            if ($policy === 'block' && $stock_status !== 'available') {
                $blocked[] = array(
                    'product_id'   => $pid,
                    'name'         => $product->name,
                    'requested'    => $qty,
                    'available'    => (int) $stock,
                    'availability' => $avail,
                );
            }

            $line_total = round($price * $qty, 2);

            $lines[] = array(
                'product_id'   => $pid,
                'product_code' => $product->code,
                'product_name' => $product->name,
                'price'        => $price,
                'qty'          => $qty,
                'line_total'   => $line_total,
                'stock_status' => $stock_status,
            );

            $subtotal += $line_total;
        }

        if (count($lines) === 0) {
            return array('success' => false, 'message' => 'Your cart is empty.');
        }

        if ($policy === 'block' && count($blocked) > 0) {
            return array(
                'success' => false,
                'message' => 'Some items are no longer available. Please adjust your cart.',
                'data'    => array('blocked' => $blocked),
            );
        }

        // Delivery fee.
        $s = shop_settings();
        $delivery_fee = 0.0;
        if ($fulfillment === 'delivery') {
            $fee       = ($s && isset($s->ecommerce_delivery_fee)) ? (float) $s->ecommerce_delivery_fee : 0.0;
            $free_from = ($s && isset($s->ecommerce_free_delivery_threshold)) ? (float) $s->ecommerce_free_delivery_threshold : 0.0;
            if ($free_from > 0 && $subtotal >= $free_from) {
                $fee = 0.0;
            }
            $delivery_fee = $fee;
        }

        $subtotal   = round($subtotal, 2);
        $grandtotal = round($subtotal + $delivery_fee, 2);

        $order_number = $this->generate_order_number();
        $tm = date('Y-m-d H:i:s', time());

        $is_delivery = ($fulfillment === 'delivery');

        $this->db->insert('shop_orders', array(
            'order_number'    => $order_number,
            'customer_id'     => (int) $customer_id,
            'customer_name'   => $customer->fullname,
            'customer_mobile' => $customer->mobile,
            'subtotal'        => $subtotal,
            'delivery_fee'    => $delivery_fee,
            'grandtotal'      => $grandtotal,
            'fulfillment'     => $is_delivery ? 'delivery' : 'pickup',
            'pickup_outlet_id'=> $is_delivery ? null : $outlet_id,
            'delivery_address'=> $is_delivery ? strip_tags($delivery_address) : null,
            'delivery_city'   => $is_delivery ? strip_tags($delivery_city) : null,
            'payment_mode'    => ($payment_mode === 'bank_transfer') ? 'bank_transfer' : 'cod',
            'payment_status'  => ($payment_mode === 'bank_transfer') ? 'pending_confirmation' : 'unpaid',
            'status'          => 'pending',
            'created_datetime'=> $tm,
        ));
        $order_id = $this->db->insert_id();

        foreach ($lines as $line) {
            $this->db->insert('shop_order_items', array(
                'order_id'     => $order_id,
                'product_id'   => $line['product_id'],
                'product_code' => $line['product_code'],
                'product_name' => $line['product_name'],
                'price'        => $line['price'],
                'qty'          => $line['qty'],
                'line_total'   => $line['line_total'],
                'stock_status' => $line['stock_status'],
            ));
        }

        if (function_exists('shop_notify')) {
            shop_notify((int) $customer_id, $order_id, $order_number, 'order_placed', 'Your order ' . $order_number . ' has been placed.');
        }

        $this->db->save_queries = false;

        return array(
            'success'      => true,
            'message'      => 'Order placed.',
            'order_id'     => $order_id,
            'order_number' => $order_number,
        );
    }

    public function save_proof($order_id, $customer_id, $proof_file)
    {
        $order = $this->get_order($order_id);
        if (!$order) {
            return array('success' => false, 'message' => 'Order not found.');
        }
        if ((int) $order->customer_id !== (int) $customer_id) {
            return array('success' => false, 'message' => 'Unauthorized.');
        }

        $this->db->insert('shop_order_payments', array(
            'order_id'           => (int) $order_id,
            'payment_method_id'  => null,
            'payment_method_name'=> 'Bank Transfer',
            'amount'             => $order->grandtotal,
            'proof_file'         => $proof_file,
            'status'             => 'pending_confirmation',
            'created_datetime'   => date('Y-m-d H:i:s', time()),
        ));

        $this->db->where('id', $order_id);
        $this->db->update('shop_orders', array('payment_status' => 'pending_confirmation'));

        $this->db->save_queries = false;

        return array('success' => true, 'message' => 'Payment proof uploaded.');
    }

    // Customer taps "I've sent my payment proof on WhatsApp" on the order page.
    public function mark_proof_sent($order_id, $customer_id)
    {
        $order = $this->get_order($order_id);
        if (!$order) {
            return array('success' => false, 'message' => 'Order not found.');
        }
        if ((int) $order->customer_id !== (int) $customer_id) {
            return array('success' => false, 'message' => 'Unauthorized.');
        }
        if (!$this->db->field_exists('proof_sent_datetime', 'shop_orders')) {
            return array('success' => false, 'message' => 'This feature is not available yet.');
        }

        $this->db->where('id', (int) $order_id);
        $this->db->update('shop_orders', array('proof_sent_datetime' => date('Y-m-d H:i:s', time())));
        $this->db->save_queries = false;

        return array('success' => true, 'message' => 'Thanks! We will confirm your payment shortly.');
    }
}
