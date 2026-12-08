<?php
    require_once 'includes/tailwind_header.php';
?>

<div class="w-full" x-data="salesReport()" x-cloak>
	<div class="mb-6 text-center">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $setting_site_name; ?></h1>
		<h2 class="mt-1 text-lg font-semibold uppercase text-gray-500"><?php echo $lang_sales_report; ?></h2>
	</div>

	<!-- Filters -->
	<div class="mb-6 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
		<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_outlets; ?></label>
				<select x-model="outlet" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
					<?php if ($user_role == '1') { ?>
					<option value="-"><?php echo $lang_all_outlets; ?></option>
					<?php } ?>
					<?php
                        if ($user_role == '1') {
                            $outletData = $this->Constant_model->getDataAll('outlets', 'id', 'ASC');
                        } else {
                            $outletData = $this->Constant_model->getDataOneColumn('outlets', 'id', "$user_outlet");
                        }
                        foreach ($outletData as $o) { ?>
					<option value="<?php echo $o->id; ?>"><?php echo $o->name; ?></option>
					<?php } ?>
				</select>
			</div>

			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_sales_person; ?></label>
				<select x-model="user" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
					<option value="-"><?php echo $lang_all; ?></option>
					<?php
                        $userList = $this->Constant_model->getDataAll('users', 'fullname', 'ASC');
                        foreach ($userList as $u) { ?>
					<option value="<?php echo $u->id; ?>"><?php echo $u->fullname; ?></option>
					<?php } ?>
				</select>
			</div>

			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_paid_by; ?></label>
				<select x-model="paid" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
					<option value="-"><?php echo $lang_all; ?></option>
					<?php
                        $paymentData = $this->Constant_model->getDataAll('payment_method', 'name', 'ASC');
                        foreach ($paymentData as $p) { ?>
					<option value="<?php echo $p->id; ?>"><?php echo $p->name; ?></option>
					<?php } ?>
				</select>
			</div>

			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_start_date; ?></label>
				<input type="date" x-model="startDate" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>

			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_end_date; ?></label>
				<input type="date" x-model="endDate" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>

			<div class="flex items-end gap-2">
				<button type="button" @click="loadReport()" :disabled="loading"
					class="flex-1 rounded-lg bg-accent px-4 py-2.5 text-sm font-semibold text-white hover:bg-accent-dark disabled:opacity-70">
					<span class="inline-flex items-center justify-center gap-2">
						<svg x-show="loading" x-cloak class="h-4 w-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path></svg>
						<span><?php echo $lang_get_report; ?></span>
					</span>
				</button>
				<a :href="exportUrl()" target="_blank" rel="noopener"
					class="rounded-lg bg-green-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-green-500">
					<?php echo $lang_export_to_excel; ?>
				</a>
			</div>
		</div>

		<div class="mt-3 flex flex-wrap items-center gap-1.5 border-t border-gray-100 pt-3 text-xs">
			<span class="text-gray-500"><?php echo $this->lang->line('custom_range'); ?>:</span>
			<button type="button" @click="range('today')" class="rounded-md bg-gray-100 px-2.5 py-1 font-medium text-gray-700 hover:bg-gray-200"><?php echo $this->lang->line('today'); ?></button>
			<button type="button" @click="range('7')" class="rounded-md bg-gray-100 px-2.5 py-1 font-medium text-gray-700 hover:bg-gray-200"><?php echo $this->lang->line('last_7_days'); ?></button>
			<button type="button" @click="range('30')" class="rounded-md bg-gray-100 px-2.5 py-1 font-medium text-gray-700 hover:bg-gray-200"><?php echo $this->lang->line('last_30_days'); ?></button>
			<button type="button" @click="range('month')" class="rounded-md bg-gray-100 px-2.5 py-1 font-medium text-gray-700 hover:bg-gray-200"><?php echo $this->lang->line('this_month'); ?></button>
			<button type="button" @click="range('lastmonth')" class="rounded-md bg-gray-100 px-2.5 py-1 font-medium text-gray-700 hover:bg-gray-200"><?php echo $this->lang->line('last_month'); ?></button>
		</div>
	</div>

	<!-- Summary cards: payment buckets come from one server-side definition -->
	<template x-if="loaded">
		<div class="mb-3">
			<div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
				<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
					<div class="text-xs text-gray-500"><?php echo $lang_total; ?></div>
					<div class="mt-1 text-lg font-semibold text-gray-900" x-text="totals.total_amount"></div>
				</div>
				<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
					<div class="text-xs text-gray-500"><?php echo $lang_discount; ?></div>
					<div class="mt-1 text-lg font-semibold text-gray-900" x-text="totals.discount_total"></div>
				</div>
				<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
					<div class="text-xs text-gray-500"><?php echo $this->lang->line('returns'); ?></div>
					<div class="mt-1 text-lg font-semibold text-gray-900" x-text="totals.total_return"></div>
				</div>
				<div class="rounded-xl border border-amber-200 bg-amber-50 p-4 shadow-sm">
					<div class="text-xs font-medium text-amber-700"><?php echo $this->lang->line('debit_unpaid'); ?></div>
					<div class="mt-1 text-lg font-bold text-amber-800" x-text="totals.total_debit"></div>
				</div>
				<div class="rounded-xl border border-green-200 bg-green-50 p-4 shadow-sm">
					<div class="text-xs font-medium text-green-700"><?php echo $this->lang->line('paid_settled'); ?></div>
					<div class="mt-1 text-lg font-bold text-green-800" x-text="totals.total_paid"></div>
				</div>
			</div>

			<div class="mt-2 rounded-xl border border-gray-200 bg-white p-3 shadow-sm">
				<div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-gray-600">
					<span class="font-medium text-gray-500"><?php echo $this->lang->line('payment_mix'); ?>:</span>
					<span><?php echo $this->lang->line('cash'); ?> <strong class="text-gray-900" x-text="totals.total_cash"></strong></span>
					<span><?php echo $this->lang->line('transfer'); ?> <strong class="text-gray-900" x-text="totals.total_transfer"></strong></span>
					<span><?php echo $lang_pos; ?> <strong class="text-gray-900" x-text="totals.total_pos"></strong></span>
					<span><?php echo $this->lang->line('deposit_used'); ?> <strong class="text-gray-900" x-text="totals.total_deposit_used"></strong></span>
					<span x-show="totals.total_other && totals.total_other !== '0.00'"><?php echo $this->lang->line('other'); ?> <strong class="text-gray-900" x-text="totals.total_other"></strong></span>
					<span class="ms-auto rounded px-2 py-0.5 font-medium" :class="totals.reconciles == 1 ? 'bg-green-50 text-green-700' : 'bg-amber-50 text-amber-700'"
						x-text="totals.reconciles == 1 ? '<?php echo $this->lang->line('reconciles_with_sales'); ?>' : '<?php echo $this->lang->line('does_not_reconcile'); ?>'"></span>
				</div>
				<div class="mt-1 text-[11px] text-gray-400">
					<?php echo $this->lang->line('sales_report_scope_note'); ?>
					<a href="<?=base_url()?>debit/deposit_today" class="underline hover:text-gray-600"><?php echo $this->lang->line('deposit_list'); ?></a>
				</div>
			</div>
		</div>
	</template>

	<!-- Results table -->
	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_date; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_sale_id; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600">Customer</th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_payment_methods; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600">Sale Total (<?php echo $site_currency; ?>)</th>
						<th class="px-4 py-3 font-medium text-gray-600">Discount (<?php echo $site_currency; ?>)</th>
						<th class="px-4 py-3 font-medium text-gray-600">Sale Person</th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo ($user_role == '1') ? $lang_action : $lang_print; ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<template x-if="loaded && rows.length > 0">
						<template x-for="r in rows" :key="r.sale_id + '-' + r.date">
							<tr>
								<td class="px-4 py-3 text-gray-900" x-text="r.date"></td>
								<td class="px-4 py-3 text-gray-900" x-text="r.sale_id"></td>
								<td class="px-4 py-3 text-gray-900">
									<span x-text="r.customer"></span>
									<span x-show="r.mobile" class="block text-xs text-gray-500" x-text="r.mobile"></span>
								</td>
								<td class="px-4 py-3 text-gray-900" x-text="r.payment"></td>
								<td class="px-4 py-3 text-gray-900" x-text="r.subtotal"></td>
								<td class="px-4 py-3 text-gray-900" x-text="r.discount"></td>
								<td class="px-4 py-3 text-gray-900" x-text="r.staff"></td>
								<td class="px-4 py-3">
									<div class="flex flex-wrap items-center gap-2">
									<a x-show="r.receipt_url" :href="r.receipt_url" target="_blank" rel="noopener" title="Print Receipt"
										class="rounded-md bg-accent px-3 py-1.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_print; ?></a>
									<?php if ($user_role == '1') { ?>
									<button x-show="r.type_code == '1'" type="button" @click="editSale(r.sale_id)" :disabled="deleting === r.sale_id" title="<?php echo $this->lang->line('edit'); ?> <?php echo $lang_sale_id; ?>" class="rounded-md bg-amber-500 px-3 py-1.5 text-sm font-medium text-white hover:bg-amber-600 disabled:opacity-50"><?php echo $this->lang->line('edit'); ?></button>
									<button x-show="r.type_code == '1'" type="button" @click="deleteSale(r.sale_id)" :disabled="deleting === r.sale_id" title="<?php echo $this->lang->line('delete'); ?> <?php echo $lang_sale_id; ?>" class="rounded-md bg-red-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-red-500 disabled:opacity-50"><?php echo $this->lang->line('delete'); ?></button>
									<?php } ?>
									</div>
								</td>
							</tr>
						</template>
					</template>
					<tr x-show="loading">
						<td colspan="8" class="px-4 py-8 text-center text-gray-400">Loading…</td>
					</tr>
					<tr x-show="loaded && rows.length === 0">
						<td colspan="8" class="px-4 py-8 text-center text-gray-400">
							<span><?php echo $lang_no_match_found; ?></span>
							<span class="block text-xs text-gray-400" x-text="Kyahi.dates.pretty(startDate) + ' - ' + Kyahi.dates.pretty(endDate)"></span>
						</td>
					</tr>
					<tr x-show="!loaded && !loading">
						<td colspan="8" class="px-4 py-8 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
					</tr>
				</tbody>
			</table>
		</div>
	</div>
