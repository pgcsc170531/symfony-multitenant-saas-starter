<?php
    require_once 'includes/tailwind_header.php';
    require_once 'includes/alert.php';

    $custDtaData = $this->Constant_model->getDataOneColumn('customers', 'id', $cust_id);

    if (count($custDtaData) == 0) {
        redirect(base_url());
    }

    $fullname = $custDtaData[0]->fullname;

    $active_tab = in_array($active_tab, array('sales', 'ledger', 'payments')) ? $active_tab : 'sales';
    // Editing or reversing a receipt is a super-admin action; everyone else can
    // still see the payment and print its receipt.
    $can_manage = ((string) $this->session->userdata('user_role') === '1');

    // Outstanding balance computed once server-side (cheap aggregate).
    $finalBalance = $this->Debit_model->customer_outstanding($cust_id);

    // Per-page size used by the AJAX endpoints.
    $paginationData = $this->Constant_model->getDataOneColumn('site_setting', 'id', '1');
    $per_page = (int) $paginationData[0]->pagination;
    if ($per_page <= 0) { $per_page = 10; }

    // ---- Language strings ----
    $lang_view_history = $this->lang->line('view_history_customer');
    $lang_date_time    = $this->lang->line('date_time');
    $lang_description  = $this->lang->line('description');
    $lang_debit        = $this->lang->line('debit');
    $lang_credit       = $this->lang->line('credit');
    $lang_outstanding  = $this->lang->line('outstanding_balance');
    $lang_deposit      = $this->lang->line('deposit');
    $lang_balance      = $this->lang->line('balance');
    $lang_account_balance = $this->lang->line('account_balance');
    $lang_outstanding_amount_due = $this->lang->line('outstanding_amount_due');
    $lang_deposit_credit_note = $this->lang->line('deposit_credit_note');
    $lang_sales        = $this->lang->line('sales');
    $lang_ledger       = $this->lang->line('ledger');
    $lang_payments     = $this->lang->line('payments');
    $lang_received_by  = $this->lang->line('received_by');
    $lang_payment_method = $this->lang->line('payment_method');
    $lang_amount       = $this->lang->line('amount');
    $lang_action       = $this->lang->line('action');
    $lang_receipt      = $this->lang->line('receipt');
    $lang_edit         = $this->lang->line('edit');
    $lang_delete       = $this->lang->line('delete');
    $lang_total        = $this->lang->line('total');
    $lang_no_match_found = $this->lang->line('no_match_found');
    $lang_back         = $this->lang->line('back');
    $lang_sale_id      = $this->lang->line('sale_id');
    $lang_type         = $this->lang->line('type');
    $lang_products     = $this->lang->line('products');
    $lang_quantity     = $this->lang->line('quantity');
    $lang_total_quantity = $this->lang->line('total_quantity');
    $lang_sub_total    = $this->lang->line('sub_total');
    $lang_paid_amt     = $this->lang->line('paid_amt');
    $lang_unpaid       = $this->lang->line('unpaid_amount');
    $lang_edit_payment = $this->lang->line('edit_payment');
    $lang_note         = $this->lang->line('note');
    $lang_save         = $this->lang->line('save');
    $lang_cancel       = $this->lang->line('cancel');
    $lang_page         = $this->lang->line('page');
    $lang_please_wait  = $this->lang->line('please_wait');
