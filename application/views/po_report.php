<?php
    require_once 'includes/tailwind_header.php';
    require_once 'includes/alert.php';
?>
<script>
	async function poReportDelete(id, numb) {
		if (!confirm('<?php echo addslashes($this->lang->line('delete')); ?>: ' + numb + '?')) { return; }
		try {
			const res = await fetch('<?=base_url()?>purchase_order/deletePO?id=' + id + '&po_numb=' + encodeURIComponent(numb), { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
			const data = await res.json();
			if (data.success) { Kyahi.alert('success', data.message); setTimeout(function () { location.reload(); }, 2000); }
			else { Kyahi.alert('error', data.message); }
		} catch (e) { Kyahi.netError(e); }
	}
</script>

<div class="w-full" x-data="poReport()">
	<div class="mb-6">
		<h1 class="text-2xl font-semibold text-gray-900"><?php echo $this->lang->line('purchase_order_report'); ?></h1>
	</div>

	<div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
		<div class="mb-4 grid grid-cols-1 gap-4 sm:grid-cols-4">
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('start_date'); ?></label>
				<input type="date" x-model="start_date" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('end_date'); ?></label>
				<input type="date" x-model="end_date" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<div class="flex items-end gap-2">
				<button type="button" @click="load()" class="rounded-lg bg-accent px-4 py-2 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $this->lang->line('get_report'); ?></button>
				<button type="button" @click="reset()" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $this->lang->line('reset'); ?></button>
			</div>
		</div>

		<div class="overflow-hidden rounded-lg border border-gray-200">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('purchase_order_number'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('suppliers'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('created_date'); ?></th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $this->lang->line('po_purchase_value'); ?></th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $this->lang->line('po_sales_value'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('status'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('action'); ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<template x-for="r in rows" :key="r.id">
						<tr>
							<td class="px-4 py-3 font-medium text-gray-900" x-text="r.po_number"></td>
							<td class="px-4 py-3 text-gray-600" x-text="r.supplier"></td>
							<td class="px-4 py-3 text-gray-600" x-text="r.created"></td>
							<td class="px-4 py-3 text-right text-gray-900" x-text="r.grandtotal"></td>
							<td class="px-4 py-3 text-right text-gray-900" x-text="r.sale_value"></td>
							<td class="px-4 py-3">
								<span class="font-medium" :class="r.status_id == '2' ? 'text-amber-600' : (r.status_id == '3' ? 'text-green-700' : 'text-gray-600')" x-text="r.status_label"></span>
								<span x-show="r.is_edited == 1" class="ml-2 inline-flex rounded-full bg-orange-100 px-2 py-0.5 text-xs font-medium text-orange-700"><?php echo $this->lang->line('edited'); ?></span>
							</td>
							<td class="px-4 py-3 whitespace-nowrap" x-html="r.actions"></td>
						</tr>
					</template>
					<tr x-show="loaded && rows.length === 0">
						<td colspan="7" class="px-4 py-6 text-center text-gray-400"><?php echo $this->lang->line('no_match_found'); ?></td>
					</tr>
					<tr x-show="loaded && rows.length > 0">
						<td colspan="2" class="px-4 py-3 text-right font-semibold text-gray-700"><?php echo $this->lang->line('total'); ?></td>
						<td class="px-4 py-3"></td>
						<td class="px-4 py-3 text-right font-bold text-gray-900" x-text="totals.po_total"></td>
						<td class="px-4 py-3 text-right font-bold text-gray-900" x-text="totals.po_sale"></td>
						<td class="px-4 py-3"></td>
						<td class="px-4 py-3"></td>
					</tr>
				</tbody>
			</table>
		</div>

		<div class="mt-3 text-sm text-gray-500">
			<?php echo $this->lang->line('gross_margin'); ?>:
			<span class="font-semibold text-gray-900" x-text="totals.margin"></span>
		</div>
	</div>
</div>

<script>
	function poReport() {
		return {
			start_date: '',
			end_date: '',
			rows: [],
			totals: { po_total: '0.00', po_sale: '0.00', margin: '0.00' },
			loaded: false,
			loading: false,
			async load() {
				if (!this.start_date || !this.end_date) { Kyahi.alert('error', '<?php echo addslashes($this->lang->line('start_date')); ?> / <?php echo addslashes($this->lang->line('end_date')); ?>'); return; }
				this.loading = true;
				try {
					const res = await fetch('<?=base_url()?>purchase_order/purchase_report_json?start_date=' + this.start_date + '&end_date=' + this.end_date, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
					const data = await res.json();
					if (data.success) {
						this.rows = data.data.rows || [];
						this.totals = { po_total: data.data.po_total, po_sale: data.data.po_sale, margin: data.data.margin };
					} else {
						Kyahi.alert('error', data.message);
					}
					this.loaded = true;
				} catch (e) { Kyahi.netError(e); }
				this.loading = false;
			},
			reset() {
				this.start_date = '';
				this.end_date = '';
				this.rows = [];
				this.loaded = false;
				this.totals = { po_total: '0.00', po_sale: '0.00', margin: '0.00' };
			}
		};
	}
</script>

<?php
    require_once 'includes/tailwind_footer.php';
?>
