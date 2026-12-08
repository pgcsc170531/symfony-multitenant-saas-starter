<?php
//defined('BASEPATH') OR exit('No direct script access allowed');

class Constant_model extends CI_Model
{
    public function __construct()
    {
        // Call the Model constructor
        parent::__construct();
        $this->load->database();

       
    }

    // Resolve an ISO currency code to its display symbol (₦, $, €, £ …).
    // Falls back to the ISO code when no symbol is mapped. Static cache.
    public function currency_symbol($iso = null)
    {
        static $cache = array();

        if ($iso === null || $iso === '') {
            $row = $this->db->get_where('site_setting', array('id' => '1'))->row();
            $iso = ($row && !empty($row->currency)) ? $row->currency : '';
            if ($iso === '') {
                return '';
            }
        }

        if (array_key_exists($iso, $cache)) {
            return $cache[$iso];
        }

        $symbol = $iso;

        if ($this->db->table_exists('currency') && $this->db->field_exists('symbol', 'currency')) {
            $cur = $this->db->get_where('currency', array('iso' => $iso))->row();
            if ($cur && !empty($cur->symbol)) {
                $symbol = $cur->symbol;
            }
        }

        $this->db->save_queries = false;

        $cache[$iso] = $symbol;

        return $symbol;
    }

    // Absolute URL for the business logo (site_setting.site_logo).
    // The uploader always writes the same file (assets/img/logo/logo.jpg), so
    // the URL never changes and every browser — including the print/receipt
    // windows — keeps serving the OLD artwork from cache. Appending the file's
    // mtime makes a replaced logo visible immediately.
    public function logo_url($filename = null)
    {
        if ($filename === null || $filename === '') {
            $row = $this->db->get_where('site_setting', array('id' => '1'))->row();
            $filename = ($row && !empty($row->site_logo)) ? $row->site_logo : 'logo.jpg';
            $this->db->save_queries = false;
        }

        $filename = basename($filename);
        $path = 'assets/img/logo/' . $filename;

        // A stored name that is not on disk (older installs saved whatever the
        // merchant typed) falls back to the file the uploader actually writes.
        if (!file_exists(FCPATH . $path) && file_exists(FCPATH . 'assets/img/logo/logo.jpg')) {
            $path = 'assets/img/logo/logo.jpg';
        }

        $version = file_exists(FCPATH . $path) ? filemtime(FCPATH . $path) : 0;

        return base_url() . $path . '?v=' . $version;
    }

    // Get the business type for this installation (feature toggle).
    public function get_business_type()
    {
        if (!$this->db->field_exists('business_type', 'site_setting')) {
            return 'general_merchant';
        }

        $row = $this->db->get_where('site_setting', array('id' => '1'))->row();
        $type = ($row && !empty($row->business_type)) ? $row->business_type : 'general_merchant';

        $this->db->save_queries = false;

        return $type;
    }

    // Is expiry-date tracking enabled? (business profile toggle)
    public function get_expiry_tracking()
    {
        if (!$this->db->field_exists('expiry_tracking', 'site_setting')) {
            return false;
        }

        $row = $this->db->get_where('site_setting', array('id' => '1'))->row();
        $enabled = ($row && (int) $row->expiry_tracking === 1);

        $this->db->save_queries = false;

        return $enabled;
    }

    // Is product-code auto-generation enabled? (business profile toggle)
    public function get_auto_product_code()
    {
        if (!$this->db->field_exists('auto_product_code', 'site_setting')) {
            return false;
        }

        $row = $this->db->get_where('site_setting', array('id' => '1'))->row();
        $enabled = ($row && (int) $row->auto_product_code === 1);

        $this->db->save_queries = false;

        return $enabled;
    }

    // Should the percentage (auto retail calc) field be shown on product
    // add/edit forms? (business profile toggle)
    public function get_show_percentage()
    {
        if (!$this->db->field_exists('show_percentage', 'site_setting')) {
            return true;
        }

        $row = $this->db->get_where('site_setting', array('id' => '1'))->row();
        $enabled = ($row && (int) $row->show_percentage === 1);

        $this->db->save_queries = false;

        return $enabled;
    }

    // Is Collection (Set) Sale enabled? (business profile toggle)
    // A set is a group of real products sold together: no set stock, no set price,
    // members' own inventory is what gets deducted. Off = nothing renders anywhere.
    public function get_collection_sale()
    {
        if (!$this->db->field_exists('collection_sale', 'site_setting')) {
            return false;
        }

        $row = $this->db->get_where('site_setting', array('id' => '1'))->row();
        $enabled = ($row && (int) $row->collection_sale === 1);

        $this->db->save_queries = false;

        return $enabled;
    }

    // Low-stock warning level, configurable from the business profile.
    // Falls back to 5 when the column has not been added yet.
    public function get_low_stock_threshold()
    {
        if (!$this->db->field_exists('low_stock_threshold', 'site_setting')) {
            return 5;
        }

        $row = $this->db->get_where('site_setting', array('id' => '1'))->row();
        $threshold = ($row && isset($row->low_stock_threshold)) ? (int) $row->low_stock_threshold : 5;
        if ($threshold < 0) {
            $threshold = 0;
        }

        $this->db->save_queries = false;

        return $threshold;
    }

    // Generate the next purely-numeric product code.
    // Uses seconds since 2026-01-01 (shorter than a full Unix timestamp),
    // with a fallback to the full Unix timestamp and a collision guard.
    public function next_product_code()
    {
        $epoch = strtotime('2026-01-01 00:00:00 UTC');
        $base  = time() - $epoch;
        if ($base < 1) {
            $base = time(); // fallback: full Unix timestamp
        }

        $next = (string) $base;

        // Avoid collisions (e.g. two products in the same second).
        while ($this->db->query("SELECT id FROM products WHERE code = '" . $this->db->escape_str($next) . "'")->num_rows() > 0) {
            $next = (string) ((int) $next + 1);
        }

        $this->db->save_queries = false;

        return $next;
    }

    // ****************************** Permissions -- START ****************************** //
    //
    // Permission model:
    //   users.role_id -> roles.id -> role_permissions(role_id, permission)
    //
    // Permissions are per-OPERATION, not per-controller: a role may be allowed to
    // *view* a module without being allowed to *add/edit/delete* in it.
    //
    // Canonical keys are 'module.action' (e.g. 'customers.add'). The legacy flat
    // keys ('add_customer', 'receive_payment', ...) are kept as ALIASES in
    // permission_aliases() so rows written before the upgrade keep working and so
    // no view/controller has to change the string it asks for.

    // Grouped catalogue — single source of truth for the Roles screen and for
    // every can()/require_perm() check. Each action is:
    //   'label'  => human label shown in the matrix (same convention as the old
    //               permission_list(), which was already English-only),
    //   'action' => which matrix column it belongs to:
    //               view | add | edit | delete | special
    public function permission_catalogue()
    {
        return array(
            'dashboard' => array(
                'lang'    => 'dashboard',
                'label'   => 'Dashboard',
                'actions' => array(
                    'dashboard.view'         => array('label' => 'Dashboard', 'action' => 'view'),
                    'dashboard.gross_margin' => array('label' => 'Gross Margin', 'action' => 'special'),
                ),
            ),
            'customers' => array(
                'lang'    => 'customers',
                'label'   => 'Customers',
                'actions' => array(
                    'customers.view'      => array('label' => 'View', 'action' => 'view'),
                    'customers.add'       => array('label' => 'Add', 'action' => 'add'),
                    'customers.edit'      => array('label' => 'Edit', 'action' => 'edit'),
                    'customers.delete'    => array('label' => 'Delete', 'action' => 'delete'),
                    'customers.history'   => array('label' => 'Customer History', 'action' => 'special'),
                    'customers.statement' => array('label' => 'Account Statement', 'action' => 'special'),
                ),
            ),
            'debit' => array(
                'lang'    => 'debit',
                'label'   => 'Debit / Ledger',
                'actions' => array(
                    'debit.view'            => array('label' => 'View', 'action' => 'view'),
                    'debit.receive_payment' => array('label' => 'Receive Payment', 'action' => 'special'),
                    'debit.deposit_list'    => array('label' => 'Deposit List', 'action' => 'special'),
                ),
            ),
            'sales' => array(
                'lang'    => 'sales',
                'label'   => 'Sales',
                'actions' => array(
                    'sales.view'         => array('label' => 'View', 'action' => 'view'),
                    'sales.opened_bill'  => array('label' => 'Opened Bills', 'action' => 'special'),
                    'sales.edit'         => array('label' => 'Edit Sale', 'action' => 'special'),
                    'sales.gross_margin' => array('label' => 'Gross Margin', 'action' => 'special'),
                ),
            ),
            'pos' => array(
                'lang'    => 'pos',
                'label'   => 'POS',
                'actions' => array(
                    'pos.use'          => array('label' => 'Use POS', 'action' => 'view'),
                    'pos.discount'     => array('label' => 'Apply Discount', 'action' => 'special'),
                    'pos.price_adjust' => array('label' => 'Adjust Price', 'action' => 'special'),
                    'pos.hold'         => array('label' => 'Hold Bill', 'action' => 'special'),
                ),
            ),
            'products' => array(
                'lang'    => 'products',
                'label'   => 'Products',
                'actions' => array(
                    'products.view'     => array('label' => 'View', 'action' => 'view'),
                    'products.add'      => array('label' => 'Add', 'action' => 'add'),
                    'products.edit'     => array('label' => 'Edit', 'action' => 'edit'),
                    'products.delete'   => array('label' => 'Delete', 'action' => 'delete'),
                    'products.category' => array('label' => 'Product Category', 'action' => 'special'),
                ),
            ),
            'inventory' => array(
                'lang'    => 'inventory',
                'label'   => 'Inventory',
                'actions' => array(
                    'inventory.view'       => array('label' => 'View', 'action' => 'view'),
                    'inventory.adjust'     => array('label' => 'Adjust Stock', 'action' => 'special'),
                    'inventory.stock_take' => array('label' => 'Stock Take', 'action' => 'special'),
                ),
            ),
            'purchase_order' => array(
                'lang'    => 'purchase_order',
                'label'   => 'Purchase Order',
                'actions' => array(
                    'purchase_order.view'    => array('label' => 'View', 'action' => 'view'),
                    'purchase_order.add'     => array('label' => 'Add', 'action' => 'add'),
                    'purchase_order.edit'    => array('label' => 'Edit', 'action' => 'edit'),
                    'purchase_order.receive' => array('label' => 'Receive', 'action' => 'special'),
                    'purchase_order.return'  => array('label' => 'Return Purchase Order', 'action' => 'special'),
                ),
            ),
            'return_order' => array(
                'lang'    => 'return_order',
                'label'   => 'Return Order',
                'actions' => array(
                    'return_order.view'   => array('label' => 'View', 'action' => 'view'),
                    'return_order.create' => array('label' => 'Create Return', 'action' => 'add'),
                ),
            ),
            'expenses' => array(
                'lang'    => 'expenses',
                'label'   => 'Expenses',
                'actions' => array(
                    'expenses.view'   => array('label' => 'View', 'action' => 'view'),
                    'expenses.add'    => array('label' => 'Add', 'action' => 'add'),
                    'expenses.edit'   => array('label' => 'Edit', 'action' => 'edit'),
                    'expenses.delete' => array('label' => 'Delete', 'action' => 'delete'),
                ),
            ),
            'expense_order' => array(
                'lang'    => 'expense_order',
                'label'   => 'Expense Order',
                'actions' => array(
                    'expense_order.view' => array('label' => 'View', 'action' => 'view'),
                    'expense_order.add'  => array('label' => 'Add', 'action' => 'add'),
                ),
            ),
            'gift_card' => array(
                'lang'    => 'gift_card',
                'label'   => 'Gift Card',
                'actions' => array(
                    'gift_card.view' => array('label' => 'View', 'action' => 'view'),
                    'gift_card.add'  => array('label' => 'Add', 'action' => 'add'),
                ),
            ),
            'reports' => array(
                'lang'    => 'reports',
                'label'   => 'Reports',
                'actions' => array(
                    'reports.view' => array('label' => 'View Reports', 'action' => 'view'),
                ),
            ),
            'pnl' => array(
                'lang'    => 'pnl',
                'label'   => 'Profit & Loss',
                'actions' => array(
                    'pnl.view' => array('label' => 'View P&L', 'action' => 'view'),
                ),
            ),
            'collection_sale' => array(
                'lang'    => 'collection_sale',
                'label'   => 'Collection Sale (sets)',
                'actions' => array(
                    'collection_sale.use'    => array('label' => 'Sell Sets', 'action' => 'view'),
                    'collection_sale.manage' => array('label' => 'Define Sets', 'action' => 'special'),
                ),
            ),
            'restaurant' => array(
                'lang'    => 'restaurant',
                'label'   => 'Restaurant (Running Cost)',
                'actions' => array(
                    'restaurant.view'   => array('label' => 'Enter / View', 'action' => 'view'),
                    'restaurant.manage' => array('label' => 'Manage Categories', 'action' => 'special'),
                ),
            ),
            'online_store' => array(
                'lang'    => 'online_store',
                'label'   => 'Online Store',
                'actions' => array(
                    'shop_orders' => array('label' => 'Shop Orders', 'action' => 'view'),
                ),
            ),
            'settings' => array(
                'lang'    => 'setting',
                'label'   => 'Settings',
                'actions' => array(
                    'settings.view'             => array('label' => 'View Settings', 'action' => 'view'),
                    'settings.users'            => array('label' => 'Users', 'action' => 'special'),
                    'settings.outlets'          => array('label' => 'Outlets', 'action' => 'special'),
                    'settings.suppliers'        => array('label' => 'Suppliers', 'action' => 'special'),
                    'settings.payment_methods'  => array('label' => 'Payment Methods', 'action' => 'special'),
                    'settings.business_profile' => array('label' => 'Business Profile', 'action' => 'special'),
                    'settings.system'           => array('label' => 'System Setting', 'action' => 'special'),
                    'settings.roles'            => array('label' => 'Roles & Permissions', 'action' => 'special'),
                ),
            ),
        );
    }