</div>

<script>
	function salesReport() {
		return {
			outlet: '<?php echo ($user_role == '1') ? '-' : $user_outlet; ?>',
			base: '<?=base_url()?>',
			deleting: 0,
			user: '-',
			paid: '-',
			startDate: Kyahi.dates.daysAgo(6),
			endDate: Kyahi.dates.today(),
			loading: false,
			loaded: false,
			rows: [],
			totals: {},
			init() {
				var saved = Kyahi.recallReport('sales_report');
				if (saved) {
					if (saved.outlet !== undefined) { this.outlet = saved.outlet; }
					if (saved.user !== undefined) { this.user = saved.user; }
					if (saved.paid !== undefined) { this.paid = saved.paid; }
					if (saved.start) { this.startDate = saved.start; }
					if (saved.end) { this.endDate = saved.end; }
				}
				this.loadReport();
			},
			range(kind) {
				const d = Kyahi.dates;
				if (kind === 'today') { this.startDate = d.today(); this.endDate = d.today(); }
				if (kind === '7') { this.startDate = d.daysAgo(6); this.endDate = d.today(); }
				if (kind === '30') { this.startDate = d.daysAgo(29); this.endDate = d.today(); }
				if (kind === 'month') { this.startDate = d.monthStart(); this.endDate = d.monthEnd(); }
				if (kind === 'lastmonth') { this.startDate = d.lastMonthStart(); this.endDate = d.lastMonthEnd(); }
				this.loadReport();
			},
			async loadReport() {
				this.loading = true;
				Kyahi.rememberReport('sales_report', { outlet: this.outlet, user: this.user, paid: this.paid, start: this.startDate, end: this.endDate });
				try {
					const qs = new URLSearchParams({
						start_date: this.startDate,
						end_date: this.endDate,
						outlet: this.outlet,
						user: this.user,
						paid: this.paid
					});
					const res = await fetch('<?=base_url()?>reports/sales_report_json?' + qs.toString(), {
						headers: { 'X-Requested-With': 'XMLHttpRequest' }
					});
					const data = await res.json();
					if (data.success) {
						this.rows = (data.data && data.data.rows) ? data.data.rows : [];
						this.totals = (data.data && data.data.totals) ? data.data.totals : {};
						this.loaded = true;
					} else {
						this.rows = [];
						this.totals = {};
						this.loaded = false;
						Kyahi.alert('error', data.message || Kyahi.msg('unknown'));
					}
				} catch (e) {
					this.rows = [];
					this.totals = {};
					this.loaded = false;
					Kyahi.netError(e);
				}
				this.loading = false;
			},
			editSale(id) {
				window.location.href = this.base + 'pos/edit_sale?id=' + id;
			},
			async deleteSale(id) {
				if (!confirm(<?php echo json_encode($this->lang->line('confirm_to_delete_sale')); ?>)) return;
				this.deleting = id;
				try {
					const res = await fetch(this.base + 'sales/deleteSale?id=' + id, {
						headers: { 'X-Requested-With': 'XMLHttpRequest' }
					});
					const data = await res.json();
					if (data.success) {
						Kyahi.alert('success', data.message || 'Deleted');
						this.loadReport();
					} else {
						Kyahi.alert('error', data.message || Kyahi.msg('unknown'));
					}
				} catch (e) { Kyahi.netError(e); }
				this.deleting = 0;
			},
			exportUrl() {
				const qs = new URLSearchParams({
					report: 1,
					start_date: this.startDate,
					end_date: this.endDate,
					outlet: this.outlet,
					user: this.user,
					paid: this.paid
				});
				return '<?=base_url()?>reports/exportSalesReport?' + qs.toString();
			}
		};
	}
</script>

<?php
    require_once 'includes/alert.php';
    require_once 'includes/tailwind_footer.php';
?>