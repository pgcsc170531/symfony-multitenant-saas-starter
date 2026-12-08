<?php
//defined('BASEPATH') OR exit('No direct script access allowed');

class Debit_model extends CI_Model
{
    public function __construct()
    {
        // Call the Model constructor
        parent::__construct();
        $this->load->database();
    }

    // The list behind the old invoice screens. It follows the SAME per-customer rule
    // as the balance: while a customer is still on the old system their vt_status
    // debtors are listed, and once their carry is recorded only the orders opened
    // after it are — so the same sale can never be offered for payment twice.
    public function record_debit_count()
    {
        $this->load->model('Constant_model');

        $query = $this->db->query(
            "SELECT o.id FROM orders o " . $this->Constant_model->carry_join_sql() .
            " WHERE o.status = '1' AND (" . $this->Constant_model->orders_due_where_sql() . ")"
        );

        $this->db->save_queries = false;

        return $query->num_rows();
    }

    public function fetch_debit_data($limit, $start)
    {
        $this->load->model('Constant_model');

        $query = $this->db->query(
            "SELECT o.* FROM orders o " . $this->Constant_model->carry_join_sql() .
            " WHERE o.status = '1' AND (" . $this->Constant_model->orders_due_where_sql() . ")" .
            " ORDER BY o.id DESC LIMIT " . (int) $start . ", " . (int) $limit
        );

        $result = $query->result();

        $this->db->save_queries = false;

        return $result;
    }

    // Running ledger balance for a customer. Delegates to the ONE definition
    // (Constant_model::customer_balance) so no screen can drift from another:
    //
    //   balance = SUM(ledger debit) - SUM(ledger credit)   [opening entries included]
    //           + SUM(orders due)                          [post-cutover sales]
    public function customer_outstanding($customer_id)
    {
        $this->load->model('Constant_model');

        return (float) $this->Constant_model->customer_balance($customer_id);
    }

    // Every ledger write goes through Constant_model::post_ledger_entry() — it
    // records the customer's old vt_status balance the first time money is received
    // and stores the outstanding each row produced (receipt reprints read it back).
    public function insert_ledger_entry($data)
    {
        $this->load->model('Constant_model');

        return $this->Constant_model->post_ledger_entry($data);
    }

    public function update_ledger_entry($id, $data)
    {
        $this->load->model('Constant_model');

        $entry = $this->db->get_where('customer_ledger', array('id' => $id))->row();

        $this->db->where('id', $id);
        $this->db->update('customer_ledger', $data);

        // The stored outstanding of this row and of every later row has moved.
        if ($entry) {
            $this->Constant_model->rebuild_ledger_balances($entry->customer_id);
        }

        return $this->db->affected_rows() > 0;
    }

    // Soft delete a ledger entry (sets deleted_at + audit trail).
    public function soft_delete_ledger_entry($id, $user_id)
    {
        $this->db->where('id', $id);
        $this->db->update('customer_ledger', array(
            'deleted_at'      => date('Y-m-d H:i:s', time()),
            'updated_user_id' => $user_id,
            'updated_datetime'=> date('Y-m-d H:i:s', time()),
        ));

        return $this->db->affected_rows() > 0;
    }
}
