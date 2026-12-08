<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Supply links between two tenants (registry only) — stage S11.
 *
 * docs/online/INTER_TENANT_TRADE.md §4.4.
 *
 * A link is the commercial permission for one tenant to supply another: the
 * buyer asks, the supplier approves, and only then does the buyer appear at the
 * supplier's till or as a source of purchase orders.
 *
 * This model touches the REGISTRY database and nothing else. It never opens a
 * tenant database — the delivery worker does that, and only the worker
 * (`docs/online/MULTITENANT.md` §6).
 */
class Tenant_link_model extends CI_Model
{
    /** @var CI_DB_driver */
    protected $ll;

    public function __construct()
    {
        parent::__construct();
        $this->ll = $this->load->database('landlord', TRUE);
    }

    /**
     * Links visible to one tenant, either side, with the counterpart's name and
     * key so a screen never has to join the registry itself.
     *
     * @param int    $tenant_id
     * @param string $side  'supplier' | 'buyer' | '' (both)
     * @param string $status '' = every state
     * @return object[]
     */
    public function for_tenant($tenant_id, $side = '', $status = '')
    {
        $tenant_id = (int) $tenant_id;

        $sql = 'SELECT l.*,'
             . ' s.tenant_key AS supplier_key, s.name AS supplier_name, s.db_name AS supplier_db,'
             . ' b.tenant_key AS buyer_key,    b.name AS buyer_name,    b.db_name AS buyer_db'
             . ' FROM tenant_links l'
             . ' JOIN tenants s ON s.id = l.supplier_tenant_id'
             . ' JOIN tenants b ON b.id = l.buyer_tenant_id'
             . ' WHERE 1 = 1';

        $params = array();

        if ($side === 'supplier') {
            $sql .= ' AND l.supplier_tenant_id = ?';
            $params[] = $tenant_id;
        } elseif ($side === 'buyer') {
            $sql .= ' AND l.buyer_tenant_id = ?';
            $params[] = $tenant_id;
        } else {
            $sql .= ' AND (l.supplier_tenant_id = ? OR l.buyer_tenant_id = ?)';
            $params[] = $tenant_id;
            $params[] = $tenant_id;
        }

        if ($status !== '') {
            $sql .= ' AND l.status = ?';
            $params[] = $status;
        }

        $sql .= ' ORDER BY l.status = \'active\' DESC, b.name ASC';

        return $this->ll->query($sql, $params)->result();
    }

    /** @return object|null */
    public function find($id)
    {
        $row = $this->ll->get_where('tenant_links', array('id' => (int) $id))->row();

        return $row ? $row : null;
    }

    /** @return object|null */
    public function find_pair($supplier_id, $buyer_id)
    {
        $row = $this->ll->get_where('tenant_links', array(
            'supplier_tenant_id' => (int) $supplier_id,
            'buyer_tenant_id'    => (int) $buyer_id,
        ))->row();

        return $row ? $row : null;
    }

    /**
     * Buyers a supplier may sell to right now — the till's linked-tenant list.
     * Only `active` links: a paused link must not offer the buyer at the counter.
     *
     * @param int $supplier_id
     * @return object[]
     */
    public function active_buyers($supplier_id)
    {
        return $this->for_tenant($supplier_id, 'supplier', 'active');
    }

    /** Suppliers a buyer may receive from right now. */
    public function active_suppliers($buyer_id)
    {
        return $this->for_tenant($buyer_id, 'buyer', 'active');
    }

