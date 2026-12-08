<?php
    $user_id = $this->session->userdata('user_id');
    $user_em = $this->session->userdata('user_email');
    $user_role = $this->session->userdata('user_role');
    $user_outlet = $this->session->userdata('user_outlet');

    if (empty($user_id)) {
        redirect(base_url(), 'refresh');
    }

    $tk_c = $this->router->class;
    $tk_m = $this->router->method;

    $settingResult = $this->db->get_where('site_setting');
    $settingData = $settingResult->row();

    $setting_site_name = $settingData->site_name;

    if (isset($_COOKIE['outlet'])) {
        $this->load->helper('cookie');
        delete_cookie('outlet');
    }

    $login_name = '';
    $this->db->where('id', $user_id);
    $query = $this->db->get('users');
    $result = $query->result();
    if (!empty($result)) {
        $login_name = $result[0]->fullname;
    }

    $site_lang = $this->session->userdata('site_lang');
    if (empty($site_lang)) {
        $site_lang = 'english';
    }
    $dir = ($site_lang === 'arabic') ? 'rtl' : 'ltr';

    $show_customers   = $this->Constant_model->can('customers');
    $show_receive_pay = $this->Constant_model->can('receive_payment');
    $show_repayment   = $this->Constant_model->can('repayment_list');
    $show_debit       = $this->Constant_model->can('debit_transaction');
    $show_sales       = $this->Constant_model->can('sales');
    $show_reports     = $this->Constant_model->can('reports');
    $show_pnl         = $this->Constant_model->can('pnl');
    $show_pos         = $this->Constant_model->can('pos');
    $show_return      = $this->Constant_model->can('return_order');
    $show_expenses    = $this->Constant_model->can('expenses');
    $show_inventory   = $this->Constant_model->can('inventory');
    $show_stock_take  = $this->Constant_model->can('stock_take');
    $show_products    = $this->Constant_model->can('products');
    // Suppliers sits on its own below Products: buying stock and settling the people
    // it was bought from are one job, not a setting.
    $show_suppliers   = $this->Constant_model->can('settings.suppliers');
    $show_collection  = $this->Constant_model->get_collection_sale()
        && $this->Constant_model->can('collection_sale');
    $show_purchase    = $this->Constant_model->can('purchase_order');
    $show_return_po   = $this->Constant_model->can('return_purchase_order');
    $show_setting     = $this->Constant_model->can('setting');
    $show_online_store = (isset($settingData->ecommerce_enabled) && (int) $settingData->ecommerce_enabled === 1)
        && $this->Constant_model->can('shop_orders');

    // Restaurant (running cost): only when the business profile says so AND the role
    // may see it. Off = the menu is byte-for-byte what it was before.
    $show_restaurant = $this->Constant_model->get_restaurant_mode()
        && $this->Constant_model->can('running_cost');

    // Settings submenu — one permission per entry (was: raw role ids).
    $show_outlets     = $this->Constant_model->can('settings.outlets');
    $show_users       = $this->Constant_model->can('settings.users');
    $show_business    = $this->Constant_model->can('settings.business_profile');
    $show_roles_menu  = $this->Constant_model->can('settings.roles');
    $show_pay_methods = $this->Constant_model->can('settings.payment_methods');

    // Every screen that belongs to the Suppliers section (the register itself, one
    // supplier's ledger, add/edit, the printed slip). Used for menu highlighting, so
    // that section never lights up Setting as well.
    $supplier_methods = array('suppliers', 'supplier_ledger', 'addsupplier', 'editsupplier',
                              'print_supplier_receipt', 'insertSupplier', 'updateSupplier', 'deleteSupplier');
    $on_suppliers = ($tk_c == 'setting' && in_array($tk_m, $supplier_methods, true));

    // Permission mirror for Alpine views (window.Kyahi.can). UX only — every
    // controller re-checks the same permission server-side.
    $perms_json = json_encode($this->Constant_model->my_permission_flags());

    // In-app manual: resolve the help icon to the page for THIS screen and carry
    // the current URL so "back to the app" returns here. The helper is loaded
    // here because this partial is shared by every authenticated screen.
    $this->load->helper('help');
    $help_from = function_exists('current_url') ? current_url() : base_url();
