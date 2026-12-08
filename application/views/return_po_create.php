<?php
    require_once 'includes/tailwind_header.php';
    require_once 'includes/alert.php';
?>
<div class="w-full" x-data="returnPoForm()">
	<div class="mb-6">
		<h1 class="text-2xl font-semibold text-gray-900"><?php echo $this->lang->line('return_purchase_order'); ?></h1>
	</div>

	<!-- PO lookup -->
	<div class="mb-6 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
		<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('enter_po_number'); ?></label>
		<div class="flex gap-2">
			<input type="text" x-model="po_number" @keydown.enter="retrieve()" placeholder="<?php echo $this->lang->line('enter_po_number'); ?>"
				class="w-full max-w-sm rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gray-500 focus:outline-none" />
			<button type="button" @click="retrieve()" :disabled="loading" class="rounded-lg bg-accent px-5 py-2.5 text-sm font-medium text-white hover:bg-accent-dark disabled:opacity-50">
				<span x-show="!loading"><?php echo $this->lang->line('search'); ?></span>
				<span x-show="loading"><?php echo $this->lang->line('loading'); ?></span>
			</button>
		</div>
	</div>

	<!-- Retrieved PO -->
	<!--
	  x-show hides this block, but Alpine still EVALUATES every expression inside
	  it. Reading po.supplier_name while po is null therefore threw on page load
	  (two console errors before the operator typed anything), so each read goes
	  through (po || {}).
	-->
	<div x-show="po" x-cloak class="mb-6 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
		<div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
			<div>
				<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $this->lang->line('suppliers'); ?></div>
				<div class="mt-1 text-sm font-semibold text-gray-900" x-text="(po || {}).supplier_name || ''"></div>
			</div>
			<div>
				<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $this->lang->line('outlets'); ?></div>
				<div class="mt-1 text-sm font-semibold text-gray-900" x-text="(po || {}).outlet_name || ''"></div>
			</div>
			<div>
				<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $this->lang->line('purchase_order_number'); ?></div>
				<div class="mt-1 text-sm font-semibold text-gray-900" x-text="(po || {}).po_number || ''"></div>
			</div>
		</div>

		<div class="mt-4 overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('product_code'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('product_name'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('ordered_quantity'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('cost_price'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('return_qty'); ?></th>
						<th class="px-4 py-3"></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<template x-for="(it, idx) in items" :key="it.product_code">
						<tr>
							<td class="px-4 py-3 font-medium text-gray-900" x-text="it.product_code"></td>
							<td class="px-4 py-3 text-gray-900" x-text="it.product_name"></td>
							<td class="px-4 py-3 text-gray-900" x-text="it.ordered_qty"></td>
							<td class="px-4 py-3">
								<input type="number" step="0.01" min="0" x-model.number="it.cost" class="w-28 rounded-lg border border-gray-300 px-2 py-1.5 text-sm focus:border-gray-500 focus:outline-none" />
							</td>
							<td class="px-4 py-3">
								<input type="number" min="0" :max="it.ordered_qty" x-model.number="it.return_qty" class="w-24 rounded-lg border border-gray-300 px-2 py-1.5 text-sm focus:border-gray-500 focus:outline-none" />
							</td>
							<td class="px-4 py-3">
								<button type="button" @click="removePoItem(it)" class="inline-flex items-center rounded-md border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50"><?php echo $this->lang->line('delete'); ?></button>
							</td>
						</tr>
					</template>
				</tbody>
			</table>
		</div>

		<div class="mt-4 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
			<div class="w-full sm:w-72">
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('note'); ?></label>
				<input type="text" x-model="note" maxlength="250" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<div class="text-right">
				<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $this->lang->line('return_po_amount'); ?></div>
				<div class="text-2xl font-bold text-gray-900">₦<span x-text="money(returnTotal())"></span></div>
			</div>
		</div>

		<div class="mt-4 flex justify-end">
			<button type="button" @click="submit()" :disabled="saving" class="rounded-lg bg-accent px-6 py-3 text-sm font-medium text-white hover:bg-accent-dark disabled:opacity-50">
				<span x-show="!saving"><?php echo $this->lang->line('submit'); ?></span>
				<span x-show="saving"><?php echo $this->lang->line('loading'); ?></span>
			</button>
		</div>
	</div>
