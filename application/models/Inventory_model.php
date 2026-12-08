<?php
//defined('BASEPATH') OR exit('No direct script access allowed');

class Inventory_model extends CI_Model
{
    public function __construct()
    {
        // Call the Model constructor
        parent::__construct();
        $this->load->database();
    }

    public function record_product_count($search = '')
    {
        if (!empty($search)) {
            $this->db->like('name', $search);
        }
        $this->db->order_by('id', 'DESC');
        $query = $this->db->get('products');
        $this->db->save_queries = false;

        return $query->num_rows();
    }

    public function fetch_product_data($limit, $start, $search = '')
    {
        if (!empty($search)) {
            $this->db->like('name', $search);
        }
        $this->db->order_by('id', 'DESC');
        $this->db->limit($limit, $start);
        $query = $this->db->get('products');

        $result = $query->result();

        $this->db->save_queries = false;

        return $result;
    }


    public function get_stock_at_date($product_code, $outlet_id, $date)
    {
        // We want the stock at the END of the selected day, so we look for actions AFTER that day.
        $target_date_end = date('Y-m-d 23:59:59', strtotime($date));

        // 1. Get CURRENT Quantity (Start Point)
        $this->db->select('qty');
        $this->db->where('product_code', $product_code);
        $this->db->where('outlet_id', $outlet_id);
        $query = $this->db->get('inventory');
        $current_qty = ($query->num_rows() > 0) ? $query->row()->qty : 0;

        // 2. ADD BACK Sales made AFTER the target date
        // (These items are gone now, but were in stock on that past date)
        $this->db->select_sum('oi.qty');
        $this->db->from('order_items as oi');
        $this->db->join('orders as o', 'o.id = oi.order_id');
        $this->db->where('oi.product_code', $product_code);
        $this->db->where('o.outlet_id', $outlet_id);
        $this->db->where('o.ordered_datetime >', $target_date_end);
        $this->db->where('o.status', 1); // 1 = Valid Sales
        $sales_query = $this->db->get();
        $sales_after = $sales_query->row()->qty ?? 0;

        // 3. SUBTRACT Purchases/Restocks received AFTER the target date
        // (These items are in stock now, but were NOT there on that past date)
        $this->db->select_sum('poi.received_qty');
        $this->db->from('purchase_order_items as poi');
        $this->db->join('purchase_order as po', 'po.id = poi.po_id');
        $this->db->where('poi.product_code', $product_code);
        $this->db->where('po.outlet_id', $outlet_id);
        $this->db->where('po.received_datetime >', $target_date_end); 
        $purchases_after = $this->db->get()->row()->received_qty ?? 0;

        // 4. SUBTRACT Returns made AFTER the target date
        // (Item came back to stock recently. On the past date, it was still "sold/out")
        $this->db->select_sum('ri.qty');
        $this->db->from('return_items as ri');
        $this->db->join('orders as o', 'o.id = ri.order_id');
        $this->db->where('ri.product_code', $product_code);
        $this->db->where('o.outlet_id', $outlet_id);
        $this->db->where('o.updated_datetime >', $target_date_end); // Assuming updated_time handles return time
        $returns_after = $this->db->get()->row()->qty ?? 0;

        // Calculation
        $historic_qty = $current_qty + $sales_after - $purchases_after - $returns_after;

        return ($historic_qty < 0) ? 0 : $historic_qty;
    }
}