    // Legacy flat key => canonical 'module.action' key. Keeps pre-upgrade rows and
    // every existing can('...') call site working without a data migration.
    public function permission_aliases()
    {
        return array(
            'dashboard'              => 'dashboard.view',
            'customers'              => 'customers.view',
            'add_customer'           => 'customers.add',
            'edit_customer'          => 'customers.edit',
            'delete_customer'        => 'customers.delete',
            'customer_history'       => 'customers.history',
            'receive_payment'        => 'debit.receive_payment',
            'repayment_list'         => 'debit.deposit_list',
            'debit_transaction'      => 'debit.view',
            'sales'                  => 'sales.view',
            'opened_bill'            => 'sales.opened_bill',
            'pos'                    => 'pos.use',
            'products'               => 'products.view',
            'product_category'       => 'products.category',
            'inventory'              => 'inventory.view',
            'stock_take'             => 'inventory.stock_take',
            'purchase_order'         => 'purchase_order.view',
            'return_purchase_order'  => 'purchase_order.return',
            'expenses'               => 'expenses.view',
            'expense_order'          => 'expense_order.view',
            'gift_card'              => 'gift_card.view',
            'return_order'           => 'return_order.view',
            'reports'                => 'reports.view',
            'pnl'                    => 'pnl.view',
            'collection_sale'        => 'collection_sale.use',
            'collection_sale_manage' => 'collection_sale.manage',
            'running_cost'           => 'restaurant.view',
            'running_cost_manage'    => 'restaurant.manage',
            'setting'                => 'settings.view',
            'users'                  => 'settings.users',
            'outlets'                => 'settings.outlets',
            'suppliers'              => 'settings.suppliers',
            'payment_methods'        => 'settings.payment_methods',
            'business_profile'       => 'settings.business_profile',
            'system_setting'         => 'settings.system',
            'roles'                  => 'settings.roles',
        );
    }

    // Flat key => label view of the catalogue (kept for the previous callers).
    public function permission_list()
    {
        $flat = array();
        foreach ($this->permission_catalogue() as $module) {
            foreach ($module['actions'] as $key => $meta) {
                $flat[$key] = $meta['label'];
            }
        }

        return $flat;
    }

    /**
     * Every role on the Roles screen, keyed by id: [id => name].
     *
     * THE source of truth for showing what a user is: users.role_id points at
     * `roles` (db_upgrade_003) — the same table the Roles screen edits and the same
     * one role_permissions hangs off. Screens that still read the ORIGINAL
     * `user_roles` table show stale 2016 names ("Administrator", "Sales Person") or
     * nothing at all for a role added since, which is why nothing should.
     *
     * A shop that has not run 003 yet still has only `user_roles`, so that is used as
     * the fallback rather than leaving the column blank.
     *
     * @return array role_id => role name
     */
    public function role_names()
    {
        if ($this->db->table_exists('roles')) {
            $rows = $this->db->order_by('id', 'ASC')->get('roles')->result();
        } elseif ($this->db->table_exists('user_roles')) {
            $rows = $this->db->order_by('id', 'ASC')->get('user_roles')->result();
        } else {
            $rows = array();
        }

        $out = array();
        foreach ($rows as $r) {
            $out[(int) $r->id] = $r->name;
        }

        $this->db->save_queries = false;

        return $out;
    }

    // Raw permission strings granted to a role (cached for the request).
    protected function role_permissions($role)
    {
        static $cache = array();

        if (!isset($cache[$role])) {
            $rows  = $this->db->get_where('role_permissions', array('role_id' => $role))->result();
            $perms = array();
            foreach ($rows as $r) {
                $perms[] = $r->permission;
            }
            $cache[$role] = $perms;
            $this->db->save_queries = false;
        }

        return $cache[$role];
    }

    // Every key that should satisfy a check: the key asked for, its canonical form,
    // and any legacy alias that resolves to the same canonical key.
    protected function permission_key_variants($permission)
    {
        $aliases   = $this->permission_aliases();
        $canonical = isset($aliases[$permission]) ? $aliases[$permission] : $permission;

        $keys = array($permission, $canonical);
        foreach ($aliases as $legacy => $canon) {
            if ($canon === $canonical) {
                $keys[] = $legacy;
            }
        }

        return array_values(array_unique($keys));
    }

    // Check whether the current user's role has a permission (canonical or legacy).
    public function can($permission)
    {
        $role = (string) $this->session->userdata('user_role');

        if ($role === '1') {
            return true; // super admin bypasses every check
        }
        if ($role === '') {
            return false;
        }
        if (!$this->db->table_exists('role_permissions')) {
            return true;
        }

        $perms = $this->role_permissions($role);

        if (empty($perms)) {
            return true; // role not mapped yet -> keep legacy permissive behaviour
        }

        foreach ($this->permission_key_variants($permission) as $key) {
            if (in_array($key, $perms, true)) {
                return true;
            }
        }

        return false;
    }

    // True when the role holds at least one of the given permissions.
    public function can_any($permissions)
    {
        foreach ((array) $permissions as $permission) {
            if ($this->can($permission)) {
                return true;
            }
        }

        return false;
    }

    // Authoritative guard for controllers. AJAX callers get the standard JSON
    // failure shape, page requests are sent to the dashboard. Returns TRUE when
    // allowed so a caller can write `if (!$this->Constant_model->require_perm('x')) return;`
    public function require_perm($permission)
    {
        if ($this->can($permission)) {
            return true;
        }

        $this->load->helper('api');
        $this->load->helper('url');

        if (api_requested()) {
            api_response(false, 'Unauthorized', null, null);
        } else {
            redirect(base_url().'dashboard', 'refresh');
        }

        return false;
    }

    // Canonical + legacy key => bool for the CURRENT user, injected once into the
    // page so Alpine views can hide controls with window.Kyahi.can('...').
    public function my_permission_flags()
    {
        $flags = array();

        foreach ($this->permission_catalogue() as $module) {
            foreach ($module['actions'] as $key => $meta) {
                $flags[$key] = $this->can($key);
            }
        }
        foreach ($this->permission_aliases() as $legacy => $canonical) {
            $flags[$legacy] = $this->can($legacy);
        }

        return $flags;
    }

    // Business Profile master switch for the POS discount field. Missing column
    // (upgrade not run yet) means "yes" so nothing disappears by accident.
    public function get_discount_enabled()
    {
        if (!$this->db->field_exists('discount_enabled', 'site_setting')) {
            return true;
        }

        $row = $this->db->get_where('site_setting')->row();
        $this->db->save_queries = false;

        return !isset($row->discount_enabled) || (int) $row->discount_enabled === 1;
    }
    // ****************************** Permissions -- END ****************************** //

    // Query Data from Table with Order;
    public function getDataAll($table, $order_column, $order_type)
    {
        $this->db->order_by("$order_column", "$order_type");
        $query = $this->db->get("$table");
        $result = $query->result();
        $this->db->save_queries = false;

        return $result;
    }

    // Query Data from Table by One Columns;
    public function getDataOneColumn($table, $col1_name, $col1_value)
    {
        $this->db->where("$col1_name", $col1_value);

        $query = $this->db->get("$table");
        $result = $query->result();
        $this->db->save_queries = false;

        return $result;
    }

    // Query Data from Table By two columns;
    public function getDataTwoColumn($table, $col1_name, $col1_value, $col2_name, $col2_value)
    {
        $this->db->where("$col1_name", $col1_value);
        $this->db->where("$col2_name", $col2_value);

        $query = $this->db->get("$table");
        $result = $query->result();
        $this->db->save_queries = false;

        return $result;
    }

    // Query Data from Table by One Columns and Sort;
    public function getDataOneColumnSortColumn($table, $col1_name, $col1_value, $sort_column, $sort_type)
    {
        $this->db->where("$col1_name", $col1_value);

        $this->db->order_by("$sort_column", "$sort_type");
        $query = $this->db->get("$table");
        $result = $query->result();
        $this->db->save_queries = false;

        return $result;
    }

    // Query Data from Table by One Columns and Sort;
    public function getDataTwoColumnSortColumn($table, $col1_name, $col1_value, $col2_name, $col2_value, $sort_column, $sort_type)
    {
        $this->db->where("$col1_name", $col1_value);
        $this->db->where("$col2_name", $col2_value);

        $this->db->order_by("$sort_column", "$sort_type");
        $query = $this->db->get("$table");
        $result = $query->result();
        $this->db->save_queries = false;

        return $result;
    }