?>
<!DOCTYPE html>
<html lang="<?php echo $site_lang; ?>" dir="<?php echo $dir; ?>">
<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<!-- The tab title is the SOFTWARE's brand. The client's own business name still
	     appears on screen (sidebar below, login heading) - that is their identity,
	     this is ours. -->
	<title><?php echo APP_BRAND; ?></title>

	<!-- Application icons: the Salepoint S (tools/make-icons.ps1). Separate from the
	     client's logo, which is user-defined in the business profile. -->
	<link rel="icon" href="<?=base_url()?>favicon.ico" sizes="32x32" />
	<link rel="icon" href="<?=base_url()?>assets/img/logo/favicon.svg" type="image/svg+xml" />
	<link rel="icon" href="<?=base_url()?>assets/img/logo/favicon.png" type="image/png" sizes="64x64" />
	<link rel="apple-touch-icon" href="<?=base_url()?>apple-touch-icon.png" />
    <?php require __DIR__ . '/pwa.php'; ?>
	<link rel="stylesheet" href="<?=base_url()?>assets/css/tailwind.build.css?v=<?php echo @filemtime(FCPATH.'assets/css/tailwind.build.css'); ?>">
	<?php $primary_color = isset($settingData->primary_color) ? $settingData->primary_color : '#0F766E'; require __DIR__ . '/theme_tokens.php'; ?>
	<style>[x-cloak]{display:none!important}
	/* The rail scrolls on its own (17 sections on a short screen). Its scrollbar is a
	   hairline, the same treatment as the sibling projects, so it never reads as a
	   third column of the layout. */
	#tenant-sidebar nav{scrollbar-width:thin;scrollbar-color:rgba(255,255,255,.18) transparent}
	#tenant-sidebar nav::-webkit-scrollbar{width:6px}
	#tenant-sidebar nav::-webkit-scrollbar-track{background:transparent}
	#tenant-sidebar nav::-webkit-scrollbar-thumb{background-color:rgba(255,255,255,.18);border-radius:3px}
	#tenant-sidebar nav::-webkit-scrollbar-thumb:hover{background-color:rgba(255,255,255,.3)}</style>
	<script>window.Kyahi = window.Kyahi || {}; window.Kyahi.perms = <?php echo $perms_json; ?>;</script>
	<?php require __DIR__ . '/error_lang.php'; ?>
	<script defer src="<?=base_url()?>assets/js/kyahi.js?v=<?php echo @filemtime(FCPATH.'assets/js/kyahi.js'); ?>"></script>
	<script defer src="<?=base_url()?>assets/js/alpine.min.js"></script>
    <meta name="csrf-token" content="<?php echo $this->security->get_csrf_hash(); ?>" />
    <script src="<?=base_url()?>assets/js/csrf.js?v=<?php echo @filemtime(FCPATH.'assets/js/csrf.js'); ?>"></script>
</head>

