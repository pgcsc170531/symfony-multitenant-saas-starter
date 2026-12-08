<?php
    require_once 'includes/tailwind_header.php';
?>

<div class="w-full" x-data="returnReport()">
	<div class="mb-6">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $lang_return_order_report; ?></h1>
	</div>

	<!-- Filter -->
	<div class="mb-6 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
		<div class="grid grid-cols-1 gap-4 md:grid-cols-5">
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
				<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $lang_refund_by; ?></label>
				<select x-model="paid" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
					<option value="-"><?php echo $lang_all; ?></option>
					<?php
                        $paymentData = $this->Constant_model->getDataAll('payment_method', 'name', 'ASC');
                        for ($p = 0; $p < count($paymentData); ++$p) {
                            $pay_id = $paymentData[$p]->id;
                            $pay_name = $paymentData[$p]->name; ?>
					<option value="<?php echo $pay_id; ?>"><?php echo $pay_name; ?></option>
					<?php } ?>
				</select>
			</div>
			<div>
				<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $lang_start_date; ?></label>
				<input type="date" x-model="start" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<div>
				<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $lang_end_date; ?></label>
				<input type="date" x-model="end" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<div class="flex items-end gap-2">
				<button type="button" @click="search()" class="flex-1 rounded-lg bg-accent px-4 py-2.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_get_report; ?></button>
				<button type="button" @click="reset()" class="rounded-lg border border-gray-300 px-4 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $this->lang->line('reset'); ?></button>
			</div>
		</div>
	</div>

	<!-- Summary cards -->
	<div x-show="searched" x-cloak class="mb-6 grid grid-cols-2 gap-4 sm:grid-cols-4">
		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_sub_total; ?></div>
			<div class="mt-1 text-xl font-bold text-gray-900">₦<span x-text="money(totals.subtotal)"></span></div>
		</div>
		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_tax_total; ?></div>
			<div class="mt-1 text-xl font-bold text-gray-900">₦<span x-text="money(totals.tax)"></span></div>
		</div>
		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_grand_total; ?></div>
			<div class="mt-1 text-xl font-bold text-gray-900">₦<span x-text="money(totals.grandtotal)"></span></div>
		</div>
		<div class="rounded-xl bg-red-50 p-4 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-red-600"><?php echo $this->lang->line('defective'); ?></div>
			<div class="mt-1 text-xl font-bold text-red-600">₦<span x-text="money(defective.value)"></span></div>
			<div class="text-xs text-red-400"><span x-text="defective.count"></span> items</div>
		</div>
	</div>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="flex items-center justify-between border-b border-gray-200 px-4 py-3">
			<h2 class="text-sm font-semibold text-gray-700"><?php echo $lang_return_order_report; ?></h2>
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
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_refund_by; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_refund_method; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_sub_total; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_tax; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_grand_total; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_action; ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<template x-for="r in rows" :key="r.id">
						<tr>
							<td class="whitespace-nowrap px-4 py-3 text-gray-900" x-text="r.datetime"></td>
							<td class="px-4 py-3 text-gray-900" x-text="r.id"></td>
							<td class="px-4 py-3 text-gray-900" x-text="r.outlet"></td>
							<td class="px-4 py-3 text-gray-900" x-text="r.payment"></td>
							<td class="px-4 py-3">
								<span x-show="r.refund_method === 'full'" class="rounded bg-blue-100 px-2 py-0.5 text-xs font-semibold text-blue-700"><?php echo $lang_full_refund; ?></span>
								<span x-show="r.refund_method === 'partial'" class="rounded bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-700"><?php echo $lang_partial_refund; ?></span>
							</td>
							<td class="px-4 py-3 font-semibold text-red-600">₦<span x-text="money(r.subtotal)"></span></td>
							<td class="px-4 py-3 text-gray-900">₦<span x-text="money(r.tax)"></span></td>
							<td class="px-4 py-3 font-bold text-red-600">₦<span x-text="money(r.grandtotal)"></span></td>
							<td class="px-4 py-3">
								<a :href="'<?=base_url()?>returnorder/confirmation?return_id=' + r.id" class="rounded-md bg-accent px-3 py-1.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_view; ?></a>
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
	function returnReport() {
		return {
			base: '<?=base_url()?>',
			outlet: '<?php echo ($user_role == '1') ? '-' : $user_outlet; ?>',
			paid: '-',
			start: '',
			end: '',
			rows: [],
			totals: { subtotal: 0, tax: 0, grandtotal: 0 },
			defective: { count: 0, value: 0 },
			loading: false,
			searched: false,
			async search() {
				if (!this.start || !this.end) { Kyahi.alert('error', 'Please select a date range!'); return; }
				this.loading = true;
				const params = new URLSearchParams();
				if (this.outlet) params.set('outlet', this.outlet);
				if (this.paid) params.set('paid', this.paid);
				params.set('start_date', this.start);
				params.set('end_date', this.end);
				try {
					const res = await fetch(this.base + 'returnorder/return_report_json?' + params.toString(), {
						headers: { 'X-Requested-With': 'XMLHttpRequest' }
					});
					const data = await res.json();
					if (data.success) {
						this.rows = data.data.rows || [];
						this.totals = data.data.totals || { subtotal: 0, tax: 0, grandtotal: 0 };
						this.defective = data.data.defective || { count: 0, value: 0 };
						this.searched = true;
					}
				} catch (e) { Kyahi.netError(e); }
				this.loading = false;
			},
			reset() {
				this.outlet = '<?php echo ($user_role == '1') ? '-' : $user_outlet; ?>';
				this.paid = '-';
				this.start = '';
				this.end = '';
				this.rows = [];
				this.totals = { subtotal: 0, tax: 0, grandtotal: 0 };
				this.defective = { count: 0, value: 0 };
				this.searched = false;
			},
			exportUrl() {
				return this.base + 'returnorder/exportReturnReport?report=1&start_date=' + this.start + '&end_date=' + this.end + '&outlet=' + this.outlet + '&paid=' + this.paid;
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