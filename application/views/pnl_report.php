<?php
    require_once 'includes/tailwind_header.php';
?>

<div class="w-full" x-data="pnlReport()">
	<div class="mb-6">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $lang_pnl_report; ?></h1>
	</div>

	<?php
        // RESTAURANT MODE — an honest note, not a change of numbers.
        // Below, profit is sales minus the purchase price of the goods sold. In a
        // kitchen that figure means very little: nobody buys a plate at a purchase
        // price. The restaurant's own margin is on the Running Cost report, and this
        // banner is the signpost. The P&L itself is left exactly as it was.
        if ($this->Constant_model->get_restaurant_mode()) { ?>
	<div class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-gray-200 bg-white px-4 py-3 text-sm text-gray-700 shadow-sm">
		<span><?php echo $this->lang->line('pnl_restaurant_note'); ?></span>
		<a href="<?=base_url()?>restaurant/report" class="rounded bg-accent px-3 py-1.5 font-medium text-white hover:bg-accent-dark"><?php echo $this->lang->line('running_cost_report'); ?></a>
	</div>
	<?php } ?>

	<!-- Filter -->
	<div class="mb-6 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
		<div class="grid grid-cols-1 gap-4 md:grid-cols-4">
			<div>
				<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $lang_outlets; ?></label>
				<select x-model="outlet" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
					<?php if ($user_role == '1') { ?>
					<option value="-"><?php echo $lang_all_outlets; ?></option>
					<?php
                        $outletData = $this->Constant_model->getDataAll('outlets', 'id', 'ASC');
                    } else {
                        $outletData = $this->Constant_model->getDataOneColumn('outlets', 'id', "$user_outlet");
                    }
                    for ($o = 0; $o < count($outletData); ++$o) {
                        $outlet_id = $outletData[$o]->id;
                        $outlet_fn = $outletData[$o]->name; ?>
					<option value="<?php echo $outlet_id; ?>"><?php echo $outlet_fn; ?></option>
					<?php } ?>
				</select>
			</div>
			<div>
				<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $lang_date_from; ?></label>
				<input type="date" x-model="start" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<div>
				<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $lang_date_to; ?></label>
				<input type="date" x-model="end" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<div class="flex items-end gap-2">
				<button type="button" @click="search()" class="flex-1 rounded-lg bg-accent px-4 py-2.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_get_report; ?></button>
				<button type="button" @click="reset()" class="rounded-lg border border-gray-300 px-4 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $this->lang->line('reset'); ?></button>
			</div>
		</div>
	</div>

	<!-- Summary cards -->
	<div x-show="searched" x-cloak class="mb-6 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6">
		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_grand_total; ?></div>
			<div class="mt-1 text-xl font-bold text-gray-900">₦<span x-text="money(totals.grand)"></span></div>
		</div>
		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_cost_total; ?></div>
			<div class="mt-1 text-xl font-bold text-gray-900">₦<span x-text="money(totals.cost)"></span></div>
		</div>
		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_tax_total; ?></div>
			<div class="mt-1 text-xl font-bold text-gray-900">₦<span x-text="money(totals.tax)"></span></div>
		</div>
		<div class="rounded-xl bg-accent p-4 text-white shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-white/80"><?php echo $this->lang->line('margin'); ?></div>
			<div class="mt-1 text-xl font-bold">₦<span x-text="money(totals.margin)"></span></div>
			<div class="text-xs" :class="totals.margin_percent >= 0 ? 'text-green-400' : 'text-red-400'"><span x-text="totals.margin_percent"></span>%</div>
		</div>
		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $this->lang->line('expenses'); ?></div>
			<div class="mt-1 text-xl font-bold text-gray-900">₦<span x-text="money(totals.expenses)"></span></div>
		</div>
		<div class="rounded-xl border p-4 shadow-sm" :class="totals.net >= 0 ? 'border-green-200 bg-green-50' : 'border-red-200 bg-red-50'">
			<div class="text-xs font-medium uppercase tracking-wide" :class="totals.net >= 0 ? 'text-green-700' : 'text-red-700'"><?php echo $this->lang->line('net_profit'); ?></div>
			<div class="mt-1 text-xl font-bold" :class="totals.net >= 0 ? 'text-green-900' : 'text-red-900'">₦<span x-text="money(totals.net)"></span></div>
		</div>
	</div>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="flex items-center justify-between border-b border-gray-200 px-4 py-3">
			<h2 class="text-sm font-semibold text-gray-700"><?php echo $this->lang->line('margin_percent'); ?> / <?php echo $this->lang->line('margin'); ?></h2>
			<a x-show="searched" x-cloak :href="exportUrl()" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_export_to_excel; ?></a>
		</div>

		<div x-show="loading" class="px-4 py-10 text-center text-gray-400"><?php echo $this->lang->line('loading'); ?></div>

		<div x-show="!searched && !loading" class="px-4 py-10 text-center text-sm text-gray-400"><?php echo $lang_get_report; ?></div>

		<div x-show="searched && !loading" x-cloak class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_date; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_sale_id; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_outlets; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_grand_total; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_cost; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_tax; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('margin'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('margin_percent'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_print; ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<template x-for="r in rows" :key="r.id">
						<tr>
							<td class="whitespace-nowrap px-4 py-3 text-gray-900" x-text="r.datetime"></td>
							<td class="px-4 py-3 text-gray-900" x-text="r.id"></td>
							<td class="px-4 py-3 text-gray-900" x-text="r.outlet"></td>
							<td class="px-4 py-3 font-semibold text-gray-900">₦<span x-text="money(r.grandtotal)"></span></td>
							<td class="px-4 py-3 text-gray-900">₦<span x-text="money(r.cost)"></span></td>
							<td class="px-4 py-3 text-gray-900">₦<span x-text="money(r.tax)"></span></td>
							<td class="px-4 py-3 font-semibold" :class="r.margin >= 0 ? 'text-green-600' : 'text-red-600'">₦<span x-text="money(r.margin)"></span></td>
							<td class="px-4 py-3">
								<span class="rounded px-2 py-0.5 text-xs font-semibold" :class="r.margin_percent >= 0 ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'"><span x-text="r.margin_percent"></span>%</span>
							</td>
							<td class="px-4 py-3">
								<button type="button" @click="printReceipt(r.id)" class="rounded-md bg-gray-100 px-2.5 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-200"><?php echo $lang_print; ?></button>
							</td>
						</tr>
					</template>
					<tr x-show="searched && !loading && rows.length === 0">
						<td colspan="9" class="px-4 py-8 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
					</tr>
				</tbody>
			</table>
		</div>
	</div>
</div>

<script>
	function pnlReport() {
		return {
			base: '<?=base_url()?>',
			outlet: '<?php echo ($user_role == '1') ? '-' : $user_outlet; ?>',
			start: '',
			end: '',
			rows: [],
			totals: { grand: 0, cost: 0, tax: 0, margin: 0, margin_percent: 0, expenses: 0, net: 0 },
			loading: false,
			searched: false,
			async search() {
				if (!this.start || !this.end) { Kyahi.alert('error', 'Please select a date range!'); return; }
				this.loading = true;
				const params = new URLSearchParams();
				if (this.outlet) params.set('outlet', this.outlet);
				params.set('start_date', this.start);
				params.set('end_date', this.end);
				try {
					const res = await fetch(this.base + 'pnl/pnl_report_json?' + params.toString(), {
						headers: { 'X-Requested-With': 'XMLHttpRequest' }
					});
					const data = await res.json();
					if (data.success) {
						this.rows = data.data.rows || [];
						this.totals = data.data.totals || { grand: 0, cost: 0, tax: 0, margin: 0, margin_percent: 0, expenses: 0, net: 0 };
						this.searched = true;
					}
				} catch (e) { Kyahi.netError(e); }
				this.loading = false;
			},
			reset() {
				this.start = '';
				this.end = '';
				this.outlet = '<?php echo ($user_role == '1') ? '-' : $user_outlet; ?>';
				this.rows = [];
				this.totals = { grand: 0, cost: 0, tax: 0, margin: 0, margin_percent: 0, expenses: 0, net: 0 };
				this.searched = false;
			},
			exportUrl() {
				return this.base + 'pnl/exportpnlReport?report=1&start_date=' + this.start + '&end_date=' + this.end + '&outlet=' + this.outlet;
			},
			printReceipt(id) {
				window.open(this.base + 'pos/view_invoice?id=' + id, '', 'width=380, height=550');
			},
			money(v) {
				return Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
			}
		};
	}
</script>

<?php
    require_once 'includes/alert.php';
    require_once 'includes/tailwind_footer.php';
?>