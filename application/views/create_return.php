<?php
    require_once 'includes/tailwind_header.php';

    /*
     * CREATE RETURN ORDER
     *
     * Retrieve the sale receipt first, then PICK ONLY the goods coming back: the
     * receipt's items are searchable but are not listed as a return by default, so a
     * customer bringing one item back never turns into a refund of the whole invoice.
     *
     * The return list below the search box is exactly what gets submitted.
     */
?>

<div class="w-full" x-data="returnForm()">
	<div class="mb-6">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $lang_create_return_order; ?></h1>
	</div>

	<!-- Invoice lookup -->
	<div class="mb-6 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
		<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('enter_receipt_id'); ?></label>
		<div class="flex gap-2">
			<input type="text" x-model="sale_id" @keydown.enter="retrieve()" placeholder="<?php echo $this->lang->line('enter_receipt_id'); ?>"
				class="w-full max-w-sm rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gray-500 focus:outline-none" />
			<button type="button" @click="retrieve()" :disabled="loading" class="rounded-lg bg-accent px-5 py-2.5 text-sm font-medium text-white hover:bg-accent-dark disabled:opacity-50">
				<span x-show="!loading"><?php echo $this->lang->line('search'); ?></span>
				<span x-show="loading"><?php echo $this->lang->line('loading'); ?></span>
			</button>
		</div>
	</div>

	<!-- Retrieved invoice. x-if, not x-show: nothing inside is evaluated until an
	     invoice is actually loaded, so the empty state cannot throw. -->
	<template x-if="order">
		<div class="mb-6 space-y-4">
			<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
				<div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
					<div>
						<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_customer; ?></div>
						<div class="mt-1 text-sm font-semibold text-gray-900" x-text="order.customer_name"></div>
					</div>
					<div>
						<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_outlets; ?></div>
						<div class="mt-1 text-sm font-semibold text-gray-900" x-text="order.outlet_name"></div>
					</div>
					<div>
						<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_grand_total; ?></div>
						<div class="mt-1 text-sm font-bold text-gray-900">₦<span x-text="money(order.grandtotal)"></span></div>
					</div>
				</div>
			</div>

		<!-- Pick the items coming back -->
		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<h2 class="text-sm font-semibold text-gray-900"><?php echo $lang_pick_return_items; ?></h2>
			<p class="mt-1 text-xs text-gray-500"><?php echo $lang_pick_return_items_help; ?></p>

			<div class="relative mt-3 w-full max-w-md">
				<input type="text" x-model="term" @input="open = true" @focus="open = true" @keydown.escape="open = false"
					placeholder="<?php echo $lang_search_sold_items; ?>" autocomplete="off"
					class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gray-500 focus:outline-none" />

				<ul x-show="open && matches().length" x-cloak class="absolute z-50 mt-1 max-h-64 w-full overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-lg">
					<template x-for="p in matches()" :key="p.product_code">
						<li @click="addItem(p)" class="flex cursor-pointer items-center justify-between gap-3 px-3 py-2 text-sm hover:bg-gray-100">
							<span class="min-w-0">
								<span class="font-medium text-gray-900" x-text="p.product_name"></span>
								<span class="ms-2 text-xs text-gray-500" x-text="'(' + p.product_code + ')'"></span>
							</span>
							<span class="shrink-0 text-xs text-gray-500" x-text="soldLabel(p)"></span>
						</li>
					</template>
				</ul>

				<p x-show="term.trim() && matches().length === 0" x-cloak class="mt-2 text-xs text-gray-500"><?php echo $lang_no_match_found; ?></p>
			</div>
		</div>

		<!-- The return list: only what was picked -->
		<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
			<div class="overflow-x-auto">
				<table class="min-w-full divide-y divide-gray-200 text-sm">
					<thead class="bg-gray-50 text-left">
						<tr>
							<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_product_code; ?></th>
							<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_product_name; ?></th>
							<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_sold; ?></th>
							<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('price'); ?></th>
							<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_return_quantity; ?></th>
							<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_condition; ?></th>
							<th class="px-4 py-3"></th>
						</tr>
					</thead>
					<tbody class="divide-y divide-gray-100">
						<template x-for="(it, idx) in items" :key="it.product_code">
							<tr>
								<td class="px-4 py-3 font-medium text-gray-900" x-text="it.product_code"></td>
								<td class="px-4 py-3 text-gray-900" x-text="it.product_name"></td>
								<td class="px-4 py-3 text-gray-500" x-text="it.qty"></td>
								<td class="px-4 py-3 text-gray-900">₦<span x-text="money(it.price)"></span></td>
								<td class="px-4 py-3">
									<input type="number" min="0" step="0.01" :max="it.qty" x-model.number="it.return_qty"
										class="w-24 rounded-lg border border-gray-300 px-2 py-1.5 text-sm focus:border-gray-500 focus:outline-none" />
								</td>
								<td class="px-4 py-3">
									<select x-model="it.condition" class="rounded-lg border border-gray-300 px-2 py-1.5 text-sm focus:border-gray-500 focus:outline-none">
										<option value="on"><?php echo $lang_good; ?></option>
										<option value=""><?php echo $this->lang->line('not_good'); ?></option>
									</select>
								</td>
								<td class="px-4 py-3 text-right">
									<button type="button" @click="removeItem(idx)" class="rounded px-2 py-1 text-xs font-medium text-red-600 hover:bg-red-50"><?php echo $this->lang->line('remove'); ?></button>
								</td>
							</tr>
						</template>
						<tr x-show="items.length === 0">
							<td colspan="7" class="px-4 py-8 text-center text-gray-400"><?php echo $lang_pick_return_items_help; ?></td>
						</tr>
					</tbody>
				</table>
			</div>
		</div>

		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
				<div class="w-full sm:w-72">
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_remark; ?></label>
					<textarea x-model="remark" rows="2" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none"></textarea>
				</div>
				<div class="text-right">
					<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_refund_amount; ?></div>
					<div class="text-2xl font-bold text-gray-900">₦<span x-text="money(refundSubtotal())"></span></div>
					<div class="mt-0.5 text-xs text-gray-500"><span x-text="items.length"></span> <?php echo $this->lang->line('total_items'); ?></div>
				</div>
			</div>

			<div class="mt-4 flex justify-end">
				<button type="button" @click="submit()" :disabled="saving" class="rounded-lg bg-accent px-6 py-3 text-sm font-medium text-white hover:bg-accent-dark disabled:opacity-50">
					<span x-show="!saving"><?php echo $lang_submit; ?></span>
					<span x-show="saving"><?php echo $this->lang->line('loading'); ?></span>
				</button>
			</div>
		</div>
	</template>