    // Not Equal To;
    public function twoColumnNotEqual($table, $col1_name, $col1_value, $col2_name, $col2_value)
    {
        $this->db->where("$col1_name", $col1_value);
        $this->db->where("$col2_name != ", $col2_value);

        $query = $this->db->get("$table");
        $result = $query->result();
        $this->db->save_queries = false;

        return $result;
    }

    // Insert Data to Any Table;
    public function insertData($table, $data)
    {
        return $this->db->insert("$table", $data);
    }

     // 01 KOFAR GUGA OUTLET Insert Data to Any Table;
    public function insertKofargugaData($table, $data)
    {    $db_kofarguga = $this->load->database('db_kofarguga', TRUE);
        return $db_kofarguga->insert("$table", $data);
    }
	
	 // 02 DAURA OUTLET Insert Data to Any Table;
    public function insertDauraData($table, $data)
    {    $db_duara = $this->load->database('db_duara', TRUE);
        return $db_duara->insert("$table", $data);
    }
	
	// 03 Jibia OUTLET Insert Data to Any Table;
    public function insertJibiaData($table, $data)
    {    $db_jibia = $this->load->database('db_jibia', TRUE);
        return $db_jibia->insert("$table", $data);
    }

	// 04 DutsinMA OUTLET Insert Data to Any Table;
    public function insertDutsinaData($table, $data)
    {    $db_dutsinma = $this->load->database('db_dutsinma', TRUE);
        return $db_dutsinma->insert("$table", $data);
    }
	

	// 05 UBA OUTLET Insert Data to Any Table;
    public function insertUbaData($table, $data)
    {    $db_uba = $this->load->database('db_uba', TRUE);
        return $db_uba->insert("$table", $data);
    }
	
	// 06 Dandume OUTLET Insert Data to Any Table;
    public function insertDandumeData($table, $data)
    {    $db_dandume = $this->load->database('db_dandume', TRUE);
        return $db_dandume->insert("$table", $data);
    }


	// 07 Yantumaki OUTLET Insert Data to Any Table;
    public function insertTumakiData($table, $data)
    {    $db_tumaki = $this->load->database('db_tumaki', TRUE);
        return $db_tumaki->insert("$table", $data);
    }
	
	
// 	delete model from all databases
      // 01 KOFAR GUGA OUTLET Insert Data to Any Table;
    public function deleteKofargugaData($table, $data)
    {    $db_kofarguga = $this->load->database('db_kofarguga', TRUE);
        $db_kofarguga->where('id', $data);
         $db_kofarguga->delete("$table");
         return true;
    }
	
	 // 02 DAURA OUTLET Insert Data to Any Table;
    public function deleteDauraData($table, $data)
    {    $db_duara = $this->load->database('db_duara', TRUE);
         $db_duara->where('id', $data);
         $db_duara->delete("$table");
         return true;
    }
	
	// 03 Jibia OUTLET Insert Data to Any Table;
    public function deleteJibiaData($table, $data)
    {    $db_jibia = $this->load->database('db_jibia', TRUE);
         $db_jibia->where('id', $data);
         $db_jibia->delete("$table");
         return true;
    }

	// 04 DutsinMA OUTLET Insert Data to Any Table;
    public function deleteDutsinaData($table, $data)
    {    $db_dutsinma = $this->load->database('db_dutsinma', TRUE);
         $db_dutsinma->where('id', $data);
         $db_dutsinma->delete("$table");
         return true;
    }
	

	// 05 UBA OUTLET Insert Data to Any Table;
    public function deletetUbaData($table, $data)
    {    $db_uba = $this->load->database('db_uba', TRUE);
       $db_uba->where('id', $data);
        $db_uba->delete("$table");
        return true;
    }
	
	// 06 Dandume OUTLET Insert Data to Any Table;
    public function deleteDandumeData($table, $data)
    {    $db_dandume = $this->load->database('db_dandume', TRUE);
        $db_dandume->where('id', $data);
        $db_dandume->delete("$table");
        return true;
    }


	// 07 Yantumaki OUTLET Insert Data to Any Table;
    public function deleteTumakiData($table, $data)
    {    $db_tumaki = $this->load->database('db_tumaki', TRUE);
       $db_tumaki->where('id', $data);
         $db_tumaki->delete("$table");
         return true;
    }
// end of delete from all databases
    // Insert Data to Any Table and get the last id;
    public function insertDataReturnLastId($table, $data)
    {
        $this->db->insert("$table", $data);

        return $this->db->insert_id();
    }

    // Kofar Guga SF branch 01 insert data Kofar db and return last id
    public function insertKofargugaDataReturnLastId($table, $data)
    {    $db_kofarguga = $this->load->database('db_kofarguga', TRUE);
        $db_kofarguga->insert("$table", $data);

        return $db_kofarguga->insert_id();
    }
	
	
	
	// DAURA OUTLET insert data daura db and return last id
    public function insertDauraDataReturnLastId($table, $data)
    {    $db_duara = $this->load->database('db_duara', TRUE);
        $db_duara->insert("$table", $data);

        return $db_duara->insert_id();
    }
	
	
	// Jibia OUTLET insert data Jibia db and return last id
    public function insertJibiaDataReturnLastId($table, $data)
    {    $db_jibia = $this->load->database('db_jibia', TRUE);
        $db_jibia->insert("$table", $data);

        return $db_jibia->insert_id();
    }	

	// DutsinMa OUTLET insert data DutsinMa db and return last id
    public function insertDutsinmaDataReturnLastId($table, $data)
    {    $db_dutsinma = $this->load->database('db_dutsinma', TRUE);
        $db_dutsinma->insert("$table", $data);

        return $db_dutsinma->insert_id();
    }	

	// UBA OUTLET insert data UBA db and return last id
    public function insertUbaDataReturnLastId($table, $data)
    {    $db_uba = $this->load->database('db_uba', TRUE);
        $db_uba->insert("$table", $data);

        return $db_uba->insert_id();
    }
	
	// Dandume OUTLET insert data Dandume db and return last id
    public function insertDandumeDataReturnLastId($table, $data)
    {    $db_dandume = $this->load->database('db_dandume', TRUE);
        $db_dandume->insert("$table", $data);

        return $db_dandume->insert_id();
    }
	
	// Yantumaki OUTLET insert data Yantumaki db and return last id
    public function insertTumakiDataReturnLastId($table, $data)
    {    $db_tumaki = $this->load->database('db_tumaki', TRUE);
        $db_tumaki->insert("$table", $data);

        return $db_tumaki->insert_id();
    }


    public function ReturnLastId($table, $data)
    {
    

        return $this->db->insert_id();
    }

    // Update Data to Any Table;
    public function updateData($table, $data, $id)
    {
        $this->db->where('id', $id);
        $this->db->update("$table", $data);

        return true;
    }
    
    // Delete Data from Any Table;
    public function deleteData($table, $id)
    {
        $this->db->where('id', $id);
        $this->db->delete("$table");

        return true;
    }
    
        public function deleteInvData($table, $id)
    {
        $this->db->where('product_code', $id);
        $this->db->delete("$table");

        return true;
    }

    public function deleteByColumn($table, $col_name, $col_value)
    {
        $this->db->where("$col_name", $col_value);
        $this->db->delete("$table");

        return true;
    }

    public function get_daily_count($product_id, $date) {
        $this->db->where('product_id', $product_id);
        $this->db->where('count_date', $date);
        return $this->db->get('daily_inventory')->row();


    }

     public function update_daily_count($product_id, $date, $quantity) {
        $data = array(
            'product_id' => $product_id,
            'count_date' => $date,
            'quantity' => $quantity
        );

        // Check if a record already exists for the given product and date
        $existing_record = $this->get_daily_count($product_id, $date);

        if ($existing_record) {
            // If a record exists, update the quantity
            $this->db->where('id', $existing_record->id);
            $this->db->update('daily_inventory', $data);
        } else {
            // If no record exists, insert a new record
            $this->db->insert('daily_inventory', $data);
        }
    }

    // =========================================================================
    // SALES PAYMENT TOTALS - the ONE definition of the money buckets that every
    // report shows. Legacy payment-method ids are fixed in the data model:
    //
    //   1  Cash       8  Transfer      10  POS terminal
    //   99 Deposit used -> the customer's already-deposited money paying for a
    //                sale (an internal transfer, not new money received).
    //   6  Debit  -> the customer does NOT pay: the sale goes on their account.
    //                It is therefore NOT money received, it is the Debit total.
    //
    // Two rules make the figures on a report always add up:
    //
    //   1. Payments are bucketed by the SALE date (orders.ordered_datetime), not
    //      by the date the money arrived. A balance settled next month still
    //      belongs to the sale that created it, so the mix can never drift away
    //      from the sales total printed above it.
    //   2. Debit is the residual: debit = sales total - paid. It is computed, not
    //      read from a payment row, so it also covers a sale with no payment row
    //      at all and can never be double counted.
    //
    // paid + debit == sales total, for any filter. Repayments (money paid against
    // an old balance) are NOT sales money and are reported by the Repayment List.
    // =========================================================================

    public function sales_payment_totals($start_date, $end_date, $outlet_id = null, $user_id = null)
    {
        $out = array(
            'cash' => 0.0, 'transfer' => 0.0, 'pos' => 0.0,
            'deposit_used' => 0.0, 'other' => 0.0,
            'paid' => 0.0, 'sales_total' => 0.0, 'debit' => 0.0,
        );

        // ---- money actually received against the sales of the period ----
        $sql = "SELECT op.payment_method_id, COALESCE(SUM(op.payment_amount), 0) AS total
                  FROM order_payments op
                  JOIN orders o ON o.id = op.order_id
                 WHERE o.status = '1'
                   AND o.ordered_datetime >= ? AND o.ordered_datetime <= ?
                   AND op.status = '1'";
        $bind = array($start_date, $end_date);

        if ($outlet_id !== null && $outlet_id !== '' && $outlet_id !== '-') {
            $sql .= ' AND o.outlet_id = ?';
            $bind[] = $outlet_id;
        }
        if ($user_id !== null && $user_id !== '' && $user_id !== '-') {
            $sql .= ' AND o.created_user_id = ?';
            $bind[] = $user_id;
        }

        $sql .= ' GROUP BY op.payment_method_id';
        $rows = $this->db->query($sql, $bind)->result();

        // 6 (Debit) is deliberately absent: credit is not money received.
        $map = array('1' => 'cash', '8' => 'transfer', '10' => 'pos', '99' => 'deposit_used');
        foreach ($rows as $row) {
            $method = (string) $row->payment_method_id;
            if ($method === '6') {
                continue;
            }
            $key = isset($map[$method]) ? $map[$method] : 'other';
            $out[$key] += (float) $row->total;
            $out['paid'] += (float) $row->total;
        }

        // ---- sales total of the period (same filters, same date column) ----
        $sql = "SELECT COALESCE(SUM(grandtotal), 0) AS total
                  FROM orders
                 WHERE status = '1' AND ordered_datetime >= ? AND ordered_datetime <= ?";
        $bind = array($start_date, $end_date);

        if ($outlet_id !== null && $outlet_id !== '' && $outlet_id !== '-') {
            $sql .= ' AND outlet_id = ?';
            $bind[] = $outlet_id;
        }
        if ($user_id !== null && $user_id !== '' && $user_id !== '-') {
            $sql .= ' AND created_user_id = ?';
            $bind[] = $user_id;
        }

        $row = $this->db->query($sql, $bind)->row();
        $out['sales_total'] = $row ? (float) $row->total : 0.0;

        // Debit = what is still owed on the sales of the period.
        $out['debit'] = $out['sales_total'] - $out['paid'];
        if ($out['debit'] < 0) {
            // Over-collected (a rounding artefact) - never show a negative debit.
            $out['debit'] = 0.0;
        }

        $this->db->save_queries = false;

        return $out;
    }

