<?php
    require_once 'includes/tailwind_header.php';
    require_once 'includes/alert.php';
?>
<div class="w-full" x-data="editSale()">
	<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
		<div>
			<h1 class="text-2xl font-semibold text-gray-900">Edit Sale #<?php echo $order->id; ?></h1>
			<p class="mt-1 text-sm text-gray-500"><?php echo htmlspecialchars($order->customer_name); ?> · <?php echo htmlspecialchars($order->outlet_name); ?> · <?php echo $order->ordered_datetime; ?> · <?php echo ucfirst($order->payment_method_name); ?></p>
		</div>
		<div class="flex gap-2">
			<a href="<?=base_url()?>pos/view_invoice?id=<?php echo $order->id; ?>" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Cancel</a>
			<button type="button" @click="submit()" class="rounded-lg bg-accent px-4 py-2 text-sm font-medium text-white hover:bg-accent-dark">Save changes</button>
		</div>
	</div>

	<?php if ($was_paid) { ?>
	<div class="mb-4 rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-800">This sale is <strong>already paid</strong>. Saving an edit will move the customer's balance by the difference — see <em>Balance impact</em> below.</div>
	<?php } ?>

	<form x-ref="frm" action="<?=base_url()?>pos/updateSale" method="post" @submit.prevent="submit()">
		<input type="hidden" name="order_id" :value="<?php echo (int) $order->id; ?>" />
		<input type="hidden" name="row_count" :value="items.length + 1" />
		<template x-for="(it, i) in items" :key="it.pcode + '-' + i">
			<div>
				<input type="hidden" :name="'pcode_' + (i + 1)" :value="it.pcode" />
				<input type="hidden" :name="'price_' + (i + 1)" :value="it.price" />
				<input type="hidden" :name="'qty_' + (i + 1)" :value="it.qty" />
			</div>
		</template>

		<div class="rounded-xl border border-gray-200 bg-white shadow-sm">
			<div class="border-b border-gray-100 p-4">
				<label class="mb-1 block text-sm font-medium text-gray-700">Add product</label>
				<div class="relative max-w-md">
					<input type="text" x-model="prodSearch" @input="onProdInput()" @focus="focusProd()" @keydown.enter.prevent="addByTyped()" @keydown.escape="closeProdResults()"
						placeholder="Search product by name or code"
						class="w-full rounded-lg border border-gray-400 px-3 py-2 text-sm focus:border-gray-600 focus:outline-none" />
					<!--
					  Same behaviour as the POS screen: results are matched word-by-word against the
					  product NAME or CODE, de-duplicated by code (Alpine's keyed x-for needs unique
					  keys), ranked exact-code-first and capped at 10 rows.
					-->
					<ul x-show="prodResults.length > 0" x-cloak @click.outside="closeProdResults()"
						class="absolute left-0 right-0 top-full z-20 mt-1 max-h-72 overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-xl">
						<template x-for="p in prodResults" :key="p.code">
							<li>
								<button type="button" @mousedown.prevent="selectProd(p)" @click.stop
									class="block w-full border-b border-gray-100 px-3 py-2 text-left text-sm last:border-0 hover:bg-gray-100">
									<span class="font-medium text-gray-800" x-text="p.name"></span>
									<span class="ml-1 text-xs text-gray-500">[<span x-text="p.code"></span>] <span x-text="p.category"></span> · <span x-text="money(p.price)"></span></span>
								</button>
							</li>
						</template>
					</ul>
				</div>
				<p class="mt-1 text-xs text-gray-500">Type part of the name or the code - matches appear as you type, press Enter to add the first match.</p>
			</div>

			<div class="overflow-x-auto">
				<table class="min-w-full divide-y divide-gray-200 text-sm">
					<thead class="bg-gray-50 text-left">
						<tr>
							<th class="px-4 py-3 font-medium text-gray-600">Product</th>
							<th class="px-4 py-3 text-center font-medium text-gray-600">Qty</th>
							<th class="px-4 py-3 text-right font-medium text-gray-600">Price</th>
							<th class="px-4 py-3 text-right font-medium text-gray-600">Line total</th>
							<th class="px-4 py-3 text-center font-medium text-gray-600">X</th>
						</tr>
					</thead>
					<tbody class="divide-y divide-gray-100">
						<template x-for="(it, i) in items" :key="it.pcode + '-' + i">
							<tr>
								<td class="px-4 py-3">
									<p class="font-medium text-gray-900" x-text="it.name"></p>
									<p class="text-xs text-gray-500" x-text="it.pcode"></p>
								</td>
								<td class="px-4 py-3">
									<div class="flex items-center justify-center gap-1">
										<button type="button" @click="minus(i)" class="h-7 w-7 rounded bg-gray-200 text-base text-gray-700 hover:bg-gray-300">−</button>
										<input type="text" inputmode="numeric" x-model.number="it.qty" @focus="$event.target.select()" @change="setQty(i, it.qty)" class="w-14 rounded border border-gray-300 px-1 py-0.5 text-center" />
										<button type="button" @click="plus(i)" class="h-7 w-7 rounded bg-gray-200 text-base text-gray-700 hover:bg-gray-300">+</button>
									</div>
								</td>
								<td class="px-4 py-3">
									<div class="flex items-center justify-end gap-1">
										<template x-if="allowPriceAdjust">
											<button type="button" @click="priceDown(i)" class="h-7 w-7 rounded bg-gray-200 text-base text-gray-700 hover:bg-gray-300">−</button>
										</template>
										<input type="text" inputmode="decimal" :readonly="!allowPriceAdjust" x-model.number="it.price" @focus="$event.target.select()" @change="setPrice(i, it.price)" class="w-20 rounded border border-gray-300 px-1 py-0.5 text-right" />
										<template x-if="allowPriceAdjust">
											<button type="button" @click="priceUp(i)" class="h-7 w-7 rounded bg-gray-200 text-base text-gray-700 hover:bg-gray-300">+</button>
										</template>
									</div>
								</td>
								<td class="px-4 py-3 text-right font-semibold text-gray-900" x-text="money((parseFloat(it.price)||0) * (parseFloat(it.qty)||0))"></td>
								<td class="px-4 py-3 text-center">
									<button type="button" @click="removeItem(i)" class="text-base font-bold text-red-600 hover:text-red-800">✕</button>
								</td>
							</tr>
						</template>
						<tr x-show="items.length === 0">
							<td colspan="5" class="px-4 py-6 text-center text-gray-400">No items. Add a product above.</td>
						</tr>
					</tbody>
				</table>
			</div>

			<div class="border-t border-gray-200 px-4 py-3 text-right text-sm">
				<p class="text-gray-600">Items: <span class="font-semibold text-gray-900" x-text="totalItems()"></span></p>
				<p class="mt-1 text-gray-600">Subtotal: <?php echo htmlspecialchars($currency); ?><span x-text="money(subtotal())"></span></p>
				<p class="mt-1 text-gray-600">Discount: <?php echo htmlspecialchars($currency); ?><span x-text="money(discountAmt())"></span></p>
				<p class="mt-1 text-gray-600">Tax: <?php echo htmlspecialchars($currency); ?><span x-text="money(taxAmt())"></span></p>
				<p class="mt-1 text-base font-semibold text-gray-900">New total: <?php echo htmlspecialchars($currency); ?><span x-text="money(newTotal())"></span></p>
			</div>
		</div>

		<!-- Balance impact + settlement -->
		<div class="mt-4 rounded-xl border border-gray-200 bg-white shadow-sm" x-show="items.length > 0">
			<div class="border-b border-gray-100 px-4 py-3">
				<h2 class="text-sm font-semibold uppercase tracking-wide text-gray-500">Balance impact</h2>
			</div>

			<div class="grid gap-4 p-4 sm:grid-cols-4">
				<div>
					<p class="text-xs uppercase tracking-wide text-gray-500">Old total</p>
					<p class="mt-1 text-lg font-semibold text-gray-900"><?php echo htmlspecialchars($currency); ?><span x-text="money(oldGrandtotal)"></span></p>
				</div>
				<div>
					<p class="text-xs uppercase tracking-wide text-gray-500">Already paid</p>
					<p class="mt-1 text-lg font-semibold text-gray-900"><?php echo htmlspecialchars($currency); ?><span x-text="money(paidAmt)"></span></p>
				</div>
				<div>
					<p class="text-xs uppercase tracking-wide text-gray-500">New total</p>
					<p class="mt-1 text-lg font-semibold text-gray-900"><?php echo htmlspecialchars($currency); ?><span x-text="money(newTotal())"></span></p>
				</div>
				<div>
					<p class="text-xs uppercase tracking-wide text-gray-500">Difference</p>
					<p class="mt-1 text-lg font-bold" :class="diffClass()">
						<span x-text="difference() > 0 ? '+' : (difference() < 0 ? '-' : '')"></span><?php echo htmlspecialchars($currency); ?><span x-text="money(Math.abs(difference()))"></span>
					</p>
					<p class="text-xs text-gray-500" x-text="diffLabel()"></p>
				</div>
			</div>

			<!-- Increase on an already-paid sale -->
			<div x-show="wasPaid && difference() > 0" x-cloak class="mx-4 mb-4 rounded-lg border border-amber-200 bg-amber-50 p-3">
				<p class="text-sm font-medium text-amber-900">The new total is <strong>higher</strong>. How should the difference be settled?</p>
				<div class="mt-2 space-y-2">
					<label class="flex items-start gap-2 text-sm text-gray-800">
						<input type="radio" class="mt-0.5 h-4 w-4" :checked="settleMode === 'collect'" @change="settleMode = 'collect'" />
						<span>Collect the difference now at the counter
							<span class="block text-xs text-gray-500">Records a payment and keeps the sale fully paid.</span>
						</span>
					</label>
					<div x-show="settleMode === 'collect'" x-cloak class="ms-6">
						<select x-model="settleMethod" class="rounded-lg border border-gray-300 px-3 py-2 text-sm">
							<?php foreach ($paymentMethods as $pm) { ?>
							<option value="<?php echo (int) $pm->id; ?>"><?php echo htmlspecialchars($pm->name); ?></option>
							<?php } ?>
						</select>
					</div>
					<label class="flex items-start gap-2 text-sm text-gray-800">
						<input type="radio" class="mt-0.5 h-4 w-4" :checked="settleMode !== 'collect'" @change="settleMode = 'account'" />
						<span>Add the difference to the customer's balance
							<span class="block text-xs text-gray-500">The sale becomes partly unpaid; collect it later with Receive Payment.</span>
						</span>
					</label>
				</div>
			</div>

			<!-- Decrease on an already-paid sale -->
			<div x-show="wasPaid && difference() < 0" x-cloak class="mx-4 mb-4 rounded-lg border border-emerald-200 bg-emerald-50 p-3">
				<p class="text-sm font-medium text-emerald-900">The new total is <strong>lower</strong>. What should happen to the surplus?</p>
				<div class="mt-2 space-y-2">
					<label class="flex items-start gap-2 text-sm text-gray-800">
						<input type="radio" class="mt-0.5 h-4 w-4" :checked="settleMode !== 'refund'" @change="settleMode = 'credit'" />
						<span>Keep it as a customer credit
							<span class="block text-xs text-gray-500">Usable as a deposit on their next purchase.</span>
						</span>
					</label>
					<label class="flex items-start gap-2 text-sm text-gray-800">
						<input type="radio" class="mt-0.5 h-4 w-4" :checked="settleMode === 'refund'" @change="settleMode = 'refund'" />
						<span>Refund the difference in cash
							<span class="block text-xs text-gray-500">Reduces the amount recorded as paid on this sale.</span>
						</span>
					</label>
				</div>
			</div>

			<!-- Unpaid / debit sale -->
			<div x-show="!wasPaid && difference() !== 0" x-cloak class="mx-4 mb-4 rounded-lg border border-gray-200 bg-gray-50 p-3 text-sm text-gray-700">
				This sale was not fully paid, so the customer's outstanding balance will simply move by the difference.
			</div>
		</div>

		<input type="hidden" name="settle_mode" :value="settleMode" />
		<input type="hidden" name="settle_payment_method" :value="settleMethod" />
	</form>