</div>

<script>
	function returnForm() {
		return {
			base: '<?=base_url()?>',
			sale_id: '',
			order: null,
			// ONLY the goods picked from the search box — never the whole invoice.
			items: [],
			term: '',
			open: false,
			remark: '',
			loading: false,
			saving: false,

			// What the receipt actually sold, filtered by the search term.
			matches() {
				if (!this.order) { return []; }
				const sold = this.order.items || [];
				const t = String(this.term || '').trim().toLowerCase();
				if (!t) { return sold; }

				return sold.filter(function (it) {
					return String(it.product_name || '').toLowerCase().indexOf(t) !== -1
						|| String(it.product_code || '').toLowerCase().indexOf(t) !== -1;
				});
			},

			addItem(p) {
				const already = this.items.filter(function (it) { return it.product_code === p.product_code; });
				if (already.length > 0) {
					Kyahi.alert('error', '<?php echo addslashes($lang_already_on_return); ?>');
					this.term = '';
					this.open = false;
					return;
				}

				const soldQty = Number(p.qty) || 0;
				this.items.push({
					product_code: p.product_code,
					product_name: p.product_name,
					price: p.price,
					qty: p.qty,
					// One unit back is the usual case; the operator adjusts from there.
					return_qty: soldQty > 1 ? 1 : soldQty,
					condition: 'on'
				});
				this.term = '';
				this.open = false;
			},

			removeItem(idx) {
				this.items.splice(idx, 1);
			},

			soldLabel(p) {
				return '<?php echo addslashes($lang_sold); ?>: ' + p.qty;
			},

			async retrieve() {
				if (!this.sale_id.trim()) { Kyahi.alert('error', '<?php echo $this->lang->line('enter_receipt_id'); ?>'); return; }
				this.loading = true;
				try {
					const res = await fetch(this.base + 'returnorder/get_invoice_json?id=' + this.sale_id.trim(), {
						headers: { 'X-Requested-With': 'XMLHttpRequest' }
					});
					const data = await res.json();
					if (data.success) {
						this.order = data.data;
						// Nothing is on the return list until it is searched for and picked.
						this.items = [];
						this.term = '';
						this.open = false;
					} else {
						this.order = null;
						this.items = [];
						Kyahi.alert('error', data.message || Kyahi.msg('unknown'));
					}
				} catch (e) { Kyahi.netError(e); }
				this.loading = false;
			},

			refundSubtotal() {
				return this.items.reduce(function (s, it) { return s + (Number(it.price) || 0) * (Number(it.return_qty) || 0); }, 0);
			},

			async submit() {
				if (!this.order) { Kyahi.alert('error', '<?php echo addslashes($this->lang->line('enter_receipt_id')); ?>'); return; }
				const items = this.items.filter(function (it) { return Number(it.return_qty) > 0; });
				if (items.length === 0) { Kyahi.alert('error', '<?php echo addslashes($lang_pick_at_least_one); ?>'); return; }

				// A return can never exceed what that receipt sold.
				const tooMany = items.filter(function (it) { return Number(it.return_qty) > Number(it.qty); });
				if (tooMany.length > 0) {
					Kyahi.alert('error', '<?php echo addslashes($lang_return_qty_exceeds_sold); ?>');
					return;
				}

				if (!confirm('<?php echo addslashes($this->lang->line('are_you_confirm_return')); ?>')) return;

				const subtotal = this.refundSubtotal();
				const body = new URLSearchParams();
				body.set('customer', this.order.customer_id);
				body.set('remark', this.remark);
				body.set('refund_amt', subtotal);
				body.set('refund_tax', '0');
				body.set('refund_grand', subtotal);
				body.set('row_count', items.length + 1);
				items.forEach(function (it, idx) {
					const i = idx + 1;
					body.set('pcode_' + i, it.product_code);
					body.set('qty_' + i, it.return_qty);
					body.set('cond_' + i, it.condition);
				});

				this.saving = true;
				try {
					const res = await fetch(this.base + 'returnorder/insertReturnOrder', {
						method: 'POST',
						body: body,
						headers: { 'X-Requested-With': 'XMLHttpRequest' }
					});
					const data = await res.json();
					if (data.success) {
						Kyahi.alert('success', data.message);
						setTimeout(function () { window.location.href = data.redirect; }, 2000);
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
    require_once 'includes/alert.php';
    require_once 'includes/tailwind_footer.php';
?>
