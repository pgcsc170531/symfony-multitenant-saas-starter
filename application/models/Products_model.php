<?php
//defined('BASEPATH') OR exit('No direct script access allowed');

class Products_model extends CI_Model
{
    public function __construct()
    {
        // Call the Model constructor
        parent::__construct();
        $this->load->database();
    }

    public function record_category_count()
    {
        $this->db->order_by('id', 'DESC');
        $query = $this->db->get('category');
        $this->db->save_queries = false;

        return $query->num_rows();
    }

    public function fetch_category_data($limit, $start)
    {
        $this->db->order_by('id', 'DESC');
        $this->db->limit($limit, $start);
        $query = $this->db->get('category');

        $result = $query->result();

        $this->db->save_queries = false;

        return $result;
    }

    public function record_product_count($expiry_months = 0)
    {
        if ($expiry_months > 0) {
            $this->db->where('exp_date IS NOT NULL', null, false);
            $this->db->where('exp_date >=', date('Y-m-d'));
            $this->db->where('exp_date <=', date('Y-m-d', strtotime('+'.$expiry_months.' months')));
        }
        $this->db->order_by('id', 'DESC');
        $query = $this->db->get('products');
        $this->db->save_queries = false;

        return $query->num_rows();
    }

    public function fetch_product_data($limit, $start, $expiry_months = 0)
    {
        if ($expiry_months > 0) {
            $this->db->where('exp_date IS NOT NULL', null, false);
            $this->db->where('exp_date >=', date('Y-m-d'));
            $this->db->where('exp_date <=', date('Y-m-d', strtotime('+'.$expiry_months.' months')));
        }
        $this->db->order_by('exp_date IS NULL', '', false);
        $this->db->order_by('exp_date', 'ASC');
        $this->db->order_by('id', 'DESC');
        $this->db->limit($limit, $start);
        $query = $this->db->get('products');

        $result = $query->result();

        $this->db->save_queries = false;

        return $result;
    }

    public function record_label_count()
    {
        $this->db->order_by('id', 'DESC');
        $query = $this->db->get('products');
        $this->db->save_queries = false;

        return $query->num_rows();
    }

    public function fetch_label_data($limit, $start)
    {
        $this->db->order_by('id', 'DESC');
        $this->db->limit($limit, $start);
        $query = $this->db->get('products');

        $result = $query->result();

        $this->db->save_queries = false;

        return $result;
    }

    // Full product list for the printable price list (name, category, wholesale, retail).
    public function fetch_price_list_data()
    {
        $this->db->select('p.id, p.name, p.code, p.category, p.wholesale_price, p.retail_price, c.name AS category_name');
        $this->db->from('products p');
        $this->db->join('category c', 'c.id = p.category', 'left');
        $this->db->order_by('c.name', 'ASC');
        $this->db->order_by('p.name', 'ASC');
        $query = $this->db->get();

        $result = $query->result();

        $this->db->save_queries = false;

        return $result;
    }
}