    // Value of goods returned in the period (positive figure; returns are stored
    // as negative orders).
    public function sales_returns_total($start_date, $end_date, $outlet_id = null, $user_id = null)
    {
        $sql = "SELECT COALESCE(SUM(grandtotal), 0) AS total
                  FROM orders
                 WHERE status = '2' AND ordered_datetime >= ? AND ordered_datetime <= ?";
        $bind = array($start_date, $end_date);

        if ($outlet_id !== null && $outlet_id !== '' && $outlet_id !== '-') {
            $sql .= ' AND outlet_id = ?';
            $bind[] = $outlet_id;
        }
        if ($user_id !== null && $user_id !== '' && $user_id !== '-') {
            $sql .= ' AND created_user_id = ?';
            $bind[] = $user_id;
        }

        $row = $this->db->query($sql, $bind)->row();
        $this->db->save_queries = false;

        return $row ? abs((float) $row->total) : 0.0;
    }

    // Money customers paid against their balance in the period (ledger credits).
    // Not attributable to an outlet - repayments are recorded per customer.
    public function repayments_received($start_date, $end_date, $user_id = null)
    {
        if (!$this->db->table_exists('customer_ledger')) {
            return 0.0;
        }

        $sql = "SELECT COALESCE(SUM(amount), 0) AS total
                  FROM customer_ledger
                 WHERE entry_type = 'credit' AND created_datetime >= ? AND created_datetime <= ?";
        $bind = array($start_date, $end_date);

        if ($this->db->field_exists('deleted_at', 'customer_ledger')) {
            $sql .= ' AND deleted_at IS NULL';
        }
        if ($user_id !== null && $user_id !== '' && $user_id !== '-') {
            $sql .= ' AND created_user_id = ?';
            $bind[] = $user_id;
        }

        $row = $this->db->query($sql, $bind)->row();
        $this->db->save_queries = false;

        return $row ? (float) $row->total : 0.0;
    }

    // =========================================================================
    // CUSTOMER BALANCE — THE single definition of "what a customer owes".
    // -------------------------------------------------------------------------
    // Do NOT re-implement this expression anywhere else. Views (print_invoice,
    // print_deposit, customers_balance), Debit_model, Customers_model, Pos,
    // Offline_model and Dashboard all read it from here, so one rule can never
    // disagree with another screen.
    //
    //   balance = carry + SUM(orders due) + SUM(ledger debit) - SUM(ledger credit)
    //
    //   > 0  customer owes the shop    < 0  shop holds their money    == 0 settled
    //
    // Which rule a customer is on is decided PER CUSTOMER, automatically, the first
    // time money is received on their account (see capture_customer_carry):
    //
    //   still on the old system (no carry row)
    //     orders due = status='1' AND vt_status='0'
    //     carry      = 0
    //
    //   carried over (a carry row exists)
    //     orders due = status='1' AND id > carry.order_id_mark
    //     carry      = the vt_status balance recorded silently at that first deposit
    //     vt_status is neither read nor written for this customer from then on.
    //
    // GREATEST(..., 0) is part of the definition: a sale that has been over-paid
    // contributes 0, never a negative amount that would eat into another debt.
    // =========================================================================

    // Every carry row, read once per request.
    protected $_balance_carries = null;

    private function _all_carries()
    {
        if ($this->_balance_carries !== null) {
            return $this->_balance_carries;
        }

        $this->_balance_carries = array();

        if ($this->db->table_exists('customer_balance_carry')) {
            $rows = $this->db->query(
                "SELECT customer_id, carry_amount, order_id_mark, carried_datetime, ledger_entry_id
                   FROM customer_balance_carry
                  WHERE deleted_at IS NULL"
            )->result();

            foreach ($rows as $r) {
                $this->_balance_carries[(int) $r->customer_id] = $r;
            }
        }

        $this->db->save_queries = false;

        return $this->_balance_carries;
    }

    // The recorded carry row for ONE customer, or null while they are still on the
    // old vt_status rule.
    public function customer_carry($customer_id)
    {
        $id = (int) $customer_id;

        if ($id <= 0) {
            return null;
        }

        $carries = $this->_all_carries();

        return isset($carries[$id]) ? $carries[$id] : null;
    }

    // Every carry row keyed by customer id (used by the list pages).
    public function customer_carries()
    {
        return $this->_all_carries();
    }

    // The carry as it stood at a given moment: a customer who had not been carried
    // yet at that time was still on the old vt_status rule, so historic receipts
    // (and historic ledger rows) resolve to the rule that actually applied then.
    private function _carry_at($customer_id, $as_of)
    {
        $carry = $this->customer_carry($customer_id);

        if ($carry === null || $as_of === null || $as_of === '') {
            return $carry;
        }

        if (!empty($carry->carried_datetime) && $carry->carried_datetime > $as_of) {
            return null;
        }

        return $carry;
    }

    // -------------------------------------------------------------------------
    // SQL fragments for the list screens, so the per-customer rule is written once.
    // Use them together:
    //     ... FROM orders o {carry_join_sql} WHERE {orders_due_where_sql} ...
    // -------------------------------------------------------------------------
    public function carry_join_sql($order_alias = 'o', $carry_alias = 'cbc')
    {
        return "LEFT JOIN customer_balance_carry $carry_alias"
             . " ON $carry_alias.customer_id = $order_alias.customer_id"
             . " AND $carry_alias.deleted_at IS NULL";
    }

    public function orders_due_where_sql($order_alias = 'o', $carry_alias = 'cbc')
    {
        return "($carry_alias.customer_id IS NULL AND $order_alias.vt_status = '0')"
             . " OR ($carry_alias.customer_id IS NOT NULL AND $order_alias.id > $carry_alias.order_id_mark)";
    }

    // -------------------------------------------------------------------------
    // THE funnel for every ledger write. Anything that moves a customer's money
    // must come through here so that:
    //   1. the customer's old vt_status balance is recorded the first time money is
    //      received (silently — the operator sees nothing change but the balance),
    //   2. the row stores the outstanding it produced, so a receipt reprint shows
    //      the balance as of that receipt and never today's.
    //
    // @return int the new customer_ledger.id
    // -------------------------------------------------------------------------
    public function post_ledger_entry($data)
    {
        $customer_id = isset($data['customer_id']) ? (int) $data['customer_id'] : 0;

        if (empty($data['created_datetime'])) {
            $data['created_datetime'] = date('Y-m-d H:i:s', time());
        }
        if (!isset($data['created_user_id']) && isset($this->session)) {
            $data['created_user_id'] = $this->session->userdata('user_id');
        }

        // Before the row lands: record where the old system stopped for this customer.
        $this->capture_customer_carry($customer_id);

        $this->db->insert('customer_ledger', $data);
        $ledger_id = $this->db->insert_id();

        if ($this->db->field_exists('balance_after', 'customer_ledger')) {
            $this->_balance_carries = null;
            $this->db->where('id', $ledger_id);
            $this->db->update('customer_ledger', array(
                'balance_after' => $this->customer_balance($customer_id),
            ));
        }

        $this->db->save_queries = false;

        return $ledger_id;
    }

    /**
     * Record, silently, the balance the OLD system shows for this customer.
     *
     * Called from post_ledger_entry() the first time money arrives on an account,
     * so it needs no operator action and cannot be forgotten. A sum of 0 is still
     * recorded: the row is the marker that says "this customer left vt_status on
     * this date", which is what stops later writes touching vt_status again.
     *
     * @return float|null the recorded amount, or null if it was already recorded
     */
    public function capture_customer_carry($customer_id, $trigger_ledger_id = null)
    {
        $id = (int) $customer_id;

        if ($id <= 0 || !$this->db->table_exists('customer_balance_carry')) {
            return null;
        }
        if ($this->customer_carry($id)) {
            return null;
        }

        // The figure the previous software called the customer's balance: the
        // vt_status debtors as they stand at this instant.
        $row = $this->db->query(
            "SELECT COALESCE(SUM(grandtotal - COALESCE(paid_amt, 0)), 0) AS due
               FROM orders
              WHERE customer_id = ? AND status = '1' AND vt_status = '0'",
            array($id)
        )->row();

        // The boundary is the customer's LAST order of any kind, so every order that
        // already exists is covered by the carry above and none of them is counted
        // again. A sale opened from now on gets a higher id and is counted from its
        // own grandtotal - paid_amt.
        $mark_row = $this->db->query(
            "SELECT COALESCE(MAX(id), 0) AS mark FROM orders WHERE customer_id = ?",
            array($id)
        )->row();

        $amount = $row ? (float) $row->due : 0;
        $mark   = $mark_row ? (int) $mark_row->mark : 0;
        $tm     = date('Y-m-d H:i:s', time());
        $uid    = isset($this->session) ? $this->session->userdata('user_id') : null;

        // INSERT IGNORE: two tills taking the customer's first deposit at the same
        // moment must not produce an error page, and the unique key means exactly
        // one carry is ever recorded.
        $this->db->query(
            "INSERT IGNORE INTO customer_balance_carry
                (customer_id, carry_amount, order_id_mark, carried_datetime,
                 ledger_entry_id, note, created_user_id, created_datetime)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
            array(
                $id,
                $amount,
                $mark,
                $tm,
                $trigger_ledger_id,
                'Balance brought over from the previous software (recorded on first deposit)',
                $uid,
                $tm,
            )
        );

        $this->_balance_carries = null;

        $this->db->save_queries = false;

        return $amount;
    }

    /**
     * Recompute the stored outstanding of every ledger row of one customer, in
     * date order. Used after a row is edited so the stored receipts and the running
     * balance column stay true to the journal.
     */
    public function rebuild_ledger_balances($customer_id)
    {
        if (!$this->db->field_exists('balance_after', 'customer_ledger')) {
            return;
        }

        $rows = $this->db->query(
            "SELECT id, created_datetime
               FROM customer_ledger
              WHERE customer_id = ? AND deleted_at IS NULL
              ORDER BY created_datetime ASC, id ASC",
            array((int) $customer_id)
        )->result();

        foreach ($rows as $r) {
            $parts = $this->customer_balance_parts($customer_id, $r->created_datetime, $r->id);

            $this->db->where('id', $r->id);
            $this->db->update('customer_ledger', array('balance_after' => $parts['balance']));
        }

        $this->db->save_queries = false;
    }

    private function _blank_balance_parts()
    {
        return array(
            'balance'        => 0.0,
            'orders_due'     => 0.0,
            'ledger_debits'  => 0.0,
            'ledger_credits' => 0.0,
            'carry'          => 0.0,
            'orders'         => 0,
            'ledger_rows'    => 0,
        );
    }

