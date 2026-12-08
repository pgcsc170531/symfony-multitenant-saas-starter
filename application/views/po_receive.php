<?php
    require_once 'includes/tailwind_header.php';
    require_once 'includes/alert.php';

    $poDtaData = $this->Constant_model->getDataOneColumn('purchase_order', 'id', $id);

    if (count($poDtaData) == 0) {
        redirect(base_url());
    }

    $po_numb = $poDtaData[0]->po_number;
    $po_outlet_id = $poDtaData[0]->outlet_id;
    $po_note = $poDtaData[0]->note;
    $po_status = $poDtaData[0]->status;
    $po_outlet_name = $poDtaData[0]->outlet_name;
    $po_supplier_name = $poDtaData[0]->supplier_name;

    $lang_receive_from_supplier = $this->lang->line('receive_from_supplier');
    $lang_ordered_qty = $this->lang->line('ordered_quantity');
    $lang_received_qty = $this->lang->line('received_quantity');
    $lang_each_cost = $this->lang->line('each_cost');
    $lang_sales_price = $this->lang->line('sales_price');
    $lang_wholesale_price = $this->lang->line('wholesale_price');
    $lang_exp_date = $this->lang->line('exp_date');
    $lang_return_change = $this->lang->line('return_change');
    $lang_purchase_order_status = $this->lang->line('purchase_order_status');
    $lang_created = $this->lang->line('created');
    $lang_sent_to_supplier = $this->lang->line('sent_to_supplier');
    $lang_received_from_supplier = $this->lang->line('received_from_supplier');
    $lang_print_purchase_order = $this->lang->line('print_purchase_order');
    $lang_discount_amount = $this->lang->line('discount_amount');
    $lang_totat_payable = $this->lang->line('totat_payable');
    $lang_tax = $this->lang->line('tax');

    // Build the items array (JSON-safe, embedded in a script variable).
    $show_wholesale = isset($show_wholesale) ? $show_wholesale : false;
    $itemsArr = array();
    $poItemData = $this->Constant_model->getDataOneColumnSortColumn('purchase_order_items', 'po_id', $id, 'id', 'ASC');
    foreach ($poItemData as $it) {
        $pn = $this->db->query("SELECT name, purchase_price, retail_price, wholesale_price FROM products WHERE code = '{$it->product_code}'")->row();
        $itemsArr[] = array(
            'id'          => $it->id,
            'pcode'       => $it->product_code,
            'name'        => $pn ? $pn->name : '',
            'ordered_qty' => $it->ordered_qty,
            'qty'         => ($it->received_qty != 0) ? $it->received_qty : $it->ordered_qty,
            'cost'        => ($it->cost != 0) ? $it->cost : ($pn ? $pn->purchase_price : 0),
            'price'       => ($it->price != 0) ? $it->price : ($pn ? $pn->retail_price : 0),
            'wholesale'   => (isset($it->wholesale_price) && $it->wholesale_price != 0) ? $it->wholesale_price : ($pn ? $pn->wholesale_price : 0),
            'exp_date'    => isset($it->exp_date) ? $it->exp_date : '',
        );
    }
?>
<script>
	window.PO_ITEMS = <?php echo json_encode($itemsArr); ?>;
</script>

