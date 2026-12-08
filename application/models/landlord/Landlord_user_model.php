<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Console operators (landlord tier). Separate from the tenant's own `users`
 * table: a business owner never sees the platform console, and a console
 * operator never becomes a user inside a business.
 *
 * Stage S4.
 */
class Landlord_user_model extends CI_Model
{
    /** @var CI_DB_driver */
    protected $ll;

    public function __construct()
    {
        parent::__construct();
        $this->ll = $this->load->database('landlord', TRUE);
    }

    /**
     * @param int $id
     * @return object|null row without password_hash
     */
    public function get($id)
    {
        return $this->ll
            ->select('id, fullname, email, role, status, last_login, created_datetime')
            ->where('id', (int) $id)
            ->get('landlord_users')
            ->row();
    }

    /**
     * @param string $email
     * @return object|null row WITH password_hash (login only)
     */
    public function by_email($email)
    {
        return $this->ll
            ->where('email', strtolower(trim((string) $email)))
            ->where('status', 1)
            ->get('landlord_users')
            ->row();
    }

    /**
     * @param int $id
     */
    public function touch_login($id)
    {
        $this->ll->where('id', (int) $id)->update('landlord_users', array(
            'last_login'       => date('Y-m-d H:i:s'),
            'updated_datetime' => date('Y-m-d H:i:s'),
        ));
    }
}