    // Full breakdown for ONE customer: balance + the pieces + row counts
    // (Customers::_customer_delete_reason() relies on the counts and the balance).
    //
    // Pass $as_of (datetime) to get the balance as it stood at that moment — a
    // receipt reprint falls back to this when the row predates stored balances —
    // and/or $ledger_max_id to cut the ledger off at a specific entry. Both are
    // optional and only ever narrow the same expression, never change it.
    public function customer_balance_parts($customer_id, $as_of = null, $ledger_max_id = 0)
    {
        $id = (int) $customer_id;

        if ($id <= 0) {
            return $this->_blank_balance_parts();
        }

        $out = $this->_blank_balance_parts();

        $carry = $this->_carry_at($id, $as_of);

        if ($carry !== null) {
            // Carried over: the old vt_status balance is on record, and only orders
            // opened after it count, each from its own grandtotal - paid_amt.
            $out['carry'] = (float) $carry->carry_amount;

            $order_sql  = "SELECT COUNT(*) AS n,
                                  COALESCE(SUM(GREATEST(grandtotal - COALESCE(paid_amt, 0), 0)), 0) AS due
                             FROM orders
                            WHERE customer_id = ? AND status = '1' AND id > ?";
            $order_bind = array($id, (int) $carry->order_id_mark);
        } else {
            // Still on the old system: the vt_status debtors, exactly as before.
            $order_sql  = "SELECT COUNT(*) AS n,
                                  COALESCE(SUM(GREATEST(grandtotal - COALESCE(paid_amt, 0), 0)), 0) AS due
                             FROM orders
                            WHERE customer_id = ? AND status = '1' AND vt_status = '0'";
            $order_bind = array($id);
        }

        if ($as_of !== null && $as_of !== '') {
            $order_sql   .= ' AND ordered_datetime <= ?';
            $order_bind[] = $as_of;
        }

        $o = $this->db->query($order_sql, $order_bind)->row();

        if ($o) {
            $out['orders']     = (int) $o->n;
            $out['orders_due'] = (float) $o->due;
        }

        if ($this->db->table_exists('customer_ledger')) {
            $ledger_sql  = "SELECT COUNT(*) AS n,
                                   COALESCE(SUM(CASE WHEN entry_type = 'debit'  THEN amount ELSE 0 END), 0) AS debits,
                                   COALESCE(SUM(CASE WHEN entry_type = 'credit' THEN amount ELSE 0 END), 0) AS credits
                              FROM customer_ledger
                             WHERE customer_id = ? AND deleted_at IS NULL";
            $ledger_bind = array($id);

            if ($as_of !== null && $as_of !== '') {
                $ledger_sql   .= ' AND created_datetime <= ?';
                $ledger_bind[] = $as_of;
            }
            if ((int) $ledger_max_id > 0) {
                $ledger_sql   .= ' AND id <= ?';
                $ledger_bind[] = (int) $ledger_max_id;
            }

            $l = $this->db->query($ledger_sql, $ledger_bind)->row();

            if ($l) {
                $out['ledger_rows']    = (int) $l->n;
                $out['ledger_debits']  = (float) $l->debits;
                $out['ledger_credits'] = (float) $l->credits;
            }
        }

        $out['balance'] = round(
            $out['carry'] + $out['orders_due'] + $out['ledger_debits'] - $out['ledger_credits'],
            2
        );

        $this->db->save_queries = false;

        return $out;
    }

    // Just the number, for the many screens that only display it.
    public function customer_balance($customer_id)
    {
        $parts = $this->customer_balance_parts($customer_id);

        return $parts['balance'];
    }

    // Every customer in three grouped queries (the list pages must stay fast).
    // @return array customer_id => customer_balance_parts() shape
    public function customer_balances()
    {
        $out = array();

        $ensure = function ($id) use (&$out) {
            if (!isset($out[$id])) {
                $out[$id] = $this->_blank_balance_parts();
            }
            return $id;
        };

        // Customers who have already received money: their recorded old-system balance.
        foreach ($this->_all_carries() as $cid => $carry) {
            $ensure($cid);
            $out[$cid]['carry'] = (float) $carry->carry_amount;
        }

        $o = $this->db->query(
            "SELECT o.customer_id, COUNT(*) AS n,
                    COALESCE(SUM(GREATEST(o.grandtotal - COALESCE(o.paid_amt, 0), 0)), 0) AS due
               FROM orders o
               " . $this->carry_join_sql() . "
              WHERE o.status = '1' AND (" . $this->orders_due_where_sql() . ")
              GROUP BY o.customer_id"
        );
        foreach ($o->result() as $row) {
            $ensure($row->customer_id);
            $out[$row->customer_id]['orders']     = (int) $row->n;
            $out[$row->customer_id]['orders_due'] = (float) $row->due;
        }

        if ($this->db->table_exists('customer_ledger')) {
            $l = $this->db->query(
                "SELECT customer_id, COUNT(*) AS n,
                        COALESCE(SUM(CASE WHEN entry_type = 'debit'  THEN amount ELSE 0 END), 0) AS debits,
                        COALESCE(SUM(CASE WHEN entry_type = 'credit' THEN amount ELSE 0 END), 0) AS credits
                   FROM customer_ledger
                  WHERE deleted_at IS NULL
                  GROUP BY customer_id"
            );
            foreach ($l->result() as $row) {
                $ensure($row->customer_id);
                $out[$row->customer_id]['ledger_rows']    = (int) $row->n;
                $out[$row->customer_id]['ledger_debits']  = (float) $row->debits;
                $out[$row->customer_id]['ledger_credits'] = (float) $row->credits;
            }
        }

        foreach ($out as $id => $parts) {
            $out[$id]['balance'] = round(
                $parts['carry'] + $parts['orders_due'] + $parts['ledger_debits'] - $parts['ledger_credits'],
                2
            );
        }

        $this->db->save_queries = false;

        return $out;
    }

    // =========================================================================
    // SUPPLIER PAYABLE LEDGER — the twin of the customer ledger (above).
    // -------------------------------------------------------------------------
    // Direction, exactly as stored in `supplier_ledger`:
    //   debit  = goods arrived unpaid       -> we owe the supplier MORE
    //   credit = we paid (partial or full)  -> we owe the supplier LESS
    //
    //   balance (what we still owe) = SUM(debits) - SUM(credits)
    //
    // Amounts are always stored POSITIVE; the direction lives in entry_type only,
    // so a statement is a running total and no sign can be lost. Every write goes
    // through post_supplier_ledger_entry() so the row also carries the balance it
    // produced (a reprinted receipt must show that day's balance, not today's).
    //
    // A shop that has not run db_upgrade_035 yet is unaffected: each reader is
    // guarded by supplier_ledger_ready() and simply reports "nothing owed".
    // =========================================================================

    /** Is the supplier ledger table present? (migration 035 not yet run = false) */
    public function supplier_ledger_ready()
    {
        return $this->db->table_exists('supplier_ledger');
    }

    /** Does this installation already store the payment's business date? (036) */
    public function supplier_payment_date_ready()
    {
        return $this->supplier_ledger_ready() && $this->db->field_exists('payment_date', 'supplier_ledger');
    }

    /**
     * The business date of a payment as Y-m-d — today when the field was left blank.
     *
     * A future date is not a payment, it is a typo, so it comes back as '' for the
     * caller to reject rather than being stored and quietly polluting the statement.
     *
     * @return string Y-m-d, or '' when the value is unusable
     */
    public function payment_date_or_today($value)
    {
        $value = trim((string) $value);

        if ($value === '') {
            return date('Y-m-d');
        }

        $ts = strtotime($value);
        if ($ts === false) {
            return '';
        }

        $date = date('Y-m-d', $ts);

        return ($date > date('Y-m-d')) ? '' : $date;
    }

    /**
     * The date to SHOW for a ledger row: the business date when it exists, otherwise
     * the day the row was written (rows posted before db_upgrade_036).
     */
    public function ledger_row_date($entry)
    {
        if ($entry && !empty($entry->payment_date) && $entry->payment_date !== '0000-00-00') {
            return $entry->payment_date;
        }

        return $entry ? $entry->created_datetime : '';
    }

    /**
     * The receipt payload for a supplier payment — the exact shape the views already
     * consume. Built from the ledger row itself so a payment taken at receive time
     * and one taken from the supplier ledger print identical slips.
     *
     * @return array|null null when the row does not exist
     */
    public function supplier_payment_receipt($ledger_id)
    {
        if (!$this->supplier_ledger_ready()) {
            return null;
        }

        $this->load->helper('url');

        $row = $this->db->query(
            "SELECT l.*, s.name AS supplier_name, u.fullname AS received_by
               FROM supplier_ledger l
               LEFT JOIN suppliers s ON s.id = l.supplier_id
               LEFT JOIN users u ON u.id = l.created_user_id
              WHERE l.id = ?
              LIMIT 1",
            array((int) $ledger_id)
        )->row();

        if (!$row) {
            return null;
        }

        $this->db->save_queries = false;

        return array(
            'id'             => (int) $row->id,
            'reference'      => (string) $row->reference_id,
            'supplier_id'    => (int) $row->supplier_id,
            'supplier_name'  => (string) $row->supplier_name,
            'amount_paid'    => round((float) $row->amount, 2),
            'balance'        => round((float) $row->balance_after, 2),
            'payment_method' => (string) $row->payment_method_name,
            'received_by'    => (string) $row->received_by,
            'payment_date'   => substr((string) $this->ledger_row_date($row), 0, 10),
            'datetime'       => (string) $row->created_datetime,
            'receipt_url'    => base_url() . 'setting/print_supplier_receipt?id=' . (int) $row->id,
        );
    }

    /**
     * The payable a RECEIVED purchase order created, keyed by the 'PO-<id>' reference
     * the receiving code writes. Answers the only question the receive screen asks:
     * do we still owe money for this order?
     *
     * @return array|null  array('amount', 'supplier_id', 'settled', 'settlement_id')
     */
    public function supplier_po_payable($po_id)
    {
        if (!$this->supplier_ledger_ready()) {
            return null;
        }

        $reference = 'PO-' . (int) $po_id;

        $rows = $this->db->query(
            "SELECT id, supplier_id, entry_type, amount
               FROM supplier_ledger
              WHERE reference_id = ?
              ORDER BY id ASC",
            array($reference)
        )->result();

        if (empty($rows)) {
            return null;
        }

        $out = array('amount' => 0.0, 'supplier_id' => 0, 'settled' => false, 'settlement_id' => 0);

        foreach ($rows as $r) {
            if ($r->entry_type === 'debit') {
                $out['amount'] = round((float) $r->amount, 2);
                $out['supplier_id'] = (int) $r->supplier_id;
            } else {
                $out['settled'] = true;
                $out['settlement_id'] = (int) $r->id;
            }
        }

        $this->db->save_queries = false;

        return $out;
    }

