<?php
    require_once 'includes/tailwind_header.php';
?>

<div class="w-full" x-data="soldProductReport()" x-cloak>
	<div class="mb-6 text-center">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $setting_site_name; ?></h1>
		<h2 class="mt-1 text-lg font-semibold uppercase text-gray-500">Sold Product Report</h2>
	</div>

	<!-- Filters -->
	<div class="mb-6 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
		<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_outlets; ?></label>
				<select x-model="outlet" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
					<option value="-"><?php echo $lang_all_outlets; ?></option>
					<?php
                        $outletData = $this->Constant_model->getDataAll('outlets', 'id', 'ASC');
                        foreach ($outletData as $o) { ?>
					<option value="<?php echo $o->id; ?>"><?php echo $o->name; ?></option>
					<?php } ?>
				</select>
			</div>

			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700">Select Sale Person</label>
				<select x-model="paid" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
					<option value="-"><?php echo $lang_all; ?></option>
					<?php
                        $userList = $this->Constant_model->getDataAll('users', 'fullname', 'ASC');
                        foreach ($userList as $u) { ?>
					<option value="<?php echo $u->id; ?>"><?php echo $u->fullname; ?></option>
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
				<label class="flex items-center gap-2 rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-700">
					<input type="checkbox" x-model="includeUnsold" value="1" class="h-4 w-4" />
					Include Unsold
				</label>
				<button type="button" @click="loadReport()" :disabled="loading"
					class="flex-1 rounded-lg bg-accent px-4 py-2.5 text-sm font-medium text-white hover:bg-accent-dark disabled:opacity-50">
					<span x-show="!loading"><?php echo $lang_get_report; ?></span>
					<span x-show="loading">Loading…</span>
				</button>
			</div>
		</div>
	</div>

	<!-- Summary -->
	<template x-if="loaded">
		<div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
			<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
				<div class="text-xs text-gray-500">Sales Total</div>
				<div class="mt-1 text-lg font-semibold text-gray-900" x-text="'N ' + summary.sales_total"></div>
			</div>
			<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
				<div class="text-xs text-gray-500" x-text="summary.user_label"></div>
				<div class="mt-1 text-lg font-semibold text-gray-900" x-text="'N ' + summary.user_total"></div>
			</div>
			<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
				<div class="text-xs text-gray-500">Completed Transaction</div>
				<div class="mt-1 text-lg font-semibold text-gray-900" x-text="summary.completed"></div>
			</div>
		</div>
	</template>

	<!-- Results table -->
	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('product_name'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600">Status</th>
						<th class="px-4 py-3 font-medium text-gray-600">Opening Stock</th>
						<th class="px-4 py-3 font-medium text-gray-600">Closing Stock</th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('sold_by_product_sold_qty'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600">Returned Qty</th>
						<th class="px-4 py-3 font-medium text-gray-600">Final Qty Sold</th>
						<th class="px-4 py-3 font-medium text-gray-600">Unit Price</th>
						<th class="px-4 py-3 font-medium text-gray-600">Total Amount</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<template x-if="loaded && rows.length > 0">
						<template x-for="r in rows" :key="r.name">
							<tr>
								<td class="px-4 py-3 font-medium text-gray-900" x-text="r.name"></td>
								<td class="px-4 py-3">
									<span class="rounded px-2 py-0.5 text-xs font-semibold"
										:class="r.status === 'SOLD' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'"
										x-text="r.status"></span>
								</td>
								<td class="px-4 py-3 text-gray-900" x-text="r.opening"></td>
								<td class="px-4 py-3 text-gray-900" x-text="r.closing"></td>
								<td class="px-4 py-3 text-gray-900" x-text="r.sold_qty"></td>
								<td class="px-4 py-3 text-gray-900" x-text="r.returned_qty"></td>
								<td class="px-4 py-3 text-gray-900" x-text="r.final_qty"></td>
								<td class="px-4 py-3 text-gray-900" x-text="r.unit_price"></td>
								<td class="px-4 py-3 text-gray-900" x-text="r.total_amount"></td>
							</tr>
						</template>
					</template>
					<tr x-show="loading">
						<td colspan="9" class="px-4 py-8 text-center text-gray-400">Loading…</td>
					</tr>
					<tr x-show="loaded && rows.length === 0">
						<td colspan="9" class="px-4 py-8 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
					</tr>
					<tr x-show="!loaded && !loading">
						<td colspan="9" class="px-4 py-8 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
					</tr>
				</tbody>
			</table>
		</div>
		<div x-show="loaded" class="border-t border-gray-200 px-4 py-3 text-right text-xs text-gray-500">
			Printed on: <span x-text="summary.printed_on"></span>
		</div>
	</div>
</div>

<script>
	function soldProductReport() {
		return {
			outlet: '-',
			paid: '-',
			startDate: '<?php echo date('Y-m-d'); ?>',
			endDate: '<?php echo date('Y-m-d'); ?>',
			includeUnsold: false,
			loading: false,
			loaded: false,
			rows: [],
			summary: {},
			init() {
				this.loadReport();
			},
			async loadReport() {
				this.loading = true;
				try {
					const qs = new URLSearchParams({
						start_date: this.startDate,
						end_date: this.endDate,
						outlet: this.outlet,
						paid: this.paid,
						include_unsold: this.includeUnsold ? 1 : 0
					});
					const res = await fetch('<?=base_url()?>reports/sold_by_products_json?' + qs.toString(), {
						headers: { 'X-Requested-With': 'XMLHttpRequest' }
					});
					const data = await res.json();
					if (data.success) {
						this.rows = (data.data && data.data.rows) ? data.data.rows : [];
						this.summary = (data.data && data.data.summary) ? data.data.summary : {};
						this.loaded = true;
					} else {
						this.rows = [];
						this.summary = {};
						this.loaded = false;
						Kyahi.alert('error', data.message || Kyahi.msg('unknown'));
					}
				} catch (e) {
					this.rows = [];
					this.summary = {};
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