?>
<script>
	const ACCT_BASE = '<?php echo base_url(); ?>';
	const ACCT_CURRENCY = '<?php echo $currency; ?>';
	const ACCT_CUST_ID = '<?php echo $cust_id; ?>';
	const ACCT_CAN_MANAGE = <?php echo $can_manage ? 'true' : 'false'; ?>;
	const ACCT_NO_MATCH = '<?php echo addslashes($lang_no_match_found); ?>';
	const ACCT_TOTAL = '<?php echo addslashes($lang_total); ?>';
	const ACCT_RECEIPT = '<?php echo addslashes($lang_receipt); ?>';
	const ACCT_EDIT = '<?php echo addslashes($lang_edit); ?>';
	const ACCT_DELETE = '<?php echo addslashes($lang_delete); ?>';
	const ACCT_LOADING = '<?php echo addslashes($lang_please_wait); ?>';
	const ACCT_PAGE = '<?php echo addslashes($lang_page); ?>';

	function acctEsc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}
	function acctMoney(n) {
		return ACCT_CURRENCY + ' ' + Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
	}
	function acctEmpty(n) {
		return '<tr><td colspan="' + n + '" class="px-4 py-6 text-center text-gray-400">' + acctEsc(ACCT_NO_MATCH) + '</td></tr>';
	}
	function acctRenderSales(d) {
		const rows = d.rows || [];
		if (!rows.length) { return acctEmpty(9); }
		let html = '';
		rows.forEach(function (o) {
			const isSale = o.type === 'sale';
			const link = isSale
				? ACCT_BASE + 'pos/view_invoice?id=' + o.id
				: ACCT_BASE + 'returnorder/printReturn?return_id=' + o.id;
			const first = (o.items && o.items.length) ? o.items[0] : null;
			html += '<tr>' +
				'<td class="px-4 py-3"><a href="' + acctEsc(link) + '" target="_blank" class="cursor-pointer font-medium text-accent hover:text-accent-dark">' + acctEsc(o.id) + '</a></td>' +
				'<td class="px-4 py-3 font-medium text-gray-900">' + (isSale ? 'Sale' : 'Return') + '</td>' +
				'<td class="px-4 py-3 text-gray-600">' + acctEsc(o.datetime) + '</td>' +
				'<td class="px-4 py-3 text-gray-900">' + (first ? acctEsc(first.name + ' [' + first.code + ']') : '') + '</td>' +
				'<td class="px-4 py-3 text-gray-600">' + (first ? acctEsc(first.qty) : '') + '</td>' +
				'<td class="px-4 py-3 text-gray-600">' + acctEsc(o.total_items) + '</td>' +
				'<td class="px-4 py-3 text-right text-gray-900">' + acctMoney(o.subtotal) + '</td>' +
				'<td class="px-4 py-3 text-right text-gray-900">' + (isSale ? acctMoney(o.paid) : acctMoney(0)) + '</td>' +
				'<td class="px-4 py-3 text-right text-gray-900">' + acctMoney(o.unpaid) + '</td>' +
				'</tr>';
			if (o.items && o.items.length > 1) {
				for (let i = 1; i < o.items.length; i++) {
					const it = o.items[i];
					html += '<tr>' +
						'<td class="px-4 py-3"></td><td class="px-4 py-3"></td><td class="px-4 py-3"></td>' +
						'<td class="px-4 py-3 text-gray-900">' + acctEsc(it.name + ' [' + it.code + ']') + '</td>' +
						'<td class="px-4 py-3 text-gray-600">' + acctEsc(it.qty) + '</td>' +
						'<td class="px-4 py-3"></td><td class="px-4 py-3"></td><td class="px-4 py-3"></td><td class="px-4 py-3"></td>' +
						'</tr>';
				}
			}
		});
		const t = d.totals || {};
		html += '<tr>' +
			'<td colspan="6" class="px-4 py-3 text-right font-semibold text-gray-700">' + acctEsc(ACCT_TOTAL) + '</td>' +
			'<td class="px-4 py-3 text-right font-bold text-gray-900">' + acctMoney(t.subtotal) + '</td>' +
			'<td class="px-4 py-3 text-right font-bold text-gray-900">' + acctMoney(t.paid) + '</td>' +
			'<td class="px-4 py-3 text-right font-bold text-gray-900">' + acctMoney((t.grandtotal || 0) - (t.paid || 0)) + '</td>' +
			'</tr>';
		return html;
	}
	function acctRenderLedger(d) {
		const rows = d.rows || [];
		if (!rows.length) { return acctEmpty(5); }
		let html = '';
		rows.forEach(function (r) {
			const isDebit = r.type === 'debit';
			const desc = r.link
				? '<a href="' + acctEsc(r.link) + '" class="cursor-pointer text-gray-900 hover:text-gray-600">' + acctEsc(r.desc) + '</a>'
				: acctEsc(r.desc);
			html += '<tr>' +
				'<td class="px-4 py-3 text-gray-600">' + acctEsc(r.datetime) + '</td>' +
				'<td class="px-4 py-3 text-gray-900">' + desc + '</td>' +
				'<td class="px-4 py-3 text-right text-red-600">' + (isDebit ? acctMoney(r.amount) : '') + '</td>' +
				'<td class="px-4 py-3 text-right text-green-600">' + (!isDebit ? acctMoney(r.amount) : '') + '</td>' +
				'<td class="px-4 py-3 text-right font-medium ' + (Number(r.balance) < 0 ? 'text-green-700' : (Number(r.balance) > 0 ? 'text-red-600' : 'text-gray-900')) + '">' + acctMoney(r.balance) + '</td>' +
				'</tr>';
		});
		return html;
	}
	function acctRenderPayments(d) {
		const rows = d.rows || [];
		if (!rows.length) { return acctEmpty(5); }
		let html = '';
		rows.forEach(function (p) {
			let actions = '';
			if (p.type === 'ledger') {
				actions += '<a href="' + ACCT_BASE + 'debit/print_receipt?id=' + acctEsc(p.id) + '" class="cursor-pointer font-medium text-accent hover:text-accent-dark">' + acctEsc(ACCT_RECEIPT) + '</a>';
				if (ACCT_CAN_MANAGE) {
					actions += '<button type="button" data-action="edit" data-id="' + acctEsc(p.id) + '" data-amount="' + Number(p.amount || 0).toFixed(2) + '" data-method="' + acctEsc(p.method_id || '') + '" data-note="' + acctEsc(p.note || '') + '" class="cursor-pointer font-medium text-gray-700 hover:text-gray-900 ml-3">' + acctEsc(ACCT_EDIT) + '</button>';
					actions += '<button type="button" data-action="delete" data-id="' + acctEsc(p.id) + '" class="cursor-pointer font-medium text-red-600 hover:text-red-800 ml-3">' + acctEsc(ACCT_DELETE) + '</button>';
				}
			} else {
				actions = '<span class="text-xs text-gray-400">—</span>';
			}
			html += '<tr>' +
				'<td class="px-4 py-3 text-gray-600">' + acctEsc(p.datetime) + '</td>' +
				'<td class="px-4 py-3 text-gray-600">' + acctEsc(p.received_by) + '</td>' +
				'<td class="px-4 py-3 text-gray-600">' + (p.method ? acctEsc(p.method) : '—') + '</td>' +
				'<td class="px-4 py-3 text-right font-medium ' + (Number(p.amount) < 0 ? 'text-red-600' : 'text-green-700') + '">' + acctMoney(p.amount) + '</td>' +
				'<td class="px-4 py-3 text-right whitespace-nowrap">' + actions + '</td>' +
				'</tr>';
		});
		html += '<tr>' +
			'<td class="px-4 py-3"></td>' +
			'<td colspan="2" class="px-4 py-3 text-right font-semibold text-gray-700">' + acctEsc(ACCT_TOTAL) + '</td>' +
			'<td class="px-4 py-3 text-right font-bold text-gray-900">' + acctMoney(d.total) + '</td>' +
			'<td class="px-4 py-3"></td>' +
			'</tr>';
		return html;
	}
	const ACCT_RENDER = { sales: acctRenderSales, ledger: acctRenderLedger, payments: acctRenderPayments };