    /**
     * THE funnel for every supplier ledger write.
     *
     * @return int the new supplier_ledger.id, or 0 when it could not be written
     */
    public function post_supplier_ledger_entry($data)
    {
        if (!$this->supplier_ledger_ready()) {
            return 0;
        }

        $supplier_id = isset($data['supplier_id']) ? (int) $data['supplier_id'] : 0;
        if ($supplier_id <= 0) {
            return 0;
        }

        if (!isset($data['entry_type']) || !in_array($data['entry_type'], array('debit', 'credit'), true)) {
            $data['entry_type'] = 'debit';
        }
        if (empty($data['created_datetime'])) {
            $data['created_datetime'] = date('Y-m-d H:i:s', time());
        }
        if (!isset($data['created_user_id']) && isset($this->session)) {
            $data['created_user_id'] = $this->session->userdata('user_id');
        }

        // payment_date (db_upgrade_036) is the business date the money moved, which
        // may be earlier than the day it was typed in. Not every installation has run
        // 036 yet, so the value is dropped again when the column is missing.
        if (!empty($data['payment_date']) && !$this->db->field_exists('payment_date', 'supplier_ledger')) {
            unset($data['payment_date']);
        }

        $this->db->insert('supplier_ledger', $data);
        $ledger_id = $this->db->insert_id();

        if ($this->db->field_exists('balance_after', 'supplier_ledger')) {
            $this->db->where('id', $ledger_id);
            $this->db->update('supplier_ledger', array(
                'balance_after' => $this->supplier_balance($supplier_id),
            ));
        }

        $this->db->save_queries = false;

        return $ledger_id;
    }

    /** What we still owe ONE supplier (negative = we overpaid them). */
    public function supplier_balance($supplier_id)
    {
        if (!$this->supplier_ledger_ready()) {
            return 0.0;
        }

        $row = $this->db->query(
            "SELECT COALESCE(SUM(CASE WHEN entry_type = 'debit' THEN amount ELSE -amount END), 0) AS bal
               FROM supplier_ledger WHERE supplier_id = ?",
            array((int) $supplier_id)
        )->row();

        $this->db->save_queries = false;

        return round($row ? (float) $row->bal : 0, 2);
    }

    /**
     * Every supplier's balance in ONE query — the list page must not run a query
     * per row.
     *
     * @return array supplier_id => balance (what we owe; negative = overpaid)
     */
    public function supplier_balances()
    {
        $out = array();

        if (!$this->supplier_ledger_ready()) {
            return $out;
        }

        $rows = $this->db->query(
            "SELECT supplier_id,
                    COALESCE(SUM(CASE WHEN entry_type = 'debit'  THEN amount ELSE 0 END), 0) AS debits,
                    COALESCE(SUM(CASE WHEN entry_type = 'credit' THEN amount ELSE 0 END), 0) AS credits
               FROM supplier_ledger
              GROUP BY supplier_id"
        )->result();

        foreach ($rows as $r) {
            $out[(int) $r->supplier_id] = round((float) $r->debits - (float) $r->credits, 2);
        }

        $this->db->save_queries = false;

        return $out;
    }

    /**
     * The whole payable position in one call — what the suppliers index needs for
     * its summary cards. Balances come from supplier_balances() (a single query),
     * the name/count lookups add three more; never one query per row.
     *
     * @return array total/suppliers          what we owe, and to how many
     *               advances/advanced_suppliers money paid ahead of the goods
     *               highest_name/highest_amount the single biggest balance
     *               last_payment               object|null: the newest credit row
     *               suppliers_total/active/inactive the register itself
     */
    public function supplier_overview()
    {
        $out = array(
            'total'              => 0.0,
            'suppliers'          => 0,
            'advances'           => 0.0,
            'advanced_suppliers' => 0,
            'highest_id'         => 0,
            'highest_name'       => '',
            'highest_amount'     => 0.0,
            'last_payment'       => null,
            'suppliers_total'    => 0,
            'suppliers_active'   => 0,
            'suppliers_inactive' => 0,
        );

        foreach ($this->supplier_balances() as $supplier_id => $balance) {
            if ($balance > 0) {
                $out['total'] += $balance;
                ++$out['suppliers'];

                if ($balance > $out['highest_amount']) {
                    $out['highest_amount'] = $balance;
                    $out['highest_id']     = (int) $supplier_id;
                }
            } elseif ($balance < 0) {
                // Paid ahead: the goods are not in yet, so the shop is in credit.
                $out['advances'] += abs($balance);
                ++$out['advanced_suppliers'];
            }
        }

        $out['total']          = round($out['total'], 2);
        $out['advances']       = round($out['advances'], 2);
        $out['highest_amount'] = round($out['highest_amount'], 2);

        if ($out['highest_id'] > 0) {
            $row = $this->db->select('name')->get_where('suppliers', array('id' => $out['highest_id']))->row();
            $out['highest_name'] = $row ? $row->name : '';
        }

        $register = $this->db->query(
            "SELECT COUNT(*) AS n,
                    COALESCE(SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END), 0) AS active
               FROM suppliers"
        )->row();

        if ($register) {
            $out['suppliers_total']    = (int) $register->n;
            $out['suppliers_active']   = (int) $register->active;
            $out['suppliers_inactive'] = $out['suppliers_total'] - $out['suppliers_active'];
        }

        if ($this->supplier_ledger_ready()) {
            $out['last_payment'] = $this->db->query(
                "SELECT l.amount, l.payment_method_name, l.reference_id, l.created_datetime,
                        s.name AS supplier_name
                   FROM supplier_ledger l
                   LEFT JOIN suppliers s ON s.id = l.supplier_id
                  WHERE l.entry_type = 'credit'
                  ORDER BY l.id DESC
                  LIMIT 1"
            )->row();
        }

        $this->db->save_queries = false;

