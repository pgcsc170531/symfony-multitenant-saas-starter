<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Tenants (landlord tier) — the registry of businesses.
 *
 * Only the registry is touched here. A tenant's own records live in its own
 * database (sp_{key}); this model never opens one.
 *
 * Stage S4.
 */
class Tenant_model extends CI_Model
{
    /** @var CI_DB_driver */
    protected $ll;

    public function __construct()
    {
        parent::__construct();
        $this->ll = $this->load->database('landlord', TRUE);
    }

    /**
     * List with the two facts an operator asks first: plan and period end.
     *
     * @param string $q      search on name/key/db host
     * @param string $status ''|active|suspended|...
     * @return object[]
     */
    public function search($q = '', $status = '')
    {
        $sql = 'SELECT t.*, p.name AS plan_name,'
             . ' (SELECT MAX(s.period_end) FROM subscriptions s'
             . '   WHERE s.tenant_id = t.id'
             . '     AND s.status IN (\'trialing\',\'active\',\'past_due\')) AS period_end,'
             . ' (SELECT COUNT(*) FROM invoices i'
             . '   WHERE i.tenant_id = t.id AND i.status = \'issued\') AS unpaid_invoices,'
             . ' (SELECT d.host FROM tenant_domains d'
             . '   WHERE d.tenant_id = t.id ORDER BY d.is_primary DESC, d.id ASC LIMIT 1) AS primary_host'
             . ' FROM tenants t'
             . ' LEFT JOIN plans p ON p.id = t.plan_id'
             . ' WHERE 1 = 1';

        $params = array();

        if ($q !== '') {
            $sql .= ' AND (t.name LIKE ? OR t.tenant_key LIKE ? OR t.db_name LIKE ?'
                  . ' OR EXISTS (SELECT 1 FROM tenant_domains d2'
                  . '             WHERE d2.tenant_id = t.id AND d2.host LIKE ?))';
            $like = '%' . $q . '%';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        if ($status !== '') {
            $sql .= ' AND t.status = ?';
            $params[] = $status;
        }

        $sql .= ' ORDER BY t.created_datetime DESC, t.id DESC';

        return $this->ll->query($sql, $params)->result();
    }

    /**
     * @param int $id
     * @return object|null
     */
    public function get($id)
    {
        $sql = 'SELECT t.*, p.name AS plan_name, p.code AS plan_code'
             . ' FROM tenants t LEFT JOIN plans p ON p.id = t.plan_id'
             . ' WHERE t.id = ? LIMIT 1';

        return $this->ll->query($sql, array((int) $id))->row();
    }

    /**
     * @param string $key
     * @return bool
     */
    public function key_exists($key)
    {
        return (int) $this->ll->where('tenant_key', $key)->count_all_results('tenants') > 0;
    }

    /**
     * @param string $db_name
     * @return bool
     */
    public function db_exists($db_name)
    {
        return (int) $this->ll->where('db_name', $db_name)->count_all_results('tenants') > 0;
    }

    /**
     * @param array $data
     * @return int tenant id
     */
    public function create(array $data)
    {
        $this->ll->insert('tenants', array(
            'tenant_key'       => $data['tenant_key'],
            'name'             => $data['name'],
            'db_name'          => $data['db_name'],
            'status'           => 'requested',
            'plan_id'          => $data['plan_id'] ? (int) $data['plan_id'] : null,
            'contact_name'     => $data['contact_name'],
            'contact_email'    => $data['contact_email'],
            'contact_phone'    => $data['contact_phone'],
            'notes'            => $data['notes'],
            'created_datetime' => date('Y-m-d H:i:s'),
        ));

        return (int) $this->ll->insert_id();
    }

    /**
     * Contact details and notes only. The key and database name are immutable
     * once a business is live: both are part of its address.
     *
     * @param int   $id
     * @param array $data
     */
    public function update_contact($id, array $data)
    {
        $this->ll->where('id', (int) $id)->update('tenants', array(
            'name'             => $data['name'],
            'contact_name'     => $data['contact_name'],
            'contact_email'    => $data['contact_email'],
            'contact_phone'    => $data['contact_phone'],
            'notes'            => $data['notes'],
            'updated_datetime' => date('Y-m-d H:i:s'),
        ));
    }

    /**
     * @param int    $id
     * @param string $status
     */
    public function set_status($id, $status)
    {
        $this->ll->where('id', (int) $id)->update('tenants', array(
            'status'           => $status,
            'updated_datetime' => date('Y-m-d H:i:s'),
        ));
    }

    /**
     * @param int $tenant_id
     * @return object[]
     */
    public function domains($tenant_id)
    {
        return $this->ll
            ->where('tenant_id', (int) $tenant_id)
            ->order_by('is_primary', 'DESC')
            ->order_by('id', 'ASC')
            ->get('tenant_domains')
            ->result();
    }

    /**
     * @param int    $tenant_id
     * @param string $host
     * @param bool   $primary
     * @return bool true when stored, false when the host already belongs to someone
     */
    public function add_domain($tenant_id, $host, $primary = false)
    {
        $host = strtolower(trim($host, " \t\n\r."));

        if ((int) $this->ll->where('host', $host)->count_all_results('tenant_domains') > 0) {
            return false;
        }

        $this->ll->insert('tenant_domains', array(
            'tenant_id'        => (int) $tenant_id,
            'host'             => $host,
            'is_primary'       => $primary ? 1 : 0,
            'created_datetime' => date('Y-m-d H:i:s'),
        ));

        return true;
    }

    /**
     * Tenant count per status, for the dashboard.
     *
     * @return array<string,int>
     */
    public function counts_by_status()
    {
        $out = array('requested' => 0, 'provisioning' => 0, 'active' => 0,
                     'suspended' => 0, 'closed' => 0, 'failed' => 0);

        $rows = $this->ll
            ->select('status, COUNT(*) AS total', false)
            ->group_by('status')
            ->get('tenants')
            ->result();

        foreach ($rows as $row) {
            $out[$row->status] = (int) $row->total;
        }

        return $out;
    }

    /**
     * Active tenants whose paid period ends within $days days.
     *
     * @param int $days
     * @return object[]
     */
    public function expiring_within($days = 14)
    {
        $sql = 'SELECT t.id, t.tenant_key, t.name, t.status,'
             . ' (SELECT MAX(s.period_end) FROM subscriptions s'
             . '   WHERE s.tenant_id = t.id'
             . '     AND s.status IN (\'trialing\',\'active\',\'past_due\')) AS period_end'
             . ' FROM tenants t'
             . ' WHERE t.status = \'active\''
             . ' HAVING period_end IS NOT NULL'
             . ' AND period_end <= DATE_ADD(CURDATE(), INTERVAL ? DAY)'
             . ' ORDER BY period_end ASC';

        return $this->ll->query($sql, array((int) $days))->result();
    }
}