</div>

<script>
	function returnPoForm() {
		return {
			base: '<?=base_url()?>',
			po_number: '',
			po: null,
			items: [],
			note: '',
			loading: false,
			saving: false,
			async retrieve() {
				if (!this.po_number.trim()) { Kyahi.alert('error', '<?php echo addslashes($this->lang->line('enter_po_number')); ?>'); return; }
				this.loading = true;
				try {
					const res = await fetch(this.base + 'purchase_order/get_po_json?po_number=' + encodeURIComponent(this.po_number.trim()), {
						headers: { 'X-Requested-With': 'XMLHttpRequest' }
					});
					const data = await res.json();
					if (data.success) {
						this.po = data.data;
						this.items = (data.data.items || []).map(function (it) {
							return { id: it.id, product_code: it.product_code, product_name: it.product_name, ordered_qty: Number(it.ordered_qty) || 0, cost: Number(it.cost) || 0, return_qty: 0 };
						});
					} else {
						this.po = null;
						this.items = [];
						Kyahi.alert('error', data.message || Kyahi.msg('unknown'));
					}
				} catch (e) { Kyahi.netError(e); }
				this.loading = false;
			},
			returnTotal() {
				return this.items.reduce(function (s, it) { return s + (Number(it.cost) || 0) * (Number(it.return_qty) || 0); }, 0);
			},
			async removePoItem(item) {
				if (!confirm('<?php echo addslashes($this->lang->line('delete')); ?>?')) { return; }
				try {
					const res = await fetch(this.base + 'purchase_order/deletePOItem?po_item_id=' + item.id + '&po_id=' + this.po.id, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
					const data = await res.json();
					if (data.success) {
						Kyahi.alert('success', data.message);
						this.items = this.items.filter(function (e) { return e.id !== item.id; });
					} else {
						Kyahi.alert('error', data.message || Kyahi.msg('unknown'));
					}
				} catch (e) { Kyahi.netError(e); }
			},
			async submit() {
				if (!this.po) { Kyahi.alert('error', '<?php echo addslashes($this->lang->line('enter_po_number')); ?>'); return; }
				const selected = this.items.filter(function (it) { return Number(it.return_qty) > 0; });
				if (selected.length === 0) { Kyahi.alert('error', '<?php echo addslashes($this->lang->line('enter_return_qty')); ?>'); return; }

				const body = new URLSearchParams();
				body.set('po_number', this.po.po_number);
				body.set('orig_po_id', this.po.id);
				body.set('outlet', this.po.outlet_id);
				body.set('supplier', this.po.supplier_id);
				body.set('po_date', '<?php echo date('Y-m-d'); ?>');
				body.set('note', this.note);
				body.set('row_count', selected.length + 1);
				selected.forEach(function (it, idx) {
					const i = idx + 1;
					body.set('pcode_' + i, it.product_code);
					body.set('qty_' + i, it.return_qty);
					body.set('price_' + i, it.cost);
				});

				this.saving = true;
				try {
					const res = await fetch(this.base + 'purchase_order/insertReturnPO', {
						method: 'POST',
						body: body,
						headers: { 'X-Requested-With': 'XMLHttpRequest' }
					});
					const data = await res.json();
					if (data.success) {
						Kyahi.alert('success', data.message);
						setTimeout(function () { window.location.href = data.redirect || '<?=base_url()?>purchase_order/return_po_view'; }, 2000);
					} else {
						Kyahi.alert('error', data.message || Kyahi.msg('unknown'));
					}
				} catch (e) { Kyahi.netError(e); }
				this.saving = false;
			},
			money(v) {
				return Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
			}
		};
	}
</script>

<?php
    require_once 'includes/tailwind_footer.php';
?>
