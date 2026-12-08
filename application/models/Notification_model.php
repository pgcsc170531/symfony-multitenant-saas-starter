<?php
defined('BASEPATH') or exit('No direct script access allowed');

class Notification_model extends CI_Model
{
    public function __construct()
    {
        parent::__construct();
        $this->load->database();
    }

    public function add($user_id, $type, $title, $message = '', $link = null)
    {
        $this->db->insert('notifications', array(
            'user_id'          => $user_id,
            'type'             => $type,
            'title'            => $title,
            'message'          => $message,
            'link'             => $link,
            'is_read'          => 0,
            'created_datetime' => date('Y-m-d H:i:s', time()),
        ));

        return $this->db->insert_id();
    }

    public function unread_count($user_id)
    {
        $this->db->where('is_read', 0);
        $this->db->group_start();
        $this->db->where('user_id', $user_id);
        $this->db->or_where('user_id IS NULL', null, false);
        $this->db->group_end();

        return $this->db->count_all_results('notifications');
    }

    public function feed($user_id, $limit = 30)
    {
        $this->db->group_start();
        $this->db->where('user_id', $user_id);
        $this->db->or_where('user_id IS NULL', null, false);
        $this->db->group_end();
        $this->db->order_by('id', 'DESC');
        $this->db->limit($limit);
        $result = $this->db->get('notifications')->result();
        $this->db->save_queries = false;

        return $result;
    }

    public function mark_read($id, $user_id)
    {
        $this->db->where('id', $id);
        $this->db->group_start();
        $this->db->where('user_id', $user_id);
        $this->db->or_where('user_id IS NULL', null, false);
        $this->db->group_end();
        $this->db->update('notifications', array('is_read' => 1));
    }

    public function mark_all_read($user_id)
    {
        $this->db->where('is_read', 0);
        $this->db->group_start();
        $this->db->where('user_id', $user_id);
        $this->db->or_where('user_id IS NULL', null, false);
        $this->db->group_end();
        $this->db->update('notifications', array('is_read' => 1));
    }

    // Threshold alert: low stock (summed inventory qty between 1 and 5).
    public function generate_low_stock_alerts()
    {
        $rows = $this->db->query("
            SELECT p.code, p.name, COALESCE(SUM(i.qty), 0) AS qty
            FROM products p
            LEFT JOIN inventory i ON i.product_code = p.code
            GROUP BY p.code, p.name
            HAVING qty > 0 AND qty <= 5
            ORDER BY qty ASC
            LIMIT 15
        ")->result();

        foreach ($rows as $r) {
            $exists = $this->db->query("SELECT id FROM notifications WHERE type = 'low_stock' AND title = '" . $this->db->escape_str($r->name) . "' AND DATE(created_datetime) = CURDATE()")->num_rows();
            if (!$exists) {
                $this->add(null, 'low_stock', 'Low stock: ' . $r->name, 'Only ' . $r->qty . ' left in stock (' . $r->code . ').', base_url() . 'dashboard/low_stock');
            }
        }
    }

    // Admin alert: high-value expenses for today (>= 10000).
    public function generate_high_expense_alerts($threshold = 10000)
    {
        $rows = $this->db->query("
            SELECT id, expenses_number, amount, reason
            FROM expenses
            WHERE status = 1 AND amount >= " . (float) $threshold . " AND DATE(created_datetime) = CURDATE()
            ORDER BY amount DESC
            LIMIT 10
        ")->result();

        foreach ($rows as $r) {
            $exists = $this->db->query("SELECT id FROM notifications WHERE type = 'high_expense' AND title = '" . $this->db->escape_str($r->expenses_number) . "' AND DATE(created_datetime) = CURDATE()")->num_rows();
            if (!$exists) {
                $this->add(null, 'high_expense', 'High expense: ' . $r->expenses_number, 'An expense of ' . number_format($r->amount, 2) . ' was recorded.', base_url() . 'expenses/view');
            }
        }
    }
}