    /**
     * Open a link in the `invited` state. Nothing happens at either till until
     * approve() is called — both sides must consent (§4.4).
     *
     * @param array $data supplier_tenant_id, buyer_tenant_id, match_mode,
     *                    price_source, grade, credit_limit, notes, requested_by
     * @return int|false new link id, false when the pair already exists
     */
    public function request(array $data)
    {
        $supplier = isset($data['supplier_tenant_id']) ? (int) $data['supplier_tenant_id'] : 0;
        $buyer    = isset($data['buyer_tenant_id']) ? (int) $data['buyer_tenant_id'] : 0;

        if ($supplier <= 0 || $buyer <= 0 || $supplier === $buyer) {
            return false;
        }
        if ($this->find_pair($supplier, $buyer) !== null) {
            return false;
        }

        $row = array(
            'supplier_tenant_id' => $supplier,
            'buyer_tenant_id'    => $buyer,
            'status'             => 'invited',
            'match_mode'         => $this->pick($data, 'match_mode', array('code', 'map'), 'code'),
            'price_source'       => $this->pick($data, 'price_source', array('retail', 'wholesale', 'supplier'), 'wholesale'),
            'grade'              => $this->pick($data, 'grade', array('group', 'network'), 'group'),
            'credit_limit'       => isset($data['credit_limit']) ? round((float) $data['credit_limit'], 2) : 0.00,
            'auto_deliver'       => (isset($data['auto_deliver']) && (int) $data['auto_deliver'] === 0) ? 0 : 1,
            'notes'              => isset($data['notes']) ? substr((string) $data['notes'], 0, 255) : null,
            'requested_by'       => isset($data['requested_by']) ? (int) $data['requested_by'] : null,
            'created_datetime'   => date('Y-m-d H:i:s', time()),
        );

        $this->ll->insert('tenant_links', $row);

        return (int) $this->ll->insert_id();
    }

    /**
     * Approve an invitation (supplier side) or reactivate a paused link.
     *
     * @param int $id
     * @param int $approved_by
     * @return bool
     */
    public function approve($id, $approved_by)
    {
        $id = (int) $id;
        if ($id <= 0) {
            return false;
        }

        $this->ll->where('id', $id)
                 ->where_in('status', array('invited', 'paused'))
                 ->update('tenant_links', array(
                     'status'            => 'active',
                     'approved_by'       => (int) $approved_by,
                     'approved_datetime' => date('Y-m-d H:i:s', time()),
                     'updated_datetime'  => date('Y-m-d H:i:s', time()),
                 ));

        return ($this->ll->affected_rows() > 0);
    }

    /**
     * Change the state of a link. `revoked` is final for new supply sales but
     * the row stays: deliveries already made must remain explainable.
     *
     * @param int    $id
     * @param string $status invited|active|paused|revoked
     * @return bool
     */
    public function set_status($id, $status)
    {
        if (!in_array($status, array('invited', 'active', 'paused', 'revoked'), true)) {
            return false;
        }

        $this->ll->where('id', (int) $id)->update('tenant_links', array(
            'status'           => $status,
            'updated_datetime' => date('Y-m-d H:i:s', time()),
        ));

        return ($this->ll->affected_rows() > 0);
    }

    /** Tune an existing link (matching mode, pricing, credit limit, delivery). */
    public function update_settings($id, array $data)
    {
        $row = array('updated_datetime' => date('Y-m-d H:i:s', time()));

        if (isset($data['match_mode'])) {
            $row['match_mode'] = $this->pick($data, 'match_mode', array('code', 'map'), 'code');
        }
        if (isset($data['price_source'])) {
            $row['price_source'] = $this->pick($data, 'price_source', array('retail', 'wholesale', 'supplier'), 'wholesale');
        }
        if (isset($data['grade'])) {
            $row['grade'] = $this->pick($data, 'grade', array('group', 'network'), 'group');
        }
        if (isset($data['credit_limit'])) {
            $row['credit_limit'] = round((float) $data['credit_limit'], 2);
        }
        if (isset($data['auto_deliver'])) {
            $row['auto_deliver'] = ((int) $data['auto_deliver'] === 1) ? 1 : 0;
        }
        if (isset($data['notes'])) {
            $row['notes'] = substr((string) $data['notes'], 0, 255);
        }

        $this->ll->where('id', (int) $id)->update('tenant_links', $row);

        return ($this->ll->affected_rows() > 0);
    }

    /** Whitelist one value, or `$fallback` when it is not allowed. */
    private function pick(array $data, $key, array $allowed, $fallback)
    {
        $v = isset($data[$key]) ? (string) $data[$key] : '';

        return in_array($v, $allowed, true) ? $v : $fallback;
    }
}
