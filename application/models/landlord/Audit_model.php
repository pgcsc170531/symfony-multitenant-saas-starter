<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Audit trail (landlord tier) — append only.
 *
 * The application user is granted SELECT and INSERT on sp_landlord but no
 * DELETE and no UPDATE of this table (docker/initdb/05-grants.sh), so a bug or
 * a careless operator cannot rewrite history. There is no method here that
 * edits or removes a row, by design.
 *
 * Stage S4.
 */
class Audit_model extends CI_Model
{
    /** @var CI_DB_driver */
    protected $ll;

    public function __construct()
    {
        parent::__construct();
        $this->ll = $this->load->database('landlord', TRUE);
    }

    /**
     * @param string $action      e.g. tenant.suspended
     * @param string $target_type tenant|plan|invoice|auth
     * @param int    $target_id
     * @param string $detail
     * @param int    $actor_id
     * @param string $actor_email
     * @param string $ip
     * @param string $user_agent  truncated to the column width
     */
    public function log($action, $target_type, $target_id, $detail, $actor_id, $actor_email, $ip, $user_agent = '')
    {
        $this->ll->insert('landlord_audit', array(
            'actor_id'         => (int) $actor_id,
            'actor_email'      => (string) $actor_email,
            'action'           => substr((string) $action, 0, 60),
            'target_type'      => substr((string) $target_type, 0, 40),
            'target_id'        => (int) $target_id,
            'detail'           => (string) $detail,
            'ip'               => substr((string) $ip, 0, 45),
            'user_agent'       => substr((string) $user_agent, 0, 255),
            'created_datetime' => date('Y-m-d H:i:s'),
        ));
    }

    /**
     * @param string $q       action/target/operator/detail search
     * @param string $action  exact action filter
     * @param int    $limit
     * @param int    $offset
     * @return object[]
     */
    public function search($q = '', $action = '', $limit = 50, $offset = 0)
    {
        $this->_where($q, $action);

        return $this->ll
            ->order_by('id', 'DESC')
            ->limit((int) $limit, (int) $offset)
            ->get('landlord_audit')
            ->result();
    }

    /**
     * @param string $q
     * @param string $action
     * @return int
     */
    public function count($q = '', $action = '')
    {
        $this->_where($q, $action);

        return (int) $this->ll->count_all_results('landlord_audit');
    }

    /**
     * @param int $tenant_id
     * @param int $limit
     * @return object[]
     */
    public function for_tenant($tenant_id, $limit = 15)
    {
        return $this->ll
            ->where('target_type', 'tenant')
            ->where('target_id', (int) $tenant_id)
            ->order_by('id', 'DESC')
            ->limit((int) $limit)
            ->get('landlord_audit')
            ->result();
    }

    /**
     * @param int $limit
     * @return object[]
     */
    public function recent($limit = 8)
    {
        return $this->ll
            ->order_by('id', 'DESC')
            ->limit((int) $limit)
            ->get('landlord_audit')
            ->result();
    }

    /**
     * Distinct actions, for the filter dropdown.
     *
     * @return object[]
     */
    public function actions()
    {
        return $this->ll
            ->select('action', false)
            ->distinct()
            ->order_by('action', 'ASC')
            ->get('landlord_audit')
            ->result();
    }

    /**
     * @param string $q
     * @param string $action
     */
    private function _where($q, $action)
    {
        if ($action !== '') {
            $this->ll->where('action', $action);
        }

        if ($q !== '') {
            $this->ll->group_start()
                ->like('action', $q)
                ->or_like('actor_email', $q)
                ->or_like('detail', $q)
                ->group_end();
        }
    }
}