</script>

<div class="w-full" x-data="{
		tab: '<?php echo $active_tab; ?>',
		sales: { html: '', page: 1, pages: 1, loading: false, loaded: false },
		ledger: { html: '', page: 1, pages: 1, loading: false, loaded: false },
		payments: { html: '', page: 1, pages: 1, loading: false, loaded: false },
		editOpen: false,
		editId: null,
		editAmount: '',
		editMethod: '',
		editNote: '',
		init() { this.selectTab(this.tab); },
		selectTab(name) {
			this.tab = name;
			if (!this[name].loaded) { this.loadTab(name); }
		},
		async loadTab(name) {
			const st = this[name];
			if (st.loading) { return; }
			st.loading = true;
			st.html = '<tr><td colspan=\'9\' class=\'px-4 py-6 text-center text-gray-400\'>' + acctEsc(ACCT_LOADING) + '</td></tr>';
			try {
				const res = await Kyahi.postJSON(ACCT_BASE + 'customers/history_' + name + '_ajax', { cust_id: ACCT_CUST_ID, page: st.page });
				if (res.success) {
					st.html = ACCT_RENDER[name](res.data);
					st.page = res.data.pagination.page;
					st.pages = res.data.pagination.pages;
				} else {
					st.html = acctEmpty(9);
				}
			} catch (e) {
				st.html = acctEmpty(9);
			}
			st.loading = false;
			st.loaded = true;
		},
		async pageTab(name, dir) {
			const st = this[name];
			const target = st.page + dir;
			if (target < 1 || target > st.pages) { return; }
			st.page = target;
			await this.loadTab(name);
		},
		onPaymentsClick(e) {
			const el = e.target.closest('[data-action]');
			if (!el) { return; }
			const action = el.getAttribute('data-action');
			const id = el.getAttribute('data-id');
			if (action === 'edit') {
				this.openEdit(id, el.getAttribute('data-amount'), el.getAttribute('data-method'), el.getAttribute('data-note'));
			} else if (action === 'delete') {
				this.deletePayment(id);
			}
		},
		openEdit(id, amount, methodId, note) {
			this.editId = id;
			this.editAmount = amount;
			this.editMethod = methodId || '';
			this.editNote = note || '';
			this.editOpen = true;
		},
		async saveEdit() {
			try {
				const res = await Kyahi.postJSON('<?=base_url()?>debit/update_ledger_payment', { id: this.editId, amount: this.editAmount, payment_method_id: this.editMethod, note: this.editNote });
				if (res.success) {
					Kyahi.alert('success', res.message);
					window.location.href = ACCT_BASE + 'customers/customer_history?cust_id=' + ACCT_CUST_ID + '&tab=payments';
				} else {
					Kyahi.alert('error', res.message);
				}
			} catch (e) { Kyahi.netError(e); }
		},
		async deletePayment(id) {
			if (!confirm('<?php echo addslashes($lang_delete); ?>?')) { return; }
			try {
				const res = await Kyahi.postJSON('<?=base_url()?>debit/soft_delete_ledger_payment', { id: id });
				if (res.success) {
					Kyahi.alert('success', res.message);
					window.location.href = ACCT_BASE + 'customers/customer_history?cust_id=' + ACCT_CUST_ID + '&tab=payments';
				} else {
					Kyahi.alert('error', res.message);
				}
			} catch (e) { Kyahi.netError(e); }
		}
	}" x-init="init()">

	<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
		<h1 class="text-2xl font-semibold text-gray-900"><?php echo $lang_view_history; ?> : <?php echo $fullname; ?></h1>
		<a href="<?=base_url()?>customers/view" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_back; ?></a>
	</div>

	<div class="mb-5 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
		<div class="text-sm text-gray-500"><?php echo $lang_account_balance; ?></div>
		<div class="text-2xl font-semibold <?php echo $finalBalance < 0 ? 'text-green-700' : ($finalBalance > 0 ? 'text-amber-700' : 'text-gray-900'); ?>"><?php echo $currency; ?> <?php echo number_format((float) $finalBalance, 2); ?></div>
		<?php if ($finalBalance != 0) { ?>
		<div class="mt-1 text-xs font-medium <?php echo $finalBalance < 0 ? 'text-green-600' : 'text-amber-600'; ?>">
			<?php echo $finalBalance < 0 ? $lang_deposit_credit_note : $lang_outstanding_amount_due; ?>
		</div>
		<?php } ?>
	</div>

	<div class="mb-5 flex gap-1 rounded-lg bg-gray-100 p-1 text-sm font-medium">
		<button type="button" @click="selectTab('sales')" :class="tab==='sales' ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-600'" class="flex-1 rounded-md px-4 py-2"><?php echo $lang_sales; ?></button>
		<button type="button" @click="selectTab('ledger')" :class="tab==='ledger' ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-600'" class="flex-1 rounded-md px-4 py-2"><?php echo $lang_ledger; ?></button>
		<button type="button" @click="selectTab('payments')" :class="tab==='payments' ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-600'" class="flex-1 rounded-md px-4 py-2"><?php echo $lang_payments; ?></button>
	</div>

	<!-- Ledger tab -->
	<div x-show="tab==='ledger'" x-cloak class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_date_time; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_description; ?></th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $lang_debit; ?></th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $lang_credit; ?></th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $lang_balance; ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100" x-html="ledger.html"></tbody>
			</table>
		</div>
		<div class="flex items-center justify-between border-t border-gray-100 px-4 py-3">
			<span class="text-sm text-gray-500" x-text="ACCT_PAGE + ' ' + ledger.page + ' / ' + ledger.pages"></span>
			<div class="flex gap-2">
				<button type="button" @click="pageTab('ledger', -1)" :disabled="ledger.page <= 1 || ledger.loading" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50 disabled:opacity-40">‹</button>
				<button type="button" @click="pageTab('ledger', 1)" :disabled="ledger.page >= ledger.pages || ledger.loading" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50 disabled:opacity-40">›</button>
			</div>
		</div>
		<div class="border-t border-gray-100 px-4 py-2 text-xs text-gray-500">
			<span class="font-medium text-green-700">■ <?php echo $lang_deposit; ?> (−)</span>
			&nbsp;&nbsp;
			<span class="font-medium text-red-600">■ <?php echo $lang_outstanding; ?> (+)</span>
		</div>
	</div>

	<!-- Payments tab -->
	<div x-show="tab==='payments'" x-cloak class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_date_time; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_received_by; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_payment_method; ?></th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $lang_amount; ?></th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $lang_action; ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100" x-html="payments.html" @click="onPaymentsClick($event)"></tbody>
			</table>
		</div>
		<div class="flex items-center justify-between border-t border-gray-100 px-4 py-3">
			<span class="text-sm text-gray-500" x-text="ACCT_PAGE + ' ' + payments.page + ' / ' + payments.pages"></span>
			<div class="flex gap-2">
				<button type="button" @click="pageTab('payments', -1)" :disabled="payments.page <= 1 || payments.loading" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50 disabled:opacity-40">‹</button>
				<button type="button" @click="pageTab('payments', 1)" :disabled="payments.page >= payments.pages || payments.loading" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50 disabled:opacity-40">›</button>
			</div>
		</div>
	</div>

	<!-- Sales tab -->
	<div x-show="tab==='sales'" x-cloak class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_sale_id; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_type; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_date_time; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_products; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_quantity; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_total_quantity; ?></th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $lang_sub_total; ?> (<?php echo $currency; ?>)</th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $lang_paid_amt; ?> (<?php echo $currency; ?>)</th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $lang_unpaid; ?> (<?php echo $currency; ?>)</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100" x-html="sales.html"></tbody>
			</table>
		</div>
		<div class="flex items-center justify-between border-t border-gray-100 px-4 py-3">
			<span class="text-sm text-gray-500" x-text="ACCT_PAGE + ' ' + sales.page + ' / ' + sales.pages"></span>
			<div class="flex gap-2">
				<button type="button" @click="pageTab('sales', -1)" :disabled="sales.page <= 1 || sales.loading" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50 disabled:opacity-40">‹</button>
				<button type="button" @click="pageTab('sales', 1)" :disabled="sales.page >= sales.pages || sales.loading" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50 disabled:opacity-40">›</button>
			</div>
		</div>
	</div>

	<!-- Edit payment modal -->
	<div x-show="editOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" @keydown.escape.window="editOpen=false">
		<div class="w-full max-w-md rounded-xl bg-white p-6 shadow-xl" @click.outside="editOpen=false">
			<h3 class="mb-4 text-lg font-semibold text-gray-900"><?php echo $lang_edit_payment; ?></h3>
			<div class="space-y-4">
				<div>
					<label class="mb-1 block text-sm text-gray-600"><?php echo $lang_amount; ?></label>
					<input type="number" step="0.01" min="0" x-model="editAmount" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
				</div>
				<div>
					<label class="mb-1 block text-sm text-gray-600"><?php echo $lang_payment_method; ?></label>
					<select x-model="editMethod" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
						<option value="">—</option>
						<?php foreach ($payment_methods as $pm) { ?>
						<option value="<?php echo $pm->id; ?>"><?php echo $pm->name; ?></option>
						<?php } ?>
					</select>
				</div>
				<div>
					<label class="mb-1 block text-sm text-gray-600"><?php echo $lang_note; ?></label>
					<input type="text" x-model="editNote" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
				</div>
			</div>
			<div class="mt-6 flex justify-end gap-2">
				<button type="button" @click="editOpen=false" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_cancel; ?></button>
				<button type="button" @click="saveEdit()" class="rounded-lg bg-accent px-4 py-2 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_save; ?></button>
			</div>
		</div>
	</div>
</div>

<?php
    require_once 'includes/tailwind_footer.php';
?>
