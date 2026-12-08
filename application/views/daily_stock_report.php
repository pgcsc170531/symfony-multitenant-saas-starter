<?php
    require_once 'includes/tailwind_header.php';
?>

<div class="w-full" x-data="dailyStock()" x-init="loadReport()" x-cloak>
	<div class="mb-6 text-center">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $setting_site_name; ?></h1>
		<h2 class="mt-1 text-lg font-semibold uppercase text-gray-500">Daily Stock History Report</h2>
	</div>

	<!-- Filters -->
	<div class="mb-6 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
		<div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700">Select Date</label>
				<input type="date" x-model="searchDate" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700">Outlet</label>
				<select x-model="outlet" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
					<option value="-">All Outlets</option>
					<?php
                        $outletData = $this->db->query("SELECT DISTINCT o.id, o.name FROM outlets o INNER JOIN inventory i ON i.outlet_id = o.id ORDER BY o.name ASC")->result();
                        foreach ($outletData as $o) { ?>
					<option value="<?php echo $o->id; ?>"><?php echo $o->name; ?></option>
					<?php } ?>
				</select>
			</div>
			<div class="flex items-end">
				<button type="button" @click="loadReport()" :disabled="loading"
					class="w-full rounded-lg bg-accent px-4 py-2.5 text-sm font-medium text-white hover:bg-accent-dark disabled:opacity-50">
					<span x-show="!loading">Get Report</span>
					<span x-show="loading">Loading…</span>
				</button>
			</div>
		</div>
	</div>

	<!-- Report -->
	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="border-b border-gray-200 px-4 py-3 text-center">
			<h4 class="text-sm text-gray-700">Stock Level on: <strong x-text="dateLabel"></strong></h4>
		</div>
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600">Product Name</th>
						<th class="px-4 py-3 font-medium text-gray-600">Price (<span x-text="currency"></span>)</th>
						<th class="px-4 py-3 font-medium text-gray-600">Current Qty</th>
						<th class="px-4 py-3 font-medium text-gray-600">Qty on <span x-text="dateShort"></span></th>
						<th class="px-4 py-3 font-medium text-gray-600">Value on Date</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<template x-for="r in rows" :key="r.name">
						<tr>
							<td class="px-4 py-3 font-medium text-gray-900" x-text="r.name"></td>
							<td class="px-4 py-3 text-gray-900" x-text="r.price"></td>
							<td class="px-4 py-3 text-gray-900" x-text="r.current_qty"></td>
							<td class="px-4 py-3 bg-blue-50 font-semibold text-gray-900" x-text="r.history_qty"></td>
							<td class="px-4 py-3 text-gray-900" x-text="r.value"></td>
						</tr>
					</template>
					<tr x-show="loading">
						<td colspan="5" class="px-4 py-8 text-center text-gray-400">Loading…</td>
					</tr>
					<tr x-show="loaded && rows.length === 0">
						<td colspan="5" class="px-4 py-8 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
					</tr>
					<tr x-show="!loaded && !loading">
						<td colspan="5" class="px-4 py-8 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
					</tr>
				</tbody>
				<tfoot>
					<tr class="bg-gray-50">
						<td colspan="4" class="px-4 py-3 text-right font-semibold text-gray-700">Total Value</td>
						<td class="px-4 py-3 font-semibold text-gray-900">
							<span x-text="totalValue"></span> <span x-text="currency"></span>
						</td>
					</tr>
				</tfoot>
			</table>
		</div>
	</div>
</div>

<script>
	function dailyStock() {
		return {
			searchDate: '<?php echo date('Y-m-d'); ?>',
			outlet: '-',
			loading: false,
			loaded: false,
			rows: [],
			totalValue: '0.00',
			currency: '',
			dateLabel: '',
			dateShort: '',
			async loadReport() {
				this.loading = true;
				try {
					const qs = new URLSearchParams({ search_date: this.searchDate, outlet_id: this.outlet });
					const res = await fetch('<?=base_url()?>reports/daily_stock_json?' + qs.toString(), {
						headers: { 'X-Requested-With': 'XMLHttpRequest' }
					});
					const data = await res.json();
					if (data.success) {
						this.rows = (data.data && data.data.rows) ? data.data.rows : [];
						this.totalValue = (data.data && data.data.total_value) ? data.data.total_value : '0.00';
						this.currency = (data.data && data.data.currency) ? data.data.currency : '';
						this.dateLabel = (data.data && data.data.date_label) ? data.data.date_label : '';
						this.dateShort = (data.data && data.data.date_short) ? data.data.date_short : '';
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