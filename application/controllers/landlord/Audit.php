<?php
defined('BASEPATH') OR exit('No direct script access allowed');

require_once APPPATH . 'core/Landlord_Controller.php';

/**
 * Audit trail screen (landlord tier, stage S4). Read-only by design: there is
 * no edit and no delete, here or at the database grant.
 */
class Audit extends Landlord_Controller
{
    /** Rows per page. */
    const PAGE_SIZE = 50;

    public function __construct()
    {
        parent::__construct();

        $this->load->model('landlord/Audit_model', 'audit_log');
    }

    public function index()
    {
        $q      = trim((string) $this->input->get('q'));
        $action = trim((string) $this->input->get('action'));
        $page   = max(1, (int) $this->input->get('page'));

        $total = $this->audit_log->count($q, $action);

        $data = array(
            'page'       => 'audit',
            'operator'   => $this->ll_user,
            'rows'       => $this->audit_log->search($q, $action, self::PAGE_SIZE, ($page - 1) * self::PAGE_SIZE),
            'total'      => $total,
            'page_no'    => $page,
            'pages'      => max(1, (int) ceil($total / self::PAGE_SIZE)),
            'q'          => $q,
            'action'     => $action,
            'actions'    => $this->audit_log->actions(),
        );

        $this->load->view('landlord/layout/header', $data);
        $this->load->view('landlord/audit/index', $data);
        $this->load->view('landlord/layout/footer', $data);
    }
}
