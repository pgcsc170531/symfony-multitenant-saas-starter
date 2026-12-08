<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Platform console (landlord tier) — entry point.
 *
 * Reached only on a host listed in SP_LANDLORD_HOSTS. It never touches a
 * business database: the tenant registry is the `landlord` connection group.
 *
 * Why this class is called Console and not Landlord: CodeIgniter 3 resolves
 * `controllers/Landlord.php` before it considers a `controllers/landlord/`
 * directory, so a root Landlord controller would shadow every console screen
 * (/landlord/tenants would be read as Landlord::tenants). The door is therefore
 * `Console`; the screens live in controllers/landlord/ and are reached at
 * /landlord/<screen>.
 */
class Console extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();

        if (!defined('SP_IS_LANDLORD') || !SP_IS_LANDLORD) {
            show_404();
        }

        $this->load->helper('url');
    }

    public function index()
    {
        redirect(base_url('landlord/dashboard'));
    }
}