</div>

<script>
	function editSale() {
		return {
			items: <?php echo json_encode($items); ?>,
			products: <?php echo json_encode($productList); ?>,
			allowPriceAdjust: <?php echo $allow_price_adjust ? 'true' : 'false'; ?>,
			currency: <?php echo json_encode($currency); ?>,
			taxPercent: <?php echo (float) $tax_percent; ?>,
			discountPct: <?php echo (float) ($discount_percentage !== '' ? $discount_percentage : 0); ?>,
			discountTotal: <?php echo (float) $discount_total; ?>,
			oldGrandtotal: <?php echo (float) $old_grandtotal; ?>,
			paidAmt: <?php echo (float) $old_paid_amt; ?>,
			wasPaid: <?php echo $was_paid ? 'true' : 'false'; ?>,
			settleMode: 'account',
			settleMethod: <?php echo !empty($paymentMethods) ? (int) $paymentMethods[0]->id : 1; ?>,
			prodSearch: '',
			prodResults: [],
			money(n) {
				return (parseFloat(n) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
			},
			discountAmt() {
				const gross = this.subtotal();
				if (this.discountPct > 0) { return this.round2(gross * (this.discountPct / 100)); }
				if (this.discountTotal > 0) { return this.round2(Math.min(this.discountTotal, gross)); }
				return 0;
			},
			round2(n) { return Math.round((parseFloat(n) || 0) * 100) / 100; },
			taxable() { return this.round2(this.subtotal() - this.discountAmt()); },
			taxAmt() { return this.round2(this.taxable() * (this.taxPercent / 100)); },
			newTotal() { return this.round2(this.taxable() + this.taxAmt()); },
			difference() { return this.round2(this.newTotal() - this.oldGrandtotal); },
			diffClass() {
				const d = this.difference();
				if (d > 0) { return 'text-red-600'; }
				if (d < 0) { return 'text-emerald-600'; }
				return 'text-gray-900';
			},
			diffLabel() {
				if (!this.wasPaid) { return this.difference() === 0 ? 'No change' : 'Balance adjusts automatically'; }
				const d = this.difference();
				if (d > 0) { return 'Customer owes this'; }
				if (d < 0) { return 'Customer is owed this'; }
				return 'No change';
			},
			subtotal() {
				return this.items.reduce(function (s, it) { return s + (parseFloat(it.price) || 0) * (parseFloat(it.qty) || 0); }, 0);
			},
			totalItems() {
				return this.items.reduce(function (s, it) { return s + (parseFloat(it.qty) || 0); }, 0);
			},
			plus(i) { const it = this.items[i]; it.qty = (parseFloat(it.qty) || 0) + 1; },
			minus(i) {
				const it = this.items[i];
				const n = (parseFloat(it.qty) || 0) - 1;
				if (n < 1) { Kyahi.alert('error', 'Minimum quantity is 1.'); return; }
				it.qty = n;
			},
			setQty(i, v) {
				const it = this.items[i];
				const n = parseFloat(v);
				it.qty = (isNaN(n) || n < 1) ? 1 : n;
			},
			priceUp(i) { const it = this.items[i]; it.price = (parseFloat(it.price) || 0) + 1; },
			priceDown(i) {
				const it = this.items[i];
				const n = (parseFloat(it.price) || 0) - 1;
				it.price = n < 0 ? 0 : n;
			},
			setPrice(i, v) {
				const it = this.items[i];
				const n = parseFloat(v);
				it.price = (isNaN(n) || n < 0) ? 0 : n;
			},
			removeItem(i) { this.items.splice(i, 1); },
			// One matcher for the add-product box, same rules as the POS screen: every word
			// typed must appear in the product NAME or in its CODE ("golden oats" finds
			// "Rolled Oats Golden Penny", "12" finds code 12).
			tokenMatch(name, code, term) {
				const t = String(term || '').toLowerCase().trim();
				if (!t) { return true; }
				const n = String(name || '').toLowerCase();
				const c = String(code || '').toLowerCase();
				const tokens = t.split(/\s+/);
				for (let i = 0; i < tokens.length; i++) {
					if (tokens[i] && n.indexOf(tokens[i]) === -1 && c.indexOf(tokens[i]) === -1) {
						return false;
					}
				}
				return true;
			},
			// De-duplicated by code: the dropdown uses :key="p.code", and an x-for with
			// duplicate keys desyncs Alpine and crashes the component.
			searchProducts(term) {
				const t = String(term || '').toLowerCase().trim();
				if (!t) { return []; }

				const hits = [];
				const seen = {};
				for (let i = 0; i < this.products.length; i++) {
					const p = this.products[i];
					const codeKey = String(p.code || '');
					if (seen[codeKey]) { continue; }
					if (!this.tokenMatch(p.name, p.code, t)) { continue; }
					seen[codeKey] = true;
					hits.push(p);
				}

				// Exact code first, then codes starting with the term, then name matches.
				const rank = function (code) {
					if (code === t) { return 0; }
					if (code.indexOf(t) === 0) { return 1; }
					return 2;
				};
				hits.sort(function (a, b) {
					return rank(String(a.code || '').toLowerCase()) - rank(String(b.code || '').toLowerCase());
				});

				return hits.slice(0, 10);
			},
			onProdInput() {
				this.prodResults = this.searchProducts(this.prodSearch);
			},
			closeProdResults() {
				if (this.prodResults.length > 0) { this.prodResults = []; }
			},
			focusProd() {
				// Unlike the POS scanner box we keep what was already typed and just re-open the list.
				this.prodResults = this.searchProducts(this.prodSearch);
			},
			selectProd(p) {
				const code = (p && p.code) ? p.code : '';
				if (!code) { return; }
				this.prodSearch = '';
				this.closeProdResults();
				this.addProduct(code);
			},
			addByTyped() {
				const typed = (this.prodSearch || '').trim();
				if (!typed) { return; }
				const typedLower = typed.toLowerCase();
				const exact = this.products.find(function (p) { return String(p.code).toLowerCase() === typedLower; });
				const results = this.searchProducts(typed);
				this.prodSearch = '';
				this.closeProdResults();
				if (exact) { this.addProduct(exact.code); return; }
				if (results.length > 0) { this.addProduct(results[0].code); return; }
				Kyahi.alert('error', 'No product matches "' + typed + '".');
			},
			addProduct(pcode) {
				const code = String(pcode || '');
				if (!code) { return; }
				const p = this.products.find((x) => String(x.code) === code);
				if (!p) {
					Kyahi.alert('error', 'Please check the product code and try again.');
					return;
				}
				const ex = this.items.find((x) => String(x.pcode) === code);
				if (ex) {
					ex.qty = (parseFloat(ex.qty) || 0) + 1;
				} else {
					this.items.push({ pcode: p.code, name: p.name, category: p.category || '', price: parseFloat(p.price) || 0, qty: 1 });
				}
			},
			submit() {
				if (this.items.length === 0) {
					Kyahi.alert('error', 'A sale must have at least one item.');
					return;
				}
				const d = this.difference();
				if (this.wasPaid && d !== 0) {
					let msg = 'Old total: ' + this.currency + this.money(this.oldGrandtotal) + '\n' +
						'New total: ' + this.currency + this.money(this.newTotal()) + '\n' +
						'Difference: ' + this.currency + this.money(Math.abs(d)) + (d > 0 ? ' (customer owes)' : ' (customer is owed)') + '\n\n';
					if (d > 0) {
						msg += (this.settleMode === 'collect')
							? 'The difference will be recorded as COLLECTED now.'
							: 'The difference will be ADDED TO THE CUSTOMER BALANCE.';
					} else {
						msg += (this.settleMode === 'refund')
							? 'The difference will be recorded as REFUNDED to the customer.'
							: 'The difference will be KEPT AS A CUSTOMER CREDIT.';
					}
					if (!confirm(msg + '\n\nSave the changes?')) {
						return;
					}
				}
				this.$refs.frm.submit();
			}
		};
	}
</script>

<?php
    require_once 'includes/tailwind_footer.php';
?>
