<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Plans (landlord tier). Price and limits are the catalogue; what a tenant
 * actually agreed to is snapshotted on its subscription row, so editing a plan
 * never changes what an existing customer pays (MULTITENANT.md §7).
 *
 * Stage S4.
 */
class Plan_model extends CI_Model
{
    /** @var CI_DB_driver */
    protected $ll;

    public function __construct()
    {
        parent::__construct();
        $this->ll = $this->load->database('landlord', TRUE);
    }

    /**
     * @param bool $active_only
     * @return object[]
     */
    public function all($active_only = false)
    {
        if ($active_only) {
            $this->ll->where('status', 1);
        }

        return $this->ll->order_by('price_monthly', 'ASC')->get('plans')->result();
    }

    /**
     * @param int $id
     * @return object|null
     */
    public function get($id)
    {
        return $this->ll->where('id', (int) $id)->get('plans')->row();
    }

    /**
     * @param string $code
     * @return object|null
     */
    public function by_code($code)
    {
        return $this->ll->where('code', $code)->get('plans')->row();
    }

    /**
     * Create or update a plan.
     *
     * @param array    $data
     * @param int|null $id
     * @return int plan id
     */
    public function save(array $data, $id = null)
    {
        $row = array(
            'code'          => $data['code'],
            'name'          => $data['name'],
            'price_monthly' => $data['price_monthly'],
            'price_yearly'  => $data['price_yearly'],
            'max_users'     => $data['max_users'],
            'max_outlets'   => $data['max_outlets'],
            'max_products'  => $data['max_products'],
            'features'      => $data['features'],
            'status'        => $data['status'],
            'updated_datetime' => date('Y-m-d H:i:s'),
        );

        if ($id === null) {
            $row['created_datetime'] = date('Y-m-d H:i:s');
            $this->ll->insert('plans', $row);
            return (int) $this->ll->insert_id();
        }

        $this->ll->where('id', (int) $id)->update('plans', $row);
        return (int) $id;
    }

    /**
     * How many tenants sit on this plan (used to explain why a plan is kept).
     *
     * @param int $id
     * @return int
     */
    public function tenant_count($id)
    {
        return (int) $this->ll->where('plan_id', (int) $id)->count_all_results('tenants');
    }
}
