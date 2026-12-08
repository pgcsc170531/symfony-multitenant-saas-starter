<?php
    require_once 'includes/tailwind_header.php';
    require_once 'includes/alert.php';
?>

<div class="w-full" x-data="purchaseProductReport()" x-cloak>
	<div class="mb-6 text-center">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $setting_site_name; ?></h1>
		<h2 class="mt-1 text-lg font-semibold uppercase text-gray-500"><?php echo $this->lang->line('purchase_product_report'); ?></h2>
	</div>

	<!-- Filters -->
	<div class="mb-6 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
		<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('start_date'); ?></label>
				<input type="date" x-model="startDate" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('end_date'); ?></label>
				<input type="date" x-model="endDate" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('supplier'); ?></label>
				<select x-model="supplier" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
					<option value="-"><?php echo $this->lang->line('all'); ?></option>
					<?php foreach ($this->Constant_model->getDataAll('suppliers', 'name', 'ASC') as $s) { ?>
					<option value="<?php echo $s->id; ?>"><?php echo htmlspecialchars($s->name); ?></option>
					<?php } ?>
				</select>
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('search_product'); ?></label>
				<input type="search" x-model="search" placeholder="<?php echo $this->lang->line('product_name'); ?> / <?php echo $this->lang->line('product_code'); ?>" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<div class="flex items-end gap-2">
				<button type="button" @click="loadReport()" :disabled="loading"
					class="flex-1 rounded-lg bg-accent px-4 py-2.5 text-sm font-medium text-white hover:bg-accent-dark disabled:opacity-50">
					<span x-show="!loading"><?php echo $this->lang->line('get_report'); ?></span>
					<span x-show="loading">Loading…</span>
				</button>
			</div>
		</div>
	</div>

	<!-- Summary -->
	<template x-if="loaded">
		<div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
			<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
				<div class="text-xs text-gray-500"><?php echo $this->lang->line('received_quantity'); ?></div>
				<div class="mt-1 text-lg font-semibold text-gray-900" x-text="summary.total_qty"></div>
			</div>
			<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
				<div class="text-xs text-gray-500"><?php echo $this->lang->line('total_cost'); ?></div>
				<div class="mt-1 text-lg font-semibold text-gray-900" x-text="'<?php echo $site_currency; ?>' + summary.total_cost"></div>
			</div>
			<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
				<div class="text-xs text-gray-500"><?php echo $this->lang->line('total_sales_value'); ?></div>
				<div class="mt-1 text-lg font-semibold text-gray-900" x-text="'<?php echo $site_currency; ?>' + summary.total_value"></div>
			</div>
		</div>
	</template>

	<!-- Results -->
	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('product_name'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('product_code'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('supplier'); ?></th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $this->lang->line('received_quantity'); ?></th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $this->lang->line('unit_cost'); ?></th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $this->lang->line('total_cost'); ?></th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $this->lang->line('sales_price'); ?></th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $this->lang->line('total_sales_value'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('last_received'); ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<template x-if="loaded && filteredRows.length > 0">
						<template x-for="r in filteredRows" :key="r.product_code">
							<tr>
								<td class="px-4 py-3 font-medium text-gray-900" x-text="r.product_name"></td>
								<td class="px-4 py-3 text-gray-600" x-text="r.product_code"></td>
								<td class="px-4 py-3 text-gray-600" x-text="r.suppliers"></td>
								<td class="px-4 py-3 text-right text-gray-900" x-text="r.total_qty"></td>
								<td class="px-4 py-3 text-right text-gray-900" x-text="'<?php echo $site_currency; ?>' + r.unit_cost"></td>
								<td class="px-4 py-3 text-right text-gray-900" x-text="'<?php echo $site_currency; ?>' + r.total_cost"></td>
								<td class="px-4 py-3 text-right text-gray-900" x-text="'<?php echo $site_currency; ?>' + r.unit_price"></td>
								<td class="px-4 py-3 text-right text-gray-900" x-text="'<?php echo $site_currency; ?>' + r.total_value"></td>
								<td class="px-4 py-3 text-gray-600" x-text="r.last_received"></td>
							</tr>
						</template>
					</template>
					<tr x-show="loading">
						<td colspan="9" class="px-4 py-8 text-center text-gray-400">Loading…</td>
					</tr>
					<tr x-show="loaded && filteredRows.length === 0">
						<td colspan="9" class="px-4 py-8 text-center text-gray-400"><?php echo $this->lang->line('no_match_found'); ?></td>
					</tr>
					<tr x-show="!loaded && !loading">
						<td colspan="9" class="px-4 py-8 text-center text-gray-400"><?php echo $this->lang->line('no_match_found'); ?></td>
					</tr>
				</tbody>
			</table>
		</div>
	</div>
</div>

<script>
	function purchaseProductReport() {
		return {
			startDate: '<?php echo date('Y-m-d'); ?>',
			endDate: '<?php echo date('Y-m-d'); ?>',
			supplier: '-',
			search: '',
			loading: false,
			loaded: false,
			rows: [],
			summary: {},

			init() {
				this.loadReport();
			},

			get filteredRows() {
				const term = (this.search || '').trim().toLowerCase();
				if (!term) { return this.rows; }
				return this.rows.filter(function (r) {
					return (r.product_name || '').toLowerCase().indexOf(term) !== -1
						|| (r.product_code || '').toLowerCase().indexOf(term) !== -1
						|| (r.suppliers || '').toLowerCase().indexOf(term) !== -1;
				});
			},

			async loadReport() {
				if (!this.startDate || !this.endDate) {
					Kyahi.alert('error', '<?php echo addslashes($this->lang->line('start_date')); ?> / <?php echo addslashes($this->lang->line('end_date')); ?>');
					return;
				}
				this.loading = true;
				try {
					const qs = new URLSearchParams({
						start_date: this.startDate,
						end_date: this.endDate,
						supplier: this.supplier
					});
					const res = await fetch('<?=base_url()?>purchase_order/product_report_json?' + qs.toString(), {
						headers: { 'X-Requested-With': 'XMLHttpRequest' }
					});
					const data = await res.json();
					if (data.success) {
						this.rows = (data.data && data.data.rows) ? data.data.rows : [];
						this.summary = (data.data) ? data.data : {};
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
    require_once 'includes/tailwind_footer.php';
?>