<div class="w-full" x-data="{
		items: window.PO_ITEMS,
		discount: 0,
		return_change: 0,
		dbtax: '<?php echo $tax; ?>',
		subTotal: 0,
		taxTotal: 0,
		grandTotal: 0,
		loading: false,
		// Were these items paid? Asked only when receiving posted a payable.
		settleOpen: false,
		settling: false,
		payable: { po_id: 0, po_number: '', supplier_name: '', amount: 0 },
		payMethod: '',
		payDate: '<?php echo $today; ?>',
		payNote: '',
		receipt: null,
		money(v) {
			const n = Number(String(v === null || v === undefined ? 0 : v).replace(/,/g, ''));
			return (isNaN(n) ? 0 : n).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
		},
		calcTotals() {
			let gross = 0;
			this.items.forEach(function (it) { gross += (parseFloat(it.qty) || 0) * (parseFloat(it.cost) || 0); });
			gross -= (parseFloat(this.discount) || 0);
			const pct = parseFloat(this.dbtax) || 0;
			this.taxTotal = gross * (pct / 100);
			this.subTotal = gross - this.taxTotal;
			this.grandTotal = gross;
		},
		async submit() {
			// Client-side guard: every received item must have cost + sales price.
			const missingCost = this.items.filter(function (it) { return (parseFloat(it.qty) || 0) > 0 && (parseFloat(it.cost) || 0) <= 0; });
			if (missingCost.length > 0) {
				Kyahi.alert('error', '<?php echo $this->lang->line('enter_cost_price'); ?>');
				return;
			}
			const missingPrice = this.items.filter(function (it) { return (parseFloat(it.qty) || 0) > 0 && (parseFloat(it.price) || 0) <= 0; });
			if (missingPrice.length > 0) {
				Kyahi.alert('error', '<?php echo $this->lang->line('enter_sales_price'); ?>');
				return;
			}

			this.loading = true;
			const form = this.$refs.poForm;
			const fd = new URLSearchParams(new FormData(form));
			try {
				const res = await fetch(form.action, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
				const data = await res.json();
				if (!data.success) {
					Kyahi.alert('error', data.message);
					this.loading = false;
					return;
				}

				Kyahi.alert('success', data.message);

				// The goods are in AND the order is now owed for: ask how it was paid.
				// Nothing owed (a partial receive, or a shop with no supplier ledger yet)
				// goes straight back to the list as before.
				if (data.data && Number(data.data.payable_amount) > 0) {
					this.payable = {
						po_id: Number(data.data.po_id) || 0,
						po_number: data.data.po_number || '',
						supplier_name: data.data.supplier_name || '',
						amount: Number(data.data.payable_amount)
					};
					this.settleOpen = true;
					this.loading = false;
					window.scrollTo({ top: 0, behavior: 'smooth' });
					return;
				}

				setTimeout(function () { window.location.href = '<?=base_url()?>purchase_order/po_view'; }, 1500);
			} catch (e) { Kyahi.netError(e); }
			this.loading = false;
		},
		backToList() {
			window.location.href = '<?=base_url()?>purchase_order/po_view';
		},
		// Nothing paid yet: the payable stays open and management settles it from the
		// supplier ledger whenever the money actually moves.
		settleLater() {
			this.settleOpen = false;
			this.backToList();
		},
		async payNow() {
			if (this.settling) { return; }
			this.settling = true;
			try {
				const body = new URLSearchParams();
				body.set('id', this.payable.po_id);
				body.set('payment_method_id', this.payMethod);
				body.set('payment_date', this.payDate);
				body.set('note', this.payNote);

				const res = await fetch('<?=base_url()?>purchase_order/settleReceivedPO', {
					method: 'POST',
					body: body,
					headers: { 'X-Requested-With': 'XMLHttpRequest' }
				});
				const data = await res.json();

				if (data && data.success) {
					this.receipt = (data.data && data.data.receipt) ? data.data.receipt : null;
					Kyahi.alert('success', data.message);
				} else {
					Kyahi.alert('error', (data && data.message) ? data.message : 'Error');
				}
			} catch (e) { Kyahi.netError(e); }
			this.settling = false;
		}
	}" x-init="calcTotals()">
	<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
		<h1 class="text-2xl font-semibold text-gray-900"><?php echo $lang_receive_from_supplier; ?></h1>
		<div class="flex gap-2">
			<a href="<?=base_url()?>purchase_order/exportPurchaseOrder?id=<?php echo $id; ?>" target="_blank" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_print_purchase_order; ?></a>
			<a href="<?=base_url()?>purchase_order/po_view" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_back; ?></a>
		</div>
	</div>

	<form x-ref="poForm" action="<?=base_url()?>purchase_order/ReceiveItemsPO" method="post" @submit.prevent="submit()" class="space-y-4">
		<input type="hidden" name="id" value="<?php echo $id; ?>" />
		<input type="hidden" name="outlet_id" value="<?php echo $po_outlet_id; ?>" />
		<input type="hidden" name="discount" :value="discount" />
		<input type="hidden" name="subTotal" :value="subTotal" />
		<input type="hidden" name="tax" :value="taxTotal" />
		<input type="hidden" name="grandTotal" :value="grandTotal" />
		<input type="hidden" name="return_change" :value="return_change" />
		<input type="hidden" name="dbtax" :value="dbtax" />

		<div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
			<div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
				<div><span class="text-sm text-gray-500"><?php echo $lang_purchase_order_number; ?></span><div class="font-medium text-gray-900"><?php echo $po_numb; ?></div></div>
				<div><span class="text-sm text-gray-500"><?php echo $lang_outlets; ?></span><div class="font-medium text-gray-900"><?php echo $po_outlet_name; ?></div></div>
				<div><span class="text-sm text-gray-500"><?php echo $lang_suppliers; ?></span><div class="font-medium text-gray-900"><?php echo $po_supplier_name; ?></div></div>
				<div><span class="text-sm text-gray-500"><?php echo $lang_note; ?></span><div class="font-medium text-gray-900"><?php echo $po_note; ?></div></div>
				<div><span class="text-sm text-gray-500"><?php echo $lang_purchase_order_status; ?></span><div class="font-medium <?php echo $po_status == '3' ? 'text-green-700' : 'text-amber-600'; ?>">
					<?php if ($po_status == '1') { echo $lang_created; } elseif ($po_status == '2') { echo $lang_sent_to_supplier; } elseif ($po_status == '3') { echo $lang_received_from_supplier; } ?>
				</div></div>
			</div>
		</div>

		<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
			<div class="overflow-x-auto">
				<table class="min-w-full divide-y divide-gray-200 text-sm">
					<thead class="bg-gray-50 text-left">
						<tr>
							<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_product_code; ?></th>
							<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_product_name; ?></th>
							<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_ordered_qty; ?></th>
							<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_received_qty; ?></th>
							<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_each_cost; ?> (<?php echo $currency; ?>)</th>
							<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_sales_price; ?> (<?php echo $currency; ?>)</th>
						<?php if ($show_wholesale) { ?>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_wholesale_price; ?> (<?php echo $currency; ?>)</th>
						<?php } ?>
						<?php if ($show_expiry) { ?>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_exp_date; ?></th>
						<?php } ?>
						</tr>
					</thead>
					<tbody class="divide-y divide-gray-100">
						<template x-for="(item, i) in items" :key="item.id">
							<tr>
								<td class="px-4 py-3 text-gray-900" x-text="item.pcode"></td>
								<td class="px-4 py-3 text-gray-600" x-text="item.name"></td>
								<td class="px-4 py-3 text-gray-600" x-text="item.ordered_qty"></td>
								<td class="px-4 py-3">
									<input type="number" step="0.01" min="0" :name="'receiveQty_' + item.id" x-model="item.qty" @input="calcTotals()" class="w-24 rounded-lg border border-gray-300 px-3 py-1.5 text-sm focus:border-gray-500 focus:outline-none" />
								</td>
								<td class="px-4 py-3">
									<input type="number" step="0.01" min="0" :name="'receiveCost_' + item.id" x-model="item.cost" @input="calcTotals()" class="w-28 rounded-lg border border-gray-300 px-3 py-1.5 text-sm focus:border-gray-500 focus:outline-none" />
								</td>
								<td class="px-4 py-3">
									<input type="number" step="0.01" min="0" :name="'receivePrice_' + item.id" x-model="item.price" class="w-28 rounded-lg border border-gray-300 px-3 py-1.5 text-sm focus:border-gray-500 focus:outline-none" />
								</td>
								<?php if ($show_wholesale) { ?>
								<td class="px-4 py-3">
									<input type="number" step="0.01" min="0" :name="'receiveWholesale_' + item.id" x-model="item.wholesale" class="w-28 rounded-lg border border-gray-300 px-3 py-1.5 text-sm focus:border-gray-500 focus:outline-none" />
								</td>
								<?php } ?>
								<?php if ($show_expiry) { ?>
								<td class="px-4 py-3">
									<input type="date" :name="'receiveExp_' + item.id" x-model="item.exp_date" class="w-36 rounded-lg border border-gray-300 px-3 py-1.5 text-sm focus:border-gray-500 focus:outline-none" />
								</td>
								<?php } ?>
							</tr>
						</template>
						<tr x-show="items.length === 0">
							<td colspan="<?php echo 6 + ($show_wholesale ? 1 : 0) + ($show_expiry ? 1 : 0); ?>" class="px-4 py-6 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
						</tr>
					</tbody>
				</table>
			</div>
		</div>

		<div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
			<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_discount_amount; ?> (<?php echo $currency; ?>)</label>
					<input type="number" step="0.01" min="0" x-model="discount" @input="calcTotals()" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_return_change; ?> (<?php echo $currency; ?>)</label>
					<input type="number" step="0.01" min="0" x-model="return_change" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_tax; ?> (<?php echo $tax; ?>%)</label>
					<input type="text" :value="taxTotal.toFixed(2)" readonly class="w-full rounded-lg border border-gray-300 bg-gray-100 px-3 py-2 text-sm focus:outline-none" />
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_total; ?> (<?php echo $currency; ?>)</label>
					<input type="text" :value="subTotal.toFixed(2)" readonly class="w-full rounded-lg border border-gray-300 bg-gray-100 px-3 py-2 text-sm focus:outline-none" />
				</div>
				<div class="sm:col-span-2">
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_totat_payable; ?> (<?php echo $currency; ?>)</label>
					<input type="text" :value="grandTotal.toFixed(2)" readonly class="w-full rounded-lg border border-gray-300 bg-gray-100 px-3 py-2 text-sm font-bold text-gray-900 focus:outline-none" />
				</div>
			</div>

			<div class="mt-5 flex justify-end">
				<button type="submit" :disabled="loading" class="rounded-lg bg-accent px-5 py-2.5 text-sm font-medium text-white hover:bg-accent-dark disabled:opacity-60">
					<span x-show="!loading"><?php echo $lang_receive; ?></span>
					<span x-show="loading"><?php echo $this->lang->line('please_wait'); ?></span>
				</button>
			</div>
		</div>
	</form>

	<!-- Were these items paid? — asked once the receive has posted a payable.
	     "Paid in full now" settles the supplier ledger for this order on the spot;
	     "not paid" leaves the balance open for management. -->
	<div x-show="settleOpen" x-cloak class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/40 p-4 sm:items-center">
		<div class="w-full max-w-lg rounded-xl border border-gray-200 bg-white p-6 shadow-xl">
			<div x-show="!receipt">
				<h2 class="text-lg font-semibold text-gray-900"><?php echo $lang_paid_question; ?></h2>
				<p class="mt-1 text-sm text-gray-500">
					PO <span class="font-medium text-gray-700" x-text="payable.po_number"></span>
					<span x-show="payable.supplier_name"> &middot; <span x-text="payable.supplier_name"></span></span>
				</p>

				<div class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3">
					<div class="text-xs font-medium uppercase tracking-wide text-amber-800"><?php echo $lang_totat_payable; ?></div>
					<div class="mt-1 text-2xl font-bold text-amber-800"><?php echo $currency; ?> <span x-text="money(payable.amount)"></span></div>
					<div class="mt-1 text-xs text-amber-700"><?php echo $lang_paid_question_help; ?></div>
				</div>

				<div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_payment_method; ?></label>
						<select x-model="payMethod" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
							<option value="">&mdash;</option>
							<?php foreach ($payment_methods as $pm) { ?>
							<option value="<?php echo $pm->id; ?>"><?php echo htmlspecialchars($pm->name); ?></option>
							<?php } ?>
						</select>
					</div>
					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_payment_date; ?></label>
						<input type="date" x-model="payDate" max="<?php echo $today; ?>"
							class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
					</div>
					<div class="sm:col-span-2">
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_note; ?></label>
						<input type="text" x-model="payNote" maxlength="200" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
					</div>
				</div>

				<div class="mt-5 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
					<button type="button" @click="settleLater()" class="rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_not_paid_later; ?></button>
					<button type="button" @click="payNow()" :disabled="settling" class="rounded-lg bg-accent px-5 py-2.5 text-sm font-medium text-white hover:bg-accent-dark disabled:opacity-60">
						<span x-show="!settling"><?php echo $lang_paid_in_full; ?></span>
						<span x-show="settling"><?php echo $this->lang->line('please_wait'); ?></span>
					</button>
				</div>
			</div>

			<!-- Paid: show what was recorded and offer the slip -->
			<div x-show="receipt" x-cloak>
				<h2 class="text-lg font-semibold text-gray-900"><?php echo $lang_paid_in_full; ?></h2>
				<div class="mt-3 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-900">
					<div class="font-semibold" x-text="receipt ? receipt.reference : ''"></div>
					<div class="mt-1 flex justify-between"><span><?php echo $lang_amount; ?></span><span class="font-semibold" x-text="money(receipt ? receipt.amount_paid : 0)"></span></div>
					<div class="mt-0.5 flex justify-between"><span><?php echo $this->lang->line('outstanding_balance'); ?></span><span class="font-semibold" x-text="money(receipt ? receipt.balance : 0)"></span></div>
					<div class="mt-0.5 flex justify-between"><span><?php echo $lang_payment_date; ?></span><span class="font-semibold" x-text="receipt ? receipt.payment_date : ''"></span></div>
				</div>
				<div class="mt-4 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
					<a :href="receipt ? receipt.receipt_url : '#'" target="_blank" rel="noopener" class="rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-center text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_print; ?></a>
					<button type="button" @click="backToList()" class="rounded-lg bg-accent px-5 py-2.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_done; ?></button>
				</div>
			</div>
		</div>
	</div>
</div>

<?php
    require_once 'includes/tailwind_footer.php';
?>
