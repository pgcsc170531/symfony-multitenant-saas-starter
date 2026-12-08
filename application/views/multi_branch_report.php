<?php
    require_once 'includes/tailwind_header.php';
?>

<div class="w-full" x-data="multiBranch()" x-cloak>
	<div class="mb-6 text-center">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $setting_site_name; ?></h1>
		<h2 class="mt-1 text-lg font-semibold uppercase text-gray-500">Multi-Branch Sales Report</h2>
	</div>

	<!-- Filters -->
	<div class="mb-6 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
		<div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700">Select Branch</label>
				<select x-model="branch" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
					<option value="all">All Branches</option>
					<option value="db_kofarguga">Head Branch</option>
					<option value="db_duara">Goruba Branch</option>
					<option value="db_jibia">Malunfashi Branch</option>
					<option value="db_dutsinma">Jibia Branch</option>
				</select>
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700">Start Date</label>
				<input type="date" x-model="startDate" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<div class="flex items-end gap-2">
				<div class="flex-1">
					<label class="mb-1 block text-sm font-medium text-gray-700">End Date</label>
					<input type="date" x-model="endDate" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
				</div>
				<button type="button" @click="loadReport()" :disabled="loading"
					class="rounded-lg bg-accent px-4 py-2.5 text-sm font-semibold text-white hover:bg-accent-dark disabled:opacity-70">
					<span class="inline-flex items-center justify-center gap-2">
						<svg x-show="loading" x-cloak class="h-4 w-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path></svg>
						<span><?php echo $lang_get_report; ?></span>
					</span>
				</button>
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

	<!-- Results table -->
	<div x-show="unavailable.length > 0" x-cloak class="mb-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
		<span class="font-medium"><?php echo $lang_branches_unreachable; ?></span>
		<span x-text="unavailable.join(', ')"></span>
	</div>
	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600">Branch</th>
						<th class="px-4 py-3 font-medium text-gray-600">Product Name</th>
						<th class="px-4 py-3 font-medium text-gray-600">Opening</th>
						<th class="px-4 py-3 font-medium text-gray-600">Closing</th>
						<th class="px-4 py-3 font-medium text-gray-600">Sold Qty</th>
						<th class="px-4 py-3 font-medium text-gray-600">Price</th>
						<th class="px-4 py-3 font-medium text-gray-600">Total</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<template x-if="loaded && rows.length > 0">
						<template x-for="r in rows" :key="r.branch_name + '-' + r.product_name">
							<tr>
								<td class="px-4 py-3 font-semibold text-gray-900" x-text="r.branch_name"></td>
								<td class="px-4 py-3 text-gray-900" x-text="r.product_name"></td>
								<td class="px-4 py-3 bg-gray-50 text-gray-900" x-text="r.opening_qty"></td>
								<td class="px-4 py-3 bg-gray-50 text-gray-900" x-text="r.closing_qty"></td>
								<td class="px-4 py-3 font-semibold text-gray-900" x-text="r.qty_sold"></td>
								<td class="px-4 py-3 text-gray-900" x-text="r.price"></td>
								<td class="px-4 py-3 text-gray-900" x-text="r.subtotal"></td>
							</tr>
						</template>
					</template>
					<tr x-show="loading">
						<td colspan="7" class="px-4 py-8 text-center text-gray-400">Loading…</td>
					</tr>
					<tr x-show="loaded && rows.length === 0">
						<td colspan="7" class="px-4 py-8 text-center text-gray-400">
							No sales found.
							<span class="block text-xs" x-text="Kyahi.dates.pretty(startDate) + ' - ' + Kyahi.dates.pretty(endDate)"></span>
						</td>
					</tr>
					<tr x-show="!loaded && !loading">
						<td colspan="7" class="px-4 py-8 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
					</tr>
				</tbody>
			</table>
		</div>
		<template x-if="loaded">
			<div class="border-t border-gray-200 px-4 py-3">
				<div class="flex justify-end text-sm text-gray-500" x-text="'Printed on: ' + printedOn"></div>
				<div class="mt-2 flex items-center justify-end gap-2">
					<span class="font-semibold text-gray-700">Grand Total Sales :</span>
					<span class="text-lg font-bold text-gray-900"><span x-text="currency"></span> <span x-text="grandTotal"></span></span>
				</div>
			</div>
		</template>
	</div>
</div>

<script>
	function multiBranch() {
		return {
			branch: 'all',
			startDate: Kyahi.dates.daysAgo(6),
			endDate: Kyahi.dates.today(),
			loading: false,
			loaded: false,
			rows: [],
			grandTotal: '0.00',
			currency: '',
			printedOn: '',
			unavailable: [],
			init() {
				var saved = Kyahi.recallReport('multi_branch');
				if (saved) {
					if (saved.branch) { this.branch = saved.branch; }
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
				Kyahi.rememberReport('multi_branch', { branch: this.branch, start: this.startDate, end: this.endDate });
				try {
					const qs = new URLSearchParams({ start_date: this.startDate, end_date: this.endDate, branch_id: this.branch });
					const res = await fetch('<?=base_url()?>reports/multi_branch_sales_json?' + qs.toString(), {
						headers: { 'X-Requested-With': 'XMLHttpRequest' }
					});
					const data = await res.json();
					if (data.success) {
						this.rows = (data.data && data.data.rows) ? data.data.rows : [];
						this.grandTotal = (data.data && data.data.grand_total) ? data.data.grand_total : '0.00';
						this.currency = (data.data && data.data.currency) ? data.data.currency : '';
						this.unavailable = (data.data && data.data.unavailable) ? data.data.unavailable : [];
						this.loaded = true;
					} else {
						this.rows = [];
						this.loaded = false;
						Kyahi.alert('error', data.message || Kyahi.msg('unknown'));
					}
				} catch (e) {
					this.rows = [];
					this.loaded = false;
					Kyahi.netError(e);
				}
				this.loading = false;
			}
		};
	}
</script>

<?php
    require_once 'includes/alert.php';
    require_once 'includes/tailwind_footer.php';
?>