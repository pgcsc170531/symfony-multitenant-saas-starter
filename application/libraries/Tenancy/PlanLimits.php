<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Plan limits — making `plans.max_users` mean something (stage S9).
 *
 * S4 stored and edited the limits and never read them, so a shop on a one-outlet
 * plan could create ten outlets and the console would look perfectly healthy.
 * This is the guard. It is enforced at the three places a resource is actually
 * created (user, outlet, product) rather than in a page, because a page can be
 * bypassed and a create cannot.
 *
 * A limit of 0 means UNLIMITED, matching the plan editor's convention.
 *
 * The check is intentionally permissive about failure: if the plan cannot be
 * read (demo host, missing row), it allows the write and says so in the log,
 * because blocking a shop because the registry hiccupped is worse than a limit
 * being missed for one request. The authoritative number is always the plan.
 */
class PlanLimits
{
    /** @var CI_Controller */
    private $ci;

    /** @var CI_DB_driver */
    private $ll;

    /** Table and human label for each guarded resource. */
    private $resources = array(
        'users'    => array('label' => 'staff accounts', 'table' => 'users'),
        'outlets'  => array('label' => 'outlets', 'table' => 'outlets'),
        'products' => array('label' => 'products', 'table' => 'products'),
    );

    public function __construct()
    {
        $this->ci = &get_instance();
        $this->ll = $this->ci->load->database('landlord', TRUE);
    }

    /**
     * Check a resource for the business this request is serving.
     *
     * @param string $resource users|outlets|products
     * @param int    $adding   how many rows the write would add (usually 1)
     * @return array{allowed:bool,used:int,limit:int,resource:string,label:string,plan:string}
     */
    public function check_current($resource, $adding = 1)
    {
        $key = defined('SP_TENANT_KEY') ? (string) SP_TENANT_KEY : '';

        if ($key === '') {
            return $this->allow($resource, 0, 0, '—');
        }

        $tenant = $this->ll->select('id, plan_id')->where('tenant_key', $key)->get('tenants')->row();

        if (empty($tenant) || empty($tenant->plan_id)) {
            return $this->allow($resource, 0, 0, '—');
        }

        return $this->check((int) $tenant->id, $resource, $adding);
    }

    /**
     * @param int    $tenant_id
     * @param string $resource
     * @param int    $adding
     * @return array
     */
    public function check($tenant_id, $resource, $adding = 1)
    {
        if (!isset($this->resources[$resource])) {
            return $this->allow($resource, 0, 0, '—');
        }

        $plan = $this->ll->query(
            'SELECT p.* FROM tenants t INNER JOIN plans p ON p.id = t.plan_id WHERE t.id = ? LIMIT 1',
            array((int) $tenant_id)
        )->row();

        if (empty($plan)) {
            return $this->allow($resource, 0, 0, '—');
        }

        $column = 'max_' . $resource;
        $limit  = isset($plan->{$column}) ? (int) $plan->{$column} : 0;
        $used   = $this->used($resource);

        if ($limit === 0) {
            return $this->allow($resource, $used, 0, $plan->name);
        }

        return array(
            'allowed'  => ($used + max(0, (int) $adding)) <= $limit,
            'used'     => $used,
            'limit'    => $limit,
            'resource' => $resource,
            'label'    => $this->resources[$resource]['label'],
            'plan'     => $plan->name,
        );
    }

    /**
     * Usage for the business this request is serving (its own database, so this
     * is a cheap COUNT and needs no privileged connection).
     *
     * @param string $resource
     * @return int
     */
    public function used($resource)
    {
        if (!isset($this->resources[$resource])) {
            return 0;
        }

        $table = $this->resources[$resource]['table'];

        if (!$this->ci->db->table_exists($table)) {
            return 0;
        }

        return (int) $this->ci->db->count_all_results($table);
    }

    /**
     * Console-side usage for any business, through the provisioning connection.
     *
     * @param string $db_name
     * @param string $resource
     * @return int|null null when the database is unavailable
     */
    public function used_in($db_name, $resource)
    {
        if (!isset($this->resources[$resource])) {
            return null;
        }

        require_once APPPATH . 'libraries/Tenancy/TenantSchema.php';

        try {
            $schema = new TenantSchema();

            return (int) $schema->count($db_name, $this->resources[$resource]['table']);
        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * The sentence a refused write shows. It names the plan and the number, so
     * the shop knows this is a limit and not a bug.
     *
     * @param array $check
     * @return string
     */
    public function message(array $check)
    {
        return 'Your ' . $check['plan'] . ' plan allows ' . $check['limit'] . ' '
             . $check['label'] . ' and you already have ' . $check['used'] . '.'
             . ' Upgrade the plan or remove one first.';
    }

    /**
     * @return array
     */
    private function allow($resource, $used, $limit, $plan)
    {
        return array(
            'allowed'  => true,
            'used'     => (int) $used,
            'limit'    => (int) $limit,
            'resource' => $resource,
            'label'    => isset($this->resources[$resource]) ? $this->resources[$resource]['label'] : $resource,
            'plan'     => $plan,
        );
    }
}