<body class="min-h-screen bg-gray-50 text-gray-800 antialiased">
<div x-data="{
        sidebarOpen: false,
        rtl: document.documentElement.dir === 'rtl',
        navQ: '',
        navMatches(label) {
            const s = this.navQ.trim().toLowerCase();
            return !s || String(label || '').includes(s);
        },
        navGroupHit(el) {
            const s = this.navQ.trim().toLowerCase();
            if (!s) return true;
            if (String(el.dataset.groupLabel || '').includes(s)) return true;
            return Array.from(el.querySelectorAll('a[data-label]'))
                        .some(a => String(a.dataset.label || '').includes(s));
        },
        navGroupLabelHit(el) {
            const s = this.navQ.trim().toLowerCase();
            const g = el.closest('[data-group-label]');
            return s !== '' && g !== null && String(g.dataset.groupLabel || '').includes(s);
        },
        get navAnyHit() {
            const s = this.navQ.trim().toLowerCase();
            if (!s) return true;
            return Array.from(document.querySelectorAll('#tenant-sidebar a[data-label]'))
                        .some(a => String(a.dataset.label || '').includes(s));
        }
    }" class="min-h-screen">

	<!-- Mobile overlay -->
	<div x-show="sidebarOpen" @click="sidebarOpen = false" class="fixed inset-0 z-30 bg-black/40 lg:hidden" x-cloak></div>

	<!-- Sidebar -->
	<aside
		:class="sidebarOpen ? 'translate-x-0' : (rtl ? 'translate-x-full' : '-translate-x-full')"
		id="tenant-sidebar"
		class="fixed inset-y-0 start-0 z-40 flex w-64 transform flex-col border-e border-white/10 text-gray-100 transition-transform duration-200 lg:translate-x-0">

		<div class="flex h-16 items-center justify-between border-b border-white/10 px-4">
			<a href="<?=base_url()?>dashboard" class="flex min-w-0 items-center gap-2.5">
				<span class="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-white/10 text-sm font-bold uppercase text-white ring-1 ring-white/15" aria-hidden="true"><?php echo strtoupper(mb_substr($setting_site_name, 0, 1)); ?></span>
				<span class="min-w-0">
					<span class="block truncate text-sm font-semibold leading-tight text-white"><?php echo $setting_site_name; ?></span>
					<span class="block text-[11px] leading-tight text-gray-400"><?php echo $this->lang->line('point_of_sales'); ?></span>
				</span>
			</a>
			<button type="button" @click="sidebarOpen = false" class="text-gray-400 hover:text-white lg:hidden">&times;</button>
		</div>

		<nav class="flex-1 overflow-y-auto p-3">
		<div class="sticky top-0 z-20 -mx-3 mb-2 bg-black/20 px-3 pb-2 pt-3 backdrop-blur-md">
			<div class="relative">
				<span class="pointer-events-none absolute inset-y-0 start-0 grid w-9 place-items-center text-gray-400">
					<svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z"/></svg>
				</span>
				<input type="search" x-model="navQ" autocomplete="off"
					placeholder="<?php echo $this->lang->line('search'); ?>"
					aria-label="<?php echo $this->lang->line('search'); ?>"
					class="h-11 w-full rounded-lg border border-white/15 bg-white/10 ps-9 pe-3 text-sm text-white placeholder:text-gray-400 focus:border-white/30 focus:bg-white/15 focus:outline-none focus:ring-2 focus:ring-white/25">
			</div>
		</div>

			<a href="<?=base_url()?>dashboard" data-label="<?php echo strtolower($this->lang->line('dashboard')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-2 text-sm md:min-h-[40px] <?php echo ($tk_c == 'dashboard') ? 'bg-accent font-semibold text-white' : 'font-medium text-gray-300 hover:bg-white/10 hover:text-white'; ?>">
				<?php echo $this->lang->line('dashboard'); ?>
			</a>

			<?php if ($show_online_store) { ?>
			<?php
                $openShop = ($tk_c == 'shopadmin');
            ?>
			<div data-group-label="<?php echo strtolower($this->lang->line('online_store')); ?>"
			x-show="navGroupHit($el)"
			x-data="{ open: <?php echo $openShop ? 'true' : 'false'; ?> }" class="mt-1">
				<button type="button" @click="open = !open" class="flex min-h-[44px] w-full items-center justify-between rounded-lg px-3 py-2 text-sm md:min-h-[40px] <?php echo $openShop ? 'bg-white/10 font-semibold text-white' : 'font-medium text-gray-300 hover:bg-white/10 hover:text-white'; ?>">
					<span><?php echo $this->lang->line('online_store'); ?></span>
					<svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
				</button>
				<div x-show="open || navQ.trim() !== ''" x-cloak class="ps-3">
					<a href="<?=base_url()?>shopadmin" data-label="<?php echo strtolower($this->lang->line('online_orders')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('online_orders'); ?></a>
					<a href="<?=base_url()?>shopadmin/access_requests" data-label="<?php echo strtolower($this->lang->line('online_access_requests')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('online_access_requests'); ?></a>
					<a href="<?=base_url()?>shopadmin/payments" data-label="<?php echo strtolower($this->lang->line('online_payments')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('online_payments'); ?></a>
					<a href="<?=base_url()?>shopadmin/shipping" data-label="<?php echo strtolower($this->lang->line('online_shipping')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('online_shipping'); ?></a>
				</div>
			</div>
			<?php } ?>

			<?php if ($show_customers) { ?>
			<a href="<?=base_url()?>customers/view" data-label="<?php echo strtolower($this->lang->line('customers')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-2 text-sm md:min-h-[40px] <?php echo ($tk_c == 'customers') ? 'bg-accent font-semibold text-white' : 'font-medium text-gray-300 hover:bg-white/10 hover:text-white'; ?>">
				<?php echo $this->lang->line('customers'); ?>
			</a>
			<?php } ?>

			<?php if ($show_receive_pay) { ?>
			<a href="<?=base_url()?>debit/receive_payment" data-label="<?php echo strtolower($this->lang->line('receive_payment')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-2 text-sm md:min-h-[40px] <?php echo ($tk_m == 'receive_payment') ? 'bg-accent font-semibold text-white' : 'font-medium text-gray-300 hover:bg-white/10 hover:text-white'; ?>">
				<?php echo $this->lang->line('receive_payment'); ?>
			</a>
			<?php } ?>

			<?php if ($show_repayment) { ?>
			<a href="<?=base_url()?>debit/deposit_today" data-label="<?php echo strtolower($this->lang->line('deposit_list')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-2 text-sm md:min-h-[40px] <?php echo ($tk_m == 'deposit_today') ? 'bg-accent font-semibold text-white' : 'font-medium text-gray-300 hover:bg-white/10 hover:text-white'; ?>">
				<?php echo $this->lang->line('deposit_list'); ?>
			</a>
			<?php } ?>



			<?php if ($show_sales) { ?>
			<?php
                // Sales
                $openSales = ($tk_c == 'sales');
            ?>
			<div data-group-label="<?php echo strtolower($this->lang->line('sales')); ?>"
			x-show="navGroupHit($el)"
			x-data="{ open: <?php echo $openSales ? 'true' : 'false'; ?> }" class="mt-1">
				<button type="button" @click="open = !open" class="flex min-h-[44px] w-full items-center justify-between rounded-lg px-3 py-2 text-sm md:min-h-[40px] <?php echo $openSales ? 'font-medium text-white' : 'font-medium text-gray-300 hover:bg-white/10 hover:text-white'; ?>">
					<span><?php echo $this->lang->line('sales'); ?></span>
					<svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
				</button>
				<div x-show="open || navQ.trim() !== ''" x-cloak class="ps-3">
					<a href="<?=base_url()?>sales/list_sales" data-label="<?php echo strtolower($this->lang->line('today_sales')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('today_sales'); ?></a>
					<a href="<?=base_url()?>reports/sold_by_products" data-label="<?php echo strtolower($this->lang->line('sold_products')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('sold_products'); ?></a>
					<a href="<?=base_url()?>sales/opened_bill" data-label="<?php echo strtolower($this->lang->line('opened_bill')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('opened_bill'); ?></a>
					<?php if ($user_role == '1') { ?>
					<a href="<?=base_url()?>pos/sale_edits" data-label="<?php echo strtolower($this->lang->line('sale_edit_audit')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('sale_edit_audit'); ?></a>
					<?php } ?>
				</div>
			</div>
			<?php } ?>

			<?php
                if ($show_reports) {
                    $openReports = ($tk_c == 'reports');
            ?>
			<div data-group-label="<?php echo strtolower($this->lang->line('reports')); ?>"
			x-show="navGroupHit($el)"
			x-data="{ open: <?php echo $openReports ? 'true' : 'false'; ?> }" class="mt-1">
				<button type="button" @click="open = !open" class="flex min-h-[44px] w-full items-center justify-between rounded-lg px-3 py-2 text-sm md:min-h-[40px] <?php echo $openReports ? 'font-medium text-white' : 'font-medium text-gray-300 hover:bg-white/10 hover:text-white'; ?>">
					<span><?php echo $this->lang->line('reports'); ?></span>
					<svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
				</button>
				<div x-show="open || navQ.trim() !== ''" x-cloak class="ps-3">
					<a href="<?=base_url()?>dailyreport" data-label="<?php echo strtolower($this->lang->line('daily_report')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('daily_report'); ?></a>
					<a href="<?=base_url()?>reports/daily_stock" data-label="<?php echo strtolower($this->lang->line('daily_stock')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('daily_stock'); ?></a>
					<a href="<?=base_url()?>reports/product_movement" data-label="<?php echo strtolower($this->lang->line('product_movement')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('product_movement'); ?></a>
					<a href="<?=base_url()?>reports/sales_report" data-label="<?php echo strtolower($this->lang->line('sales_report')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('sales_report'); ?></a>
					
					<a href="<?=base_url()?>customers/report" data-label="<?php echo strtolower($this->lang->line('customer_report')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('customer_report'); ?></a>
				</div>
			</div>
			<?php
                }
            ?>

			<?php
                if ($show_pnl) {
                    $openPnl = ($tk_c == 'pnl');
            ?>
			<div data-group-label="<?php echo strtolower($this->lang->line('pnl')); ?>"
			x-show="navGroupHit($el)"
			x-data="{ open: <?php echo $openPnl ? 'true' : 'false'; ?> }" class="mt-1">
				<button type="button" @click="open = !open" class="flex min-h-[44px] w-full items-center justify-between rounded-lg px-3 py-2 text-sm md:min-h-[40px] <?php echo $openPnl ? 'font-medium text-white' : 'font-medium text-gray-300 hover:bg-white/10 hover:text-white'; ?>">
					<span><?php echo $this->lang->line('pnl'); ?></span>
					<svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
				</button>
				<div x-show="open || navQ.trim() !== ''" x-cloak class="ps-3">
					<a href="<?=base_url()?>pnl/pnl_graph_view" data-label="<?php echo strtolower($this->lang->line('pnl')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('pnl'); ?></a>
					<a href="<?=base_url()?>pnl/pnl_report" data-label="<?php echo strtolower($this->lang->line('pnl_report')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('pnl_report'); ?></a>
				</div>
			</div>
			<?php
                }
            ?>

			<?php if ($show_pos) { ?>
			<a href="<?=base_url()?>pos" data-label="<?php echo strtolower($this->lang->line('pos')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-2 text-sm md:min-h-[40px] <?php echo ($tk_c == 'pos') ? 'bg-accent font-semibold text-white' : 'font-medium text-gray-300 hover:bg-white/10 hover:text-white'; ?>">
				<?php echo $this->lang->line('pos'); ?>
			</a>
			<?php } ?>

			<?php if ($show_return) { ?>
			<?php
                $openReturn = ($tk_c == 'returnorder');
            ?>
			<div data-group-label="<?php echo strtolower($this->lang->line('return_order')); ?>"
			x-show="navGroupHit($el)"
			x-data="{ open: <?php echo $openReturn ? 'true' : 'false'; ?> }" class="mt-1">
				<button type="button" @click="open = !open" class="flex min-h-[44px] w-full items-center justify-between rounded-lg px-3 py-2 text-sm md:min-h-[40px] <?php echo $openReturn ? 'font-medium text-white' : 'font-medium text-gray-300 hover:bg-white/10 hover:text-white'; ?>">
					<span><?php echo $this->lang->line('return_order'); ?></span>
					<svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
				</button>
				<div x-show="open || navQ.trim() !== ''" x-cloak class="ps-3">
					<a href="<?=base_url()?>returnorder/create_return" data-label="<?php echo strtolower($this->lang->line('create_return_order')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('create_return_order'); ?></a>
					<a href="<?=base_url()?>returnorder/return_report" data-label="<?php echo strtolower($this->lang->line('return_order_report')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('return_order_report'); ?></a>
					
				</div>
			</div>
			<?php } ?>

			<?php if ($show_expenses) { ?>
			<?php
                $openExpenses = ($tk_c == 'expenses');
            ?>
			<div data-group-label="<?php echo strtolower($this->lang->line('expenses')); ?>"
			x-show="navGroupHit($el)"
			x-data="{ open: <?php echo $openExpenses ? 'true' : 'false'; ?> }" class="mt-1">
				<button type="button" @click="open = !open" class="flex min-h-[44px] w-full items-center justify-between rounded-lg px-3 py-2 text-sm md:min-h-[40px] <?php echo $openExpenses ? 'font-medium text-white' : 'font-medium text-gray-300 hover:bg-white/10 hover:text-white'; ?>">
					<span><?php echo $this->lang->line('expenses'); ?></span>
					<svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
				</button>
				<div x-show="open || navQ.trim() !== ''" x-cloak class="ps-3">
					<a href="<?=base_url()?>expenses/view" data-label="<?php echo strtolower($this->lang->line('expenses')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('expenses'); ?></a>
					<?php if ($user_role < 3) { ?>
					<a href="<?=base_url()?>expenses/expense_category" data-label="<?php echo strtolower($this->lang->line('expenses_category')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('expenses_category'); ?></a>
					<?php } ?>
				</div>
			</div>
			<?php } ?>

			<?php if ($show_restaurant) { ?>
			<?php
                $openRestaurant = ($tk_c == 'restaurant');
            ?>
			<div data-group-label="<?php echo strtolower($this->lang->line('restaurant')); ?>"
			x-show="navGroupHit($el)"
			x-data="{ open: <?php echo $openRestaurant ? 'true' : 'false'; ?> }" class="mt-1">
				<button type="button" @click="open = !open" class="flex min-h-[44px] w-full items-center justify-between rounded-lg px-3 py-2 text-sm md:min-h-[40px] <?php echo $openRestaurant ? 'font-medium text-white' : 'font-medium text-gray-300 hover:bg-white/10 hover:text-white'; ?>">
					<span><?php echo $this->lang->line('restaurant'); ?></span>
					<svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
				</button>
				<div x-show="open || navQ.trim() !== ''" x-cloak class="ps-3">
					<a href="<?=base_url()?>restaurant/running_cost" data-label="<?php echo strtolower($this->lang->line('running_cost')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('running_cost'); ?></a>
					<a href="<?=base_url()?>restaurant/report" data-label="<?php echo strtolower($this->lang->line('running_cost_report')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('running_cost_report'); ?></a>
				</div>
			</div>
			<?php } ?>

			<?php if ($show_inventory) { ?>
			<?php
                $openInventory = ($tk_c == 'inventory');
            ?>			<div data-group-label="<?php echo strtolower($this->lang->line('inventory')); ?>"
			x-show="navGroupHit($el)"
			x-data="{ open: <?php echo $openInventory ? 'true' : 'false'; ?> }" class="mt-1">
				<button type="button" @click="open = !open" class="flex min-h-[44px] w-full items-center justify-between rounded-lg px-3 py-2 text-sm md:min-h-[40px] <?php echo $openInventory ? 'font-medium text-white' : 'font-medium text-gray-300 hover:bg-white/10 hover:text-white'; ?>">
					<span><?php echo $this->lang->line('stock'); ?></span>
					<svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
				</button>
				<div x-show="open || navQ.trim() !== ''" x-cloak class="ps-3">
					<a href="<?=base_url()?>inventory/view" data-label="<?php echo strtolower($this->lang->line('inventory')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('inventory'); ?></a>
					<a href="<?=base_url()?>inventory/searchInventory" data-label="<?php echo strtolower($this->lang->line('search_product')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('search_product'); ?></a>
				</div>
			</div>
			<?php } ?>

			<?php if ($show_stock_take) { ?>
			<a href="<?=base_url()?>stock_take" data-label="<?php echo strtolower($this->lang->line('stock_take')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-2 text-sm md:min-h-[40px] <?php echo ($tk_c == 'stock_take') ? 'bg-accent font-semibold text-white' : 'font-medium text-gray-300 hover:bg-white/10 hover:text-white'; ?>">
				<?php echo $this->lang->line('stock_take'); ?>
			</a>
			<?php } ?>

                    <?php // The shop's own bill: plan, period, invoices, proof of payment. ?>
                    <?php if ((int) $user_role <= 3) { ?>
                    <a href="<?=base_url()?>subscription" data-label="<?php echo strtolower($this->lang->line('subscription')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-2 text-sm md:min-h-[40px] <?php echo ($tk_c == 'subscription') ? 'bg-accent font-semibold text-white' : 'font-medium text-gray-300 hover:bg-white/10 hover:text-white'; ?>">
                            <?php echo $this->lang->line('subscription'); ?>
                    </a>
                    <?php } ?>

			<?php if ($show_products) { ?>
			<?php
                $openProducts = ($tk_c == 'products');
            ?>
			<div data-group-label="<?php echo strtolower($this->lang->line('products')); ?>"
			x-show="navGroupHit($el)"
			x-data="{ open: <?php echo $openProducts ? 'true' : 'false'; ?> }" class="mt-1">
				<button type="button" @click="open = !open" class="flex min-h-[44px] w-full items-center justify-between rounded-lg px-3 py-2 text-sm md:min-h-[40px] <?php echo $openProducts ? 'font-medium text-white' : 'font-medium text-gray-300 hover:bg-white/10 hover:text-white'; ?>">
					<span><?php echo $this->lang->line('products'); ?></span>
					<svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
				</button>
				<div x-show="open || navQ.trim() !== ''" x-cloak class="ps-3">
					<a href="<?=base_url()?>products/list_products" data-label="<?php echo strtolower($this->lang->line('list_products')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('list_products'); ?></a>
					<?php if ($user_role < 3) { ?>
					<a href="<?=base_url()?>products/product_category" data-label="<?php echo strtolower($this->lang->line('product_category')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('product_category'); ?></a>
					<?php } ?>
					<?php if ($show_collection) { ?>
					<a href="<?=base_url()?>products/sets" data-label="<?php echo strtolower($this->lang->line('collection_sets')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('collection_sets'); ?></a>
					<?php } ?>
				</div>
			</div>
			<?php } ?>

			<?php if ($show_suppliers) { ?>
			<a href="<?=base_url()?>setting/suppliers" data-label="<?php echo strtolower($this->lang->line('suppliers')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-2 text-sm md:min-h-[40px] <?php echo $on_suppliers ? 'bg-accent font-semibold text-white' : 'font-medium text-gray-300 hover:bg-white/10 hover:text-white'; ?>">
				<?php echo $this->lang->line('suppliers'); ?>
			</a>
			<?php } ?>

			<?php if ($show_purchase) { ?>
			<?php
                $openPo = ($tk_c == 'purchase_order');
            ?>
			<div data-group-label="<?php echo strtolower($this->lang->line('purchase_order')); ?>"
			x-show="navGroupHit($el)"
			x-data="{ open: <?php echo $openPo ? 'true' : 'false'; ?> }" class="mt-1">
				<button type="button" @click="open = !open" class="flex min-h-[44px] w-full items-center justify-between rounded-lg px-3 py-2 text-sm md:min-h-[40px] <?php echo $openPo ? 'font-medium text-white' : 'font-medium text-gray-300 hover:bg-white/10 hover:text-white'; ?>">
					<span><?php echo $this->lang->line('purchase_order'); ?></span>
					<svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
				</button>
				<div x-show="open || navQ.trim() !== ''" x-cloak class="ps-3">
					<a href="<?=base_url()?>purchase_order/po_view" data-label="<?php echo strtolower($this->lang->line('purchase_order')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('purchase_order'); ?></a>
					<?php if ($show_return_po) { ?>
					<a href="<?=base_url()?>purchase_order/return_po_view" data-label="<?php echo strtolower($this->lang->line('return_purchase_order')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('return_purchase_order'); ?></a>
					<?php } ?>
					<a href="<?=base_url()?>purchase_order/report" data-label="<?php echo strtolower($this->lang->line('purchase_order_report')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('purchase_order_report'); ?></a>
					<a href="<?=base_url()?>purchase_order/product_report" data-label="<?php echo strtolower($this->lang->line('purchase_product_report')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('purchase_product_report'); ?></a>
				</div>
			</div>
			<?php } ?>

			<?php if ($show_setting) { ?>
			<?php
                $openSetting = ($tk_c == 'setting' && !$on_suppliers);
            ?>
			<div data-group-label="<?php echo strtolower($this->lang->line('setting')); ?>"
			x-show="navGroupHit($el)"
			x-data="{ open: <?php echo $openSetting ? 'true' : 'false'; ?> }" class="mt-1">
				<button type="button" @click="open = !open" class="flex min-h-[44px] w-full items-center justify-between rounded-lg px-3 py-2 text-sm md:min-h-[40px] <?php echo $openSetting ? 'font-medium text-white' : 'font-medium text-gray-300 hover:bg-white/10 hover:text-white'; ?>">
					<span><?php echo $this->lang->line('setting'); ?></span>
					<svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
				</button>
				<div x-show="open || navQ.trim() !== ''" x-cloak class="ps-3">
					<?php if ($show_outlets) { ?>
					<a href="<?=base_url()?>setting/outlets" data-label="<?php echo strtolower($this->lang->line('outlets')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('outlets'); ?></a>
					<?php } ?>
					<?php if ($show_users) { ?>
					<a href="<?=base_url()?>setting/users" data-label="<?php echo strtolower($this->lang->line('users')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('users'); ?></a>
					<?php } ?>
					<?php if ($show_business) { ?>
					<a href="<?=base_url()?>setting/business_profile" data-label="<?php echo strtolower($this->lang->line('business_profile')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('business_profile'); ?></a>
					<?php } ?>
					<?php if ($show_pay_methods) { ?>
					<a href="<?=base_url()?>setting/payment_methods" data-label="<?php echo strtolower($this->lang->line('payment_methods')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('payment_methods'); ?></a>
					<?php } ?>
					<?php if ($show_roles_menu) { ?>
					<a href="<?=base_url()?>setting/roles" data-label="<?php echo strtolower($this->lang->line('roles')); ?>" x-show="navMatches($el.dataset.label) || navGroupLabelHit($el)" class="flex min-h-[44px] items-center rounded-lg px-3 py-1.5 text-sm md:min-h-[40px] text-gray-300 hover:text-white"><?php echo $this->lang->line('roles'); ?></a>
					<?php } ?>
				</div>
			</div>
			<?php } ?>
					<p x-show="!navAnyHit" x-cloak class="px-3 py-6 text-center text-xs text-gray-400"><?php echo $this->lang->line('no_match_found'); ?></p>
		</nav>
		<div class="shrink-0 border-t border-white/10 px-3 py-3">
			<div class="flex items-center gap-2.5">
				<span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-white/10 text-xs font-bold uppercase text-gray-200 ring-1 ring-white/15" aria-hidden="true"><?php echo strtoupper(mb_substr($login_name !== '' ? $login_name : $user_em, 0, 1)); ?></span>
				<span class="min-w-0 flex-1">
					<span class="block truncate text-sm font-semibold leading-tight text-white"><?php echo $login_name; ?></span>
					<span class="block truncate text-xs leading-tight text-gray-400"><?php echo $user_em; ?></span>
				</span>
			</div>
		</div>

	</aside>

	<!-- Main column -->
	<div class="lg:ps-64">
		<header class="sticky top-0 z-20 flex h-16 items-center justify-between border-b border-gray-200 bg-white px-4 md:px-6">
			<button type="button" @click="sidebarOpen = true" class="rounded p-1 text-gray-600 hover:bg-gray-100 lg:hidden">
				<svg xmlns="http://www.w3.org/2000/svg" class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
			</button>

			<div class="ms-auto flex items-center gap-3">
				<?php if ($tk_c !== 'help') { ?>
				<!-- Help: opens the manual page for the screen the user is on.
				     help_slug_for() reads the SAME manual files (their `route:` front
				     matter), so a new screen needs no code here — only a page. When a
				     screen has no page yet the icon lands on the manual front page,
				     never on a dead link. Hidden on the manual itself. -->
				<a href="<?php echo help_url(help_slug_for($tk_c, $tk_m), array('from' => $help_from)); ?>"
					title="<?php echo $this->lang->line('help_for_this_page'); ?>"
					class="rounded-lg p-1.5 text-gray-600 hover:bg-gray-100">
					<svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
				</a>
				<?php } ?>

				<!-- Notifications bell -->
				<div x-data="notifBell()" x-init="init()" class="relative">
					<button type="button" @click="toggle()" class="relative rounded-lg p-1.5 text-gray-600 hover:bg-gray-100">
						<svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
						<span x-show="unread > 0" x-cloak class="absolute -top-1 -end-1 inline-flex h-4 min-w-4 items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-bold text-white" x-text="unread"></span>
					</button>
					<div x-show="open" x-cloak @click.outside="open = false" class="fixed inset-x-3 top-20 z-30 mx-auto max-w-sm rounded-lg border border-gray-200 bg-white shadow-lg md:absolute md:inset-x-auto md:top-auto md:end-0 md:mx-0 md:mt-2 md:w-80 md:max-w-none">
						<div class="flex items-center justify-between border-b border-gray-100 px-4 py-2">
							<span class="text-sm font-semibold text-gray-900"><?php echo $this->lang->line('notifications'); ?></span>
							<button type="button" @click="markAll()" class="text-xs font-medium text-accent hover:text-accent-dark"><?php echo $this->lang->line('mark_all_read'); ?></button>
						</div>
						<ul class="max-h-80 divide-y divide-gray-100 overflow-y-auto">
							<template x-for="n in items" :key="n.id">
								<li class="flex gap-2 px-4 py-2.5 text-sm" :class="n.is_read ? 'opacity-60' : ''">
									<span class="mt-1.5 h-2 w-2 flex-shrink-0 rounded-full" :class="n.is_read ? 'bg-gray-300' : 'bg-blue-500'"></span>
									<div class="min-w-0 flex-1">
										<a :href="n.link || '#'" @click="read(n)" class="block">
											<p class="font-medium text-gray-900" x-text="n.title"></p>
											<p class="text-xs text-gray-500" x-text="n.message"></p>
											<p class="mt-0.5 text-[10px] text-gray-400" x-text="n.created_datetime"></p>
										</a>
									</div>
								</li>
							</template>
							<li x-show="items.length === 0" class="px-4 py-6 text-center text-sm text-gray-400"><?php echo $this->lang->line('no_records'); ?></li>
						</ul>
						<div class="border-t border-gray-100 p-2 text-center">
							<a href="<?=base_url()?>notification" class="text-xs font-medium text-accent hover:text-accent-dark"><?php echo $this->lang->line('view_all'); ?></a>
						</div>
					</div>
				</div>

				<!-- Language toggle -->
				<div x-data="{ open: false }" class="relative">
					<button type="button" @click="open = !open" class="rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50">
						<?php echo strtoupper($site_lang); ?>
					</button>
					<div x-show="open" x-cloak @click.outside="open = false" class="absolute end-0 z-30 mt-1 w-32 rounded-lg border border-gray-200 bg-white py-1 shadow-lg">
						<a href="<?=base_url()?>langSwitch/switchLanguage/english" class="block px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-100">English</a>
						<a href="<?=base_url()?>langSwitch/switchLanguage/french" class="block px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-100">Français</a>
						<a href="<?=base_url()?>langSwitch/switchLanguage/arabic" class="block px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-100">العربية</a>
					</div>
				</div>

				<!-- User menu -->
				<div x-data="{ open: false }" class="relative">
					<button type="button" @click="open = !open" class="flex items-center gap-2 text-sm text-gray-700 hover:text-gray-900">
						<span><?php echo $login_name; ?></span>
						<svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
					</button>
					<div x-show="open" x-cloak @click.outside="open = false" class="absolute end-0 z-30 mt-1 w-40 rounded-lg border border-gray-200 bg-white py-1 shadow-lg">
						<a href="<?=base_url()?>auth/logout" class="block px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-100"><?php echo $this->lang->line('logout'); ?></a>
					</div>
				</div>
			</div>
		</header>

		<script>
			function notifBell() {
				return {
					open: false,
					unread: 0,
					lastUnread: 0,
					items: [],
					init() {
						this.refresh();
						this.requestPermission();
						setInterval(() => this.poll(), 30000);
					},
					requestPermission() {
						if (!('Notification' in window)) { return; }
						if (Notification.permission === 'default') {
							try { Notification.requestPermission(); } catch (e) {}
						}
					},
					async refresh() {
						try {
							const res = await fetch('<?=base_url()?>notification/unread_count', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
							const d = await res.json();
							if (d.success) {
								this.unread = d.data.unread || 0;
								this.lastUnread = this.unread;
								if (d.data.compiled) { this.notifyLatest(); }
							}
						} catch (e) {}
					},
					async poll() {
						try {
							const res = await fetch('<?=base_url()?>notification/unread_count', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
							const d = await res.json();
							if (d.success) {
								const count = d.data.unread || 0;
								if (count > this.lastUnread || d.data.compiled) { this.notifyLatest(); }
								this.lastUnread = count;
								this.unread = count;
							}
						} catch (e) {}
					},
					async notifyLatest() {
						if (!('Notification' in window) || Notification.permission !== 'granted') { return; }
						try {
							const res = await fetch('<?=base_url()?>notification/feed', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
							const d = await res.json();
							if (d.success && d.data.notifications.length) {
								const n = d.data.notifications[0];
								new Notification(n.title, { body: n.message || '', tag: 'pos-' + n.id });
							}
						} catch (e) {}
					},
					async toggle() {
						this.open = !this.open;
						if (this.open) { await this.load(); }
					},
					async load() {
						try {
							const res = await fetch('<?=base_url()?>notification/feed', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
							const d = await res.json();
							if (d.success) { this.items = d.data.notifications || []; this.unread = d.data.unread || 0; }
						} catch (e) {}
					},
					async read(n) {
						if (!n.is_read) {
							try { await fetch('<?=base_url()?>notification/mark_read/' + n.id, { headers: { 'X-Requested-With': 'XMLHttpRequest' } }); } catch (e) {}
							this.unread = Math.max(0, this.unread - 1);
							n.is_read = 1;
						}
					},
					async markAll() {
						try {
							await fetch('<?=base_url()?>notification/mark_all_read', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
							this.unread = 0;
							this.items.forEach(function (n) { n.is_read = 1; });
						} catch (e) {}
					}
				};
			}
		</script>

		<main class="p-3 md:p-4">
			<?php
                // The shop's account is read-only: say WHY, not just that writes
                // failed. The reason comes from the registry (SP_TENANT_REASON),
                // published by TenantBoot and refreshed on every request.
                if (defined('SP_TENANT_STATUS') && SP_TENANT_STATUS === 'suspended') {
                    $sp_reason = defined('SP_TENANT_REASON') ? trim((string) SP_TENANT_REASON) : '';
                    ?>
                        <div class="mb-3 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3">
                                <div class="min-w-0">
                                        <p class="text-sm font-semibold text-red-800"><?php echo $this->lang->line('account_read_only'); ?></p>
                                        <p class="mt-0.5 text-[12px] leading-5 text-red-700">
                                                <?php echo $sp_reason !== '' ? htmlspecialchars($sp_reason, ENT_QUOTES, 'UTF-8') : $this->lang->line('read_only_reason'); ?>
                                        </p>
                                </div>
                                <?php if ((int) $user_role <= 3) { ?>
                                <a href="<?=base_url()?>subscription" class="shrink-0 rounded-lg bg-red-700 px-3 py-2 text-[12px] font-semibold text-white hover:bg-red-800">
                                        <?php echo $this->lang->line('billing_and_plan'); ?>
                                </a>
                                <?php } ?>
                        </div>
                        <?php } ?>
			<?php
                // Flash messages set by the non-AJAX controllers (redirect + flashdata).
                // Displayed here once so every page shows them; AJAX flows use Kyahi.alert().
                $flash_alert = $this->session->flashdata('alert_msg');
                if (!empty($flash_alert) && is_array($flash_alert)) {
                    $flash_type = isset($flash_alert[0]) ? (string) $flash_alert[0] : 'success';
                    $flash_text = isset($flash_alert[2]) ? (string) $flash_alert[2] : (isset($flash_alert[1]) ? (string) $flash_alert[1] : '');
                    $flash_ok = in_array($flash_type, array('success'), true);
                    ?>
			<?php if ($flash_text !== '') { ?>
			<div x-data="{ show: true }" x-show="show" x-cloak
				class="mb-3 flex items-start justify-between gap-3 rounded-lg border px-4 py-3 text-sm <?php echo $flash_ok ? 'border-green-200 bg-green-50 text-green-800' : 'border-red-200 bg-red-50 text-red-800'; ?>">
				<p class="font-medium"><?php echo htmlspecialchars($flash_text); ?></p>
				<button type="button" @click="show = false" class="text-gray-400 hover:text-gray-600" aria-label="Close">&times;</button>
			</div>
			<?php } ?>
			<?php } ?>