        return $out;
    }

    /**
     * The statement rows for one supplier, oldest first (a ledger reads downwards
     * and the running balance must accumulate from the top).
     */
    public function supplier_ledger_entries($supplier_id, $limit = 0, $offset = 0)
    {
        if (!$this->supplier_ledger_ready()) {
            return array();
        }

        $sql = "SELECT l.*, u.fullname AS created_by_name
                  FROM supplier_ledger l
                  LEFT JOIN users u ON u.id = l.created_user_id
                 WHERE l.supplier_id = ?
                 ORDER BY l.id ASC";
        $args = array((int) $supplier_id);

        if ($limit > 0) {
            $sql .= ' LIMIT ' . (int) $offset . ', ' . (int) $limit;
        }

        $rows = $this->db->query($sql, $args)->result();

        $this->db->save_queries = false;

        return $rows;
    }

    // =========================================================================
    // COLLECTION SALE — SETS
    // -------------------------------------------------------------------------
    // A set is a MEMBERSHIP LIST of real products. It has NO stock and NO price:
    // it always sells at the sum of its members' own prices, and the members' own
    // inventory is what gets deducted (the POS expands a set into ordinary cart
    // lines, so the whole sale/return/report pipeline is untouched).
    //
    // Never give a set its own product or inventory row — two records claiming the
    // same physical stock is the very inconsistency this design avoids.
    //
    // Availability is DERIVED on every read, never stored, so the office screen and
    // the till can never disagree:
    //
    //     sets_available = MIN over members of FLOOR(in_stock / required_qty)
    //
    // If ANY member cannot cover its required quantity, the whole set is unsellable
    // (0 sets) and carries the reason. The definition is never deleted because of
    // stock — it heals itself the moment the shelf is replenished.
    // =========================================================================

    // Trim trailing zeros off a quantity for display: 2.00 -> "2", 1.50 -> "1.5".
    private function _qty_text($n)
    {
        $s = rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');

        return ($s === '') ? '0' : $s;
    }

    /**
     * Every set, with its members and its live availability at one outlet.
     *
     * ONE read for a whole screen (2 queries, no N+1). The Sets landing page, the
     * POS tile row and pos/getSetDetail all call this, so all three always agree.
     *
     * @param  int  $outlet_id
     * @param  bool $only_sellable  POS passes TRUE — disabled/unsellable sets are hidden
     * @return array code => array(id, code, name, status, sellable, sets_available,
     *                            reason, retail_total, wholesale_total, members[])
     */
    public function sets_for_outlet($outlet_id, $only_sellable = false)
    {
        if (!$this->db->table_exists('product_sets') || !$this->db->table_exists('product_set_items')) {
            return array();
        }

        $outlet_id = (int) $outlet_id;

        $setRows = $this->db->query(
            "SELECT ps.id, ps.code, ps.name, ps.description, ps.category, ps.status,
                    COALESCE(c.name, '') AS category_name
               FROM product_sets ps
               LEFT JOIN category c ON c.id = ps.category
              WHERE ps.deleted_at IS NULL
              ORDER BY ps.sort_order ASC, ps.name ASC"
        )->result();

        if (count($setRows) === 0) {
            $this->db->save_queries = false;
            return array();
        }

        $memberRows = $this->db->query(
            "SELECT psi.set_id, psi.product_code, psi.qty, p.name, p.status AS product_status,
                    p.retail_price, COALESCE(p.wholesale_price, 0) AS wholesale_price,
                    COALESCE(inv.qty, 0) AS in_stock
               FROM product_set_items psi
               LEFT JOIN products p ON p.code = psi.product_code
               LEFT JOIN (SELECT product_code, SUM(qty) AS qty
                            FROM inventory
                           WHERE outlet_id = ?
                           GROUP BY product_code) inv ON inv.product_code = psi.product_code
              ORDER BY psi.set_id ASC, psi.sort_order ASC, psi.id ASC",
            array($outlet_id)
        )->result();

        $bySet = array();
        foreach ($memberRows as $m) {
            $bySet[(int) $m->set_id][] = $m;
        }

        $sets = array();

        foreach ($setRows as $s) {
            $set_id  = (int) $s->id;
            $members = isset($bySet[$set_id]) ? $bySet[$set_id] : array();

            $out = array(
                'id'              => $set_id,
                'code'            => $s->code,
                'name'            => $s->name,
                'description'     => $s->description,
                'category'        => $s->category,
                'category_name'   => $s->category_name,
                'status'          => (int) $s->status,
                'sellable'        => false,
                'sets_available'  => 0,
                'reason'          => '',
                'retail_total'    => 0.0,
                'wholesale_total' => 0.0,
                'members'         => array(),
            );

            $short   = array();   // members that hold the set back
            $missing = array();   // members whose product no longer exists / is disabled
            $minSets = null;

            foreach ($members as $m) {
                $req = (int) $m->qty;
                if ($req < 1) {
                    $req = 1;
                }

                $stock  = (float) $m->in_stock;
                $active = ($m->name !== null) && ((int) $m->product_status === 1);
                $supported = ($active && $stock >= $req) ? (int) floor($stock / $req) : 0;
                $label  = ($m->name !== null) ? $m->name : $m->product_code;

                $line = array(
                    'pcode'          => $m->product_code,
                    'name'           => $label,
                    'required_qty'   => $req,
                    'retail'         => (float) $m->retail_price,
                    'wholesale'      => (float) $m->wholesale_price,
                    'in_stock'       => $stock,
                    'sets_supported' => $supported,
                    'short'          => ($active && $stock < $req) ? ($req - $stock) : 0,
                    'active'         => $active,
                );

                $out['retail_total']    += (float) $m->retail_price * $req;
                $out['wholesale_total'] += (float) $m->wholesale_price * $req;
                $out['members'][]        = $line;

                if (!$active) {
                    $missing[] = $label;
                } elseif ($stock < $req) {
                    $short[] = $line;
                }

                $minSets = ($minSets === null) ? $supported : min($minSets, $supported);
            }

            $out['sets_available'] = ($minSets === null) ? 0 : (int) $minSets;
            $out['sellable'] = ((int) $s->status === 1)
                && (count($members) > 0)
                && (count($missing) === 0)
                && ($out['sets_available'] >= 1);

            // Why not — the exact sentence the office screen and the POS tile show.
            if (count($members) === 0) {
                $out['reason'] = 'No items in this set yet.';
            } elseif (count($missing) > 0) {
                $out['reason'] = 'Not available any more: ' . implode(', ', array_slice($missing, 0, 3));
            } elseif ($out['sets_available'] < 1) {
                $parts = array();
                foreach (array_slice($short, 0, 3) as $l) {
                    $parts[] = $l['name'] . ' needs ' . $this->_qty_text($l['required_qty'])
                             . ', ' . $this->_qty_text($l['in_stock']) . ' in stock';
                }
                $out['reason'] = implode('; ', $parts);
            } elseif ((int) $s->status !== 1) {
                $out['reason'] = 'Switched off by the shop.';
            }

            if ($only_sellable && !$out['sellable']) {
                continue;
            }

            $sets[$s->code] = $out;
        }

        $this->db->save_queries = false;

        return $sets;
    }

    // One set (by code or id) with its live availability, or null.
    public function set_detail($set_code_or_id, $outlet_id)
    {
        foreach ($this->sets_for_outlet($outlet_id) as $set) {
            if ((string) $set['code'] === (string) $set_code_or_id
                || (string) $set['id'] === (string) $set_code_or_id) {
                return $set;
            }
        }

        return null;
    }

    // Suggested unique code for a new set: SET-<NAME>, e.g. "JSS 1 Book Set"
    // -> SET-JSS1BOOKSET, then -2, -3 … if that is taken. Never collides with a
    // product code, so a set can never be mistaken for an item.
    public function next_set_code($name)
    {
        $base = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $name));
        $base = substr($base, 0, 12);
        if ($base === '') {
            $base = 'SET';
        }

        $code = 'SET-' . $base;
        $n    = 1;

        while ($this->set_code_taken($code)) {
            $n++;
            $code = 'SET-' . $base . '-' . $n;
        }

        return $code;
    }

    // A set code must be unique both among sets and against product codes.
    public function set_code_taken($code, $ignore_set_id = 0)
    {
        $code = $this->db->escape_str((string) $code);

        $set = $this->db->query(
            "SELECT id FROM product_sets WHERE code = '$code' AND deleted_at IS NULL AND id <> " . (int) $ignore_set_id
        )->num_rows();

        if ($set > 0) {
            return true;
        }

        return $this->db->query("SELECT id FROM products WHERE code = '$code'")->num_rows() > 0;
    }

    // =========================================================================
    // RESTAURANT MODE — RUNNING COST
    // -------------------------------------------------------------------------
    //   Margin (day)   = Sales − Running Cost
    //   Net    (month) = Sales − Running Cost − Overheads
    //
    // RUNNING COST is the expenditure made to put that day's food on the table,
    // recorded per OUTLET per DAY. The CATEGORY IS THE ITEM: "Chicken 20,000" means
    // the day's chicken spend was 20,000 — there is no deeper level of detail.
    //
    // A line with `category_id = NULL` means the owner did not itemise that day. It
    // is reported as "Unitemised" and never blended into a real category, so the
    // figures stay honest about what was left out.
    //
    // These methods are THE definition of every restaurant figure in the app.
    // =========================================================================

    private function _restaurant_day_range($from, $to)
    {
        return array(
            'from' => date('Y-m-d 00:00:00', strtotime($from)),
            'to'   => date('Y-m-d 23:59:59', strtotime($to)),
        );
    }

    // Restaurant mode: from the business profile, or deliberately switched on.
    public function get_restaurant_mode()
    {
        $type = $this->get_business_type();

        if ($type === 'restaurant_food') {
            return true;
        }

        if (!$this->db->field_exists('restaurant_mode', 'site_setting')) {
            return false;
        }

        $row = $this->db->get_where('site_setting', array('id' => '1'))->row();
        $enabled = ($row && (int) $row->restaurant_mode === 1);

        $this->db->save_queries = false;

        return $enabled;
    }

    /**
     * The categories offered when ENTERING an expense — in the order a person
     * actually reaches for them: what this outlet spends on most, first. A name is
     * all the user searches on, so a name is all this returns.
     *
     * Restaurant mode leaves the kitchen's running-cost categories out: that spend is
     * recorded on the daily sheet, and offering it here as well would count the same
     * money twice. `kind` defaults to 'overhead', so an installation that has never
     * marked a category behaves exactly as before.
     */
    public function expense_categories_for_entry($outlet_id = 0)
    {
        if (!$this->db->table_exists('expense_categories')) {
            return array();
        }

        $has_kind = $this->db->field_exists('kind', 'expense_categories');

        $sql = "SELECT id, name FROM expense_categories WHERE status = 1";

        if ($has_kind && $this->get_restaurant_mode()) {
            $sql .= " AND kind = 'overhead'";
        }

        $sql .= " ORDER BY name ASC";

        $rows = $this->db->query($sql)->result();

        // What this outlet has actually paid for in the last 30 days decides the order,
        // the same way the kitchen sheet orders its own items.
        $usage = array();

        if ((int) $outlet_id > 0 && $this->db->table_exists('expenses')) {
            $used = $this->db->query(
                "SELECT expense_category, COUNT(*) AS n
                   FROM expenses
                  WHERE outlet_id = ? AND status = 1 AND created_datetime >= ?
                  GROUP BY expense_category",
                array((int) $outlet_id, date('Y-m-d H:i:s', strtotime('-30 days')))
            )->result();

            foreach ($used as $u) {
                $usage[(int) $u->expense_category] = (int) $u->n;
            }
        }

        $out = array();
        foreach ($rows as $r) {
            $out[] = array(
                'id'    => (int) $r->id,
                'name'  => $r->name,
                'usage' => isset($usage[(int) $r->id]) ? $usage[(int) $r->id] : 0,
            );
        }

        usort($out, function ($a, $b) {
            if ($a['usage'] === $b['usage']) {
                return strcasecmp($a['name'], $b['name']);
            }
            return ($a['usage'] < $b['usage']) ? 1 : -1;
        });

        $this->db->save_queries = false;

        return $out;
    }

    /**
     * The category list for the sheet: 'running' goes into the pot, 'overhead' keeps
     * the doors open. Ordered by what this outlet uses most in the last 30 days, so
     * the common items are the first thing the thumb reaches — that is the whole
     * friction story of this screen.
     */
    public function running_cost_categories($kind = 'running', $outlet_id = 0)
    {
        if (!$this->db->table_exists('expense_categories')
            || !$this->db->field_exists('kind', 'expense_categories')) {
            return array();
        }

        $usage = array();

        if ((int) $outlet_id > 0 && $this->db->table_exists('restaurant_running_cost_items')) {
            $since = date('Y-m-d', strtotime('-30 days'));

            $rows = $this->db->query(
                "SELECT i.category_id, COUNT(*) AS n
                   FROM restaurant_running_cost_items i
                   JOIN restaurant_running_costs rc ON rc.id = i.running_cost_id
                  WHERE rc.outlet_id = ? AND rc.cost_date >= ? AND i.category_id IS NOT NULL
                  GROUP BY i.category_id",
                array((int) $outlet_id, $since)
            )->result();

            foreach ($rows as $r) {
                $usage[(int) $r->category_id] = (int) $r->n;
            }
        }

        $cats = $this->db->query(
            "SELECT id, name FROM expense_categories WHERE kind = ? AND status = 1 ORDER BY name ASC",
            array($kind)
        )->result();

        $out = array();
        foreach ($cats as $c) {
            $out[] = array(
                'id'    => (int) $c->id,
                'name'  => $c->name,
                'usage' => isset($usage[(int) $c->id]) ? $usage[(int) $c->id] : 0,
            );
        }

        usort($out, function ($a, $b) {
            if ($a['usage'] === $b['usage']) {
                return strcasecmp($a['name'], $b['name']);
            }
            return ($a['usage'] < $b['usage']) ? 1 : -1;
        });

        $this->db->save_queries = false;

        return $out;
    }

    // The sheet for one outlet+day, or null when the day has not been entered.
    public function running_cost_sheet($outlet_id, $date)
    {
        if (!$this->db->table_exists('restaurant_running_costs')) {
            return null;
        }

        $head = $this->db->query(
            "SELECT * FROM restaurant_running_costs WHERE outlet_id = ? AND cost_date = ?",
            array((int) $outlet_id, $date)
        )->row();

        if (!$head) {
            return null;
        }

        $rows = $this->db->query(
            "SELECT i.id, i.category_id, i.amount, i.note,
                    COALESCE(c.name, '') AS category_name
               FROM restaurant_running_cost_items i
               LEFT JOIN expense_categories c ON c.id = i.category_id
              WHERE i.running_cost_id = ?
              ORDER BY i.sort_order ASC, i.id ASC",
            array((int) $head->id)
        )->result();

        $items = array();
        $total = 0.0;
        foreach ($rows as $r) {
            $items[] = array(
                'id'            => (int) $r->id,
                'category_id'   => ($r->category_id === null) ? null : (int) $r->category_id,
                'category_name' => $r->category_name,
                'amount'        => (float) $r->amount,
                'note'          => (string) $r->note,
            );
            $total += (float) $r->amount;
        }

        $this->db->save_queries = false;

        return array(
            'id'        => (int) $head->id,
            'outlet_id' => (int) $head->outlet_id,
            'cost_date' => $head->cost_date,
            'note'      => (string) $head->note,
            'total'     => round($total, 2),
            'items'     => $items,
        );
    }

    /**
     * Save (or clear) one day's running cost. Re-saving the same day REPLACES its
     * lines — there is only ever one figure for an outlet+day. Sending no usable
     * lines clears the day, which is how "I entered it by mistake" is undone.
     *
     * @param  array $lines array of array('category_id' => int|null, 'amount' => float, 'note' => string)
     * @return int|null the sheet id, or null when the day is now empty
     */
    public function running_cost_save($outlet_id, $date, $lines, $note = '')
    {
        $outlet_id = (int) $outlet_id;

        if ($outlet_id <= 0 || !$this->db->table_exists('restaurant_running_costs')) {
            return null;
        }

        // Only real amounts are stored: a blank row the cashier added and abandoned
        // must never become a 0.00 line in the reports.
        $clean = array();
        foreach ((array) $lines as $l) {
            $amount = isset($l['amount']) ? (float) $l['amount'] : 0;

            if ($amount <= 0) {
                continue;
            }

            $cat = (isset($l['category_id']) && $l['category_id'] !== '' && $l['category_id'] !== null)
                ? (int) $l['category_id']
                : null;

            $clean[] = array(
                'category_id' => $cat,
                'amount'      => round($amount, 2),
                'note'        => isset($l['note']) ? substr((string) $l['note'], 0, 255) : '',
            );
        }

        $head = $this->db->query(
            "SELECT id FROM restaurant_running_costs WHERE outlet_id = ? AND cost_date = ?",
            array($outlet_id, $date)
        )->row();

        $user_id = isset($this->session) ? $this->session->userdata('user_id') : null;
        $tm      = date('Y-m-d H:i:s', time());

        if (count($clean) === 0) {
            if ($head) {
                $this->db->delete('restaurant_running_cost_items', array('running_cost_id' => $head->id));
                $this->db->delete('restaurant_running_costs', array('id' => $head->id));
            }
            $this->db->save_queries = false;
            return null;
        }

        if ($head) {
            $this->db->where('id', $head->id);
            $this->db->update('restaurant_running_costs', array(
                'note'             => $note,
                'updated_user_id'  => $user_id,
                'updated_datetime' => $tm,
            ));
            $head_id = (int) $head->id;
        } else {
            $this->db->insert('restaurant_running_costs', array(
                'outlet_id'        => $outlet_id,
                'cost_date'        => $date,
                'note'             => $note,
                'created_user_id'  => $user_id,
                'created_datetime' => $tm,
                'updated_user_id'  => $user_id,
                'updated_datetime' => $tm,
            ));
            $head_id = (int) $this->db->insert_id();
        }

        $this->db->delete('restaurant_running_cost_items', array('running_cost_id' => $head_id));

        $sort = 0;
        foreach ($clean as $line) {
            $this->db->insert('restaurant_running_cost_items', array(
                'running_cost_id' => $head_id,
                'category_id'     => $line['category_id'],
                'amount'          => $line['amount'],
                'note'            => $line['note'],
                'sort_order'      => $sort++,
            ));
        }

        $this->db->save_queries = false;

        return $head_id;
    }

    // The period's running cost (0 when nothing was entered).
    public function running_cost_total($outlet_id, $from, $to)
    {
        if (!$this->db->table_exists('restaurant_running_cost_items')) {
            return 0.0;
        }

        $row = $this->db->query(
            "SELECT COALESCE(SUM(i.amount), 0) AS t
               FROM restaurant_running_cost_items i
               JOIN restaurant_running_costs rc ON rc.id = i.running_cost_id
              WHERE rc.outlet_id = ? AND rc.cost_date >= ? AND rc.cost_date <= ?",
            array((int) $outlet_id, $from, $to)
        )->row();

        $this->db->save_queries = false;

        return $row ? round((float) $row->t, 2) : 0.0;
    }

    /**
     * What the running cost was spent ON, for a period — the report that answers
     * "how much did we spend on chicken this month?".
     * A NULL category comes back as "Unitemised" and is never merged into a real one.
     */
    public function running_cost_by_category($outlet_id, $from, $to)
    {
        $out = array();

        if (!$this->db->table_exists('restaurant_running_cost_items')) {
            return $out;
        }

        $rows = $this->db->query(
            "SELECT i.category_id,
                    COALESCE(c.name, '') AS category_name,
                    COALESCE(SUM(i.amount), 0) AS amount,
                    COUNT(*) AS `lines`
               FROM restaurant_running_cost_items i
               JOIN restaurant_running_costs rc ON rc.id = i.running_cost_id
               LEFT JOIN expense_categories c ON c.id = i.category_id
              WHERE rc.outlet_id = ? AND rc.cost_date >= ? AND rc.cost_date <= ?
              GROUP BY i.category_id, c.name
              ORDER BY amount DESC",
            array((int) $outlet_id, $from, $to)
        )->result();

        $total = 0.0;
        foreach ($rows as $r) {
            $total += (float) $r->amount;
        }

        foreach ($rows as $r) {
            $amount = (float) $r->amount;
            $out[] = array(
                'category_id'   => ($r->category_id === null) ? null : (int) $r->category_id,
                'category_name' => ($r->category_name === '') ? 'Unitemised' : $r->category_name,
                'unitemised'    => ($r->category_id === null),
                'amount'        => round($amount, 2),
                'lines'         => (int) $r->lines,
                'share'         => ($total > 0) ? round(($amount / $total) * 100, 1) : 0.0,
            );
        }

        $this->db->save_queries = false;

        return $out;
    }

    // Day-by-day running cost, including days entered as 0 lines (they appear once).
    public function running_cost_by_day($outlet_id, $from, $to)
    {
        $out = array();

        if (!$this->db->table_exists('restaurant_running_costs')) {
            return $out;
        }

        $rows = $this->db->query(
            "SELECT rc.cost_date, COALESCE(SUM(i.amount), 0) AS amount
               FROM restaurant_running_costs rc
               LEFT JOIN restaurant_running_cost_items i ON i.running_cost_id = rc.id
              WHERE rc.outlet_id = ? AND rc.cost_date >= ? AND rc.cost_date <= ?
              GROUP BY rc.id, rc.cost_date
              ORDER BY rc.cost_date DESC",
            array((int) $outlet_id, $from, $to)
        )->result();

        foreach ($rows as $r) {
            $out[] = array(
                'cost_date' => $r->cost_date,
                'amount'    => round((float) $r->amount, 2),
            );
        }

        $this->db->save_queries = false;

        return $out;
    }

    /**
     * Sales for a period, defined EXACTLY as the daily report defines them
     * (`Dailyreport_model::compile`): status 1 = sales, status 2 = returns stored as
     * negative grandtotals. Kept here so the restaurant margin and the daily report
     * can never disagree about what "sales" means.
     */
    public function sales_summary($outlet_id, $from, $to)
    {
        $range = $this->_restaurant_day_range($from, $to);
        $bind  = array($range['from'], $range['to']);

        $outlet_sql = '';
        if ((int) $outlet_id > 0) {
            $outlet_sql = ' AND o.outlet_id = ' . (int) $outlet_id;
        }

        $sales = $this->db->query(
            "SELECT COALESCE(SUM(grandtotal), 0) AS t FROM orders o
              WHERE o.ordered_datetime >= ? AND o.ordered_datetime <= ? AND o.status = 1" . $outlet_sql,
            $bind
        )->row();

        $returns = $this->db->query(
            "SELECT COALESCE(SUM(-1 * grandtotal), 0) AS t FROM orders o
              WHERE o.ordered_datetime >= ? AND o.ordered_datetime <= ? AND o.status = 2" . $outlet_sql,
            $bind
        )->row();

        $this->db->save_queries = false;

        $gross   = $sales ? (float) $sales->t : 0.0;
        $refunds = $returns ? (float) $returns->t : 0.0;

        return array(
            'sales'     => round($gross, 2),
            'returns'   => round($refunds, 2),
            'net_sales' => round($gross - $refunds, 2),
        );
    }

    /**
     * Sales per day for a period, on exactly the same definition as sales_summary()
     * (status 1 = sales, status 2 = returns stored as negative grandtotals). Used by
     * the restaurant report so a day's margin can be read next to its cost.
     * Returns date => array('sales', 'returns', 'net_sales').
     */
    public function sales_by_day($outlet_id, $from, $to)
    {
        $out = array();

        $range      = $this->_restaurant_day_range($from, $to);
        $outlet_sql = ((int) $outlet_id > 0) ? ' AND o.outlet_id = ' . (int) $outlet_id : '';

        $rows = $this->db->query(
            "SELECT DATE(o.ordered_datetime) AS d,
                    COALESCE(SUM(CASE WHEN o.status = 1 THEN o.grandtotal ELSE 0 END), 0) AS sales,
                    COALESCE(SUM(CASE WHEN o.status = 2 THEN -1 * o.grandtotal ELSE 0 END), 0) AS returns
               FROM orders o
              WHERE o.ordered_datetime >= ? AND o.ordered_datetime <= ?
                AND o.status IN (1, 2)" . $outlet_sql . "
              GROUP BY DATE(o.ordered_datetime)
              ORDER BY d DESC",
            array($range['from'], $range['to'])
        )->result();

        foreach ($rows as $r) {
            $out[$r->d] = array(
                'date'      => $r->d,
                'sales'     => round((float) $r->sales, 2),
                'returns'   => round((float) $r->returns, 2),
                'net_sales' => round((float) $r->sales - (float) $r->returns, 2),
            );
        }

        $this->db->save_queries = false;

        return $out;
    }

    /**
     * Guardrail: money already booked in the Expenses module under a RUNNING
     * category. That money belongs on the running-cost sheet; leaving it in both
     * places double-counts it. We never move the rows — screens just say so.
     */
    public function running_categories_in_expenses($outlet_id, $from, $to)
    {
        if (!$this->db->table_exists('expenses') || !$this->db->field_exists('kind', 'expense_categories')) {
            return array('count' => 0, 'total' => 0.0);
        }

        $range      = $this->_restaurant_day_range($from, $to);
        $outlet_sql = ((int) $outlet_id > 0) ? ' AND e.outlet_id = ' . (int) $outlet_id : '';

        $row = $this->db->query(
            "SELECT COUNT(*) AS n, COALESCE(SUM(e.amount), 0) AS t
               FROM expenses e
               JOIN expense_categories c ON c.id = e.expense_category
              WHERE e.created_datetime >= ? AND e.created_datetime <= ?
                AND e.status = 1 AND c.kind = 'running'" . $outlet_sql,
            array($range['from'], $range['to'])
        )->row();

        return array(
            'count' => $row ? (int) $row->n : 0,
            'total' => $row ? round((float) $row->t, 2) : 0.0,
        );
    }

    /**
     * Overheads for a period, taken from the Expenses module. Categories flagged
     * `kind = 'running'` are excluded so the two never overlap.
     */
    public function overhead_total($outlet_id, $from, $to)
    {
        if (!$this->db->table_exists('expenses')) {
            return 0.0;
        }

        $range      = $this->_restaurant_day_range($from, $to);
        $outlet_sql = ((int) $outlet_id > 0) ? ' AND e.outlet_id = ' . (int) $outlet_id : '';

        if ($this->db->field_exists('kind', 'expense_categories')) {
            $sql = "SELECT COALESCE(SUM(e.amount), 0) AS t
                      FROM expenses e
                      LEFT JOIN expense_categories c ON c.id = e.expense_category
                     WHERE e.created_datetime >= ? AND e.created_datetime <= ?
                       AND e.status = 1 AND (c.kind IS NULL OR c.kind = 'overhead')" . $outlet_sql;
        } else {
            $sql = "SELECT COALESCE(SUM(e.amount), 0) AS t
                      FROM expenses e
                     WHERE e.created_datetime >= ? AND e.created_datetime <= ?
                       AND e.status = 1" . $outlet_sql;
        }

        $row = $this->db->query($sql, array($range['from'], $range['to']))->row();

        return $row ? round((float) $row->t, 2) : 0.0;
    }

    /**
     * The day's own figures: sales, running cost, margin, margin %.
     * `entered` tells the screens whether the running cost is on record at all — the
     * difference between "we made 60%" and "nobody entered the cost today".
     */
    public function day_margin($outlet_id, $date)
    {
        $sales = $this->sales_summary($outlet_id, $date, $date);

        $sheet = $this->running_cost_sheet($outlet_id, $date);
        $cost  = $sheet ? (float) $sheet['total'] : 0.0;

        $margin = round($sales['net_sales'] - $cost, 2);
        $pct    = ($sales['net_sales'] > 0) ? round(($margin / $sales['net_sales']) * 100, 1) : 0.0;

        return array(
            'date'         => $date,
            'outlet_id'    => (int) $outlet_id,
            'sales'        => $sales['sales'],
            'returns'      => $sales['returns'],
            'net_sales'    => $sales['net_sales'],
            'running_cost' => round($cost, 2),
            'margin'       => $margin,
            'margin_pct'   => $pct,
            'entered'      => ($sheet !== null),
            'items'        => $sheet ? count($sheet['items']) : 0,
        );
    }
}
