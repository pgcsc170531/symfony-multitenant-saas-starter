<?php
    // Modal partial for the POS screen — all inside the main <form>.
    $lang_walk_in = $this->lang->line('walk_in_customer_name');
    $lang_bill_number = $this->lang->line('bill_number');
    $lang_description = $this->lang->line('description');
    $lang_amount = $this->lang->line('amount');
    $lang_pos_amount = $this->lang->line('pos_amount');
    $lang_transfer_amount = $this->lang->line('transfer_amount');
?>

<!-- ============ PAYMENT MODAL ============ -->
<div x-show="showPayment" x-cloak class="fixed inset-0 z-40 flex items-center justify-center bg-black/50 p-3 sm:p-4" @click.self="showPayment = false">
	<div class="max-h-[92dvh] w-full max-w-lg overflow-y-auto overscroll-contain rounded-xl bg-white p-4 shadow-xl sm:p-6">
		<div class="mb-4 flex items-center justify-between">
			<h3 class="text-lg font-semibold text-gray-900"><?php echo $lang_payment; ?></h3>
			<button type="button" @click="showPayment = false" class="text-gray-400 hover:text-gray-600">✕</button>
		</div>

		<div class="space-y-3">
			<!-- Offline (§7.1): the balance cannot be verified, so credit is refused.
			     Explaining it here means the cashier is not surprised at submit time. -->
			<div x-show="offlineMode" x-cloak class="rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-xs leading-relaxed text-amber-900">
				<?php echo $this->lang->line('offline_payment_banner'); ?>
			</div>

			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_customers; ?></label>
				<div class="relative" @click.outside="showCust = false">
					<input type="text" x-model="custSearch" @input="showCust = true" @focus="custSearch = ''; showCust = true"
						placeholder="Search customer..." class="w-full rounded-lg border border-gray-400 px-3 py-2 text-sm" />
					<div x-show="showCust" x-cloak class="absolute z-20 mt-1 max-h-56 w-full overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-xl">
						<template x-for="c in filteredCustomers()" :key="c.cust_id">
							<button type="button" @click="pickCustomer(c)" class="block w-full border-b border-gray-100 px-3 py-2 text-left text-sm last:border-0 hover:bg-gray-100">
								<span x-text="c.cust_name"></span>
							</button>
						</template>
						<div x-show="filteredCustomers().length === 0" class="px-3 py-2 text-sm text-gray-400">No match found</div>
					</div>
				</div>
			</div>

			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_description; ?> :</label>
				<input type="text" name="wcustmer_name" x-model="walkInName" placeholder="<?php echo $lang_walk_in; ?>" class="w-full rounded-lg border border-gray-400 px-3 py-2 text-sm" />
			</div>

			<div class="flex justify-between text-sm">
				<span class="font-medium text-gray-700"><?php echo $lang_total_payable_amt; ?></span>
				<span class="rounded bg-yellow-100 px-2 py-1 font-semibold" x-text="grandTotal().toFixed(2)"></span>
			</div>
			<div class="flex justify-between text-sm">
				<span class="font-medium text-gray-700"><?php echo $lang_total_purchase_items; ?></span>
				<span class="rounded bg-yellow-100 px-2 py-1 font-semibold" x-text="qtyLabel(totalItems())"></span>
			</div>

			<div x-show="selectedDeposit > 0 && !offlineMode" x-cloak class="rounded-lg border border-green-200 bg-green-50 px-3 py-2 text-sm">
				<div class="flex justify-between">
					<span class="font-medium text-green-800"><?php echo $this->lang->line('available_deposit'); ?></span>
					<span class="font-bold text-green-700" x-text="money(selectedDeposit)"></span>
				</div>
				<div class="mt-2">
					<label class="mb-1 block text-xs font-medium text-gray-700"><?php echo $this->lang->line('use_deposit'); ?> :</label>
					<input type="text" name="deposit_used" x-model="depositUsed"
						@input="onDepositChange()"
						class="w-full rounded-lg border border-gray-400 px-3 py-2 text-sm" />
				</div>
			</div>

			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_paid_by; ?> :</label>
				<select name="paid_by" x-model="paidBy" @change="onPaymentMethodChange()" class="w-full rounded-lg border border-gray-400 px-3 py-2 text-sm">
					<?php foreach ($payMethodData as $pm) { ?>
					<?php if ((string) $pm->id === '6') { ?>
					<!-- Debit is credit: never offered while the walk-in customer is billing. -->
					<template x-if="!isWalkInSelected()">
						<option value="<?php echo $pm->id; ?>"><?php echo $pm->name; ?></option>
					</template>
					<?php } elseif ((string) $pm->id === '7') { ?>
					<!-- Gift cards need the live card balance — refused offline (§7.2). -->
					<template x-if="!offlineMode">
						<option value="<?php echo $pm->id; ?>"><?php echo $pm->name; ?></option>
					</template>
					<?php } else { ?>
					<option value="<?php echo $pm->id; ?>"><?php echo $pm->name; ?></option>
					<?php } ?>
					<?php } ?>
				</select>
				<!-- Debit only appears once a real customer is picked: say why, so the
				     missing method never looks like a broken screen. -->
				<p x-show="isWalkInSelected()" x-cloak class="mt-1 text-xs leading-relaxed text-gray-500">
					<?php echo $this->lang->line('walk_in_no_debit'); ?>
				</p>
			</div>

			<div x-show="String(paidBy) === '5'" class="space-y-1">
				<label class="block text-sm font-medium text-gray-700"><?php echo $lang_cheque_number; ?> :</label>
				<input type="text" name="cheque" x-model="cheque" class="w-full rounded-lg border border-gray-400 px-3 py-2 text-sm" />
			</div>

			<div x-show="String(paidBy) === '3' || String(paidBy) === '4'" class="space-y-1">
				<label class="block text-sm font-medium text-gray-700"><?php echo $lang_card_number; ?> :</label>
				<input type="text" name="addi_card_numb" x-model="addiCardNumb" class="w-full rounded-lg border border-gray-400 px-3 py-2 text-sm" />
			</div>

			<div x-show="String(paidBy) === '7'" class="space-y-1">
				<label class="block text-sm font-medium text-gray-700"><?php echo $lang_gift_card_number; ?> :</label>
				<input type="text" name="card_numb" x-model="cardNumb" @change="checkGiftCard()" class="w-full rounded-lg border border-gray-400 px-3 py-2 text-sm" />
			</div>

			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_amount; ?> :</label>
				<input type="text" name="paid" x-model="paid" class="w-full rounded-lg border border-gray-400 px-3 py-2 text-sm" />
			</div>

			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_pos_amount; ?> :</label>
				<input type="text" name="transfer_paid" x-model="transferPaid" class="w-full rounded-lg border border-gray-400 px-3 py-2 text-sm" />
			</div>

			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_transfer_amount; ?> :</label>
				<input type="text" name="transfer_paid_bank" x-model="transferPaidBank" class="w-full rounded-lg border border-gray-400 px-3 py-2 text-sm" />
			</div>

			<div class="flex justify-between text-sm">
				<span class="font-medium text-gray-700"><?php echo $lang_return_change; ?> :</span>
				<span class="rounded bg-yellow-100 px-2 py-1 font-semibold" x-text="change().toFixed(2)"></span>
			</div>

			<div class="flex justify-end pt-2">
				<!-- Locked on the first click so the sale is submitted exactly once. -->
				<button type="submit" x-show="canSubmit()" x-cloak :disabled="saving"
					:class="saving ? 'cursor-wait opacity-60' : ''"
					class="rounded-lg bg-green-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-green-500"><?php echo $lang_submit; ?></button>
			</div>
		</div>
	</div>
</div>

<!-- ============ HOLD MODAL ============ -->
<div x-show="showHold" x-cloak class="fixed inset-0 z-40 flex items-center justify-center bg-black/50 p-4" @click.self="showHold = false">
	<div class="max-h-[90dvh] w-full max-w-md overflow-y-auto rounded-xl bg-white p-4 shadow-xl sm:p-6">
		<div class="mb-4 flex items-center justify-between">
			<h3 class="text-lg font-semibold text-gray-900"><?php echo $lang_save_to_opened_bill; ?></h3>
			<button type="button" @click="showHold = false" class="text-gray-400 hover:text-gray-600">✕</button>
		</div>
		<div class="space-y-3">
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_customers; ?></label>
				<select x-model="selectedCustomer" class="w-full rounded-lg border border-gray-400 px-3 py-2 text-sm">
					<template x-for="c in holdCustomerOptions()" :key="c.cust_id">
						<option :value="c.cust_id" x-text="c.cust_name"></option>
					</template>
				</select>
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_bill_number; ?></label>
				<input type="text" name="hold_ref" x-model="holdRef" class="w-full rounded-lg border border-gray-400 px-3 py-2 text-sm" />
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_description; ?></label>
				<textarea name="des_text" x-model="holdDesc" rows="2" class="w-full rounded-lg border border-gray-400 px-3 py-2 text-sm"></textarea>
			</div>
			<div class="flex justify-end pt-2">
				<!--
				  A real button, NOT type="submit": a submit button's name is dropped
				  from the form as soon as the button is disabled, and losing
				  `hold_bill_submit` made a held bill post as an unpaid (debit) sale.
				  submitHold() sends the hold flag as an explicit field instead.
				-->
				<button type="button" @click="submitHold()" :disabled="saving"
					:class="saving ? 'cursor-wait opacity-60' : ''"
					class="rounded-lg bg-green-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-green-500"><?php echo $lang_submit; ?></button>
			</div>
		</div>
	</div>
</div>

<!-- ============ TODAY SALES MODAL ============ -->
<div x-show="showTodaySales" x-cloak class="fixed inset-0 z-40 flex items-center justify-center bg-black/50 p-4" @click.self="showTodaySales = false">
	<div class="max-h-[90dvh] w-full max-w-sm overflow-y-auto rounded-xl bg-white p-4 shadow-xl sm:p-6">
		<div class="mb-4 flex items-center justify-between">
			<h3 class="text-lg font-semibold text-gray-900"><?php echo $lang_today_sales; ?> : <span class="text-sm font-normal text-gray-500" x-text="today.todaydate"></span></h3>
			<button type="button" @click="showTodaySales = false" class="text-gray-400 hover:text-gray-600">✕</button>
		</div>
		<!-- Show zeros honestly: while offline these figures are unknown, not 0. -->
		<div x-show="todayOffline" x-cloak class="mb-3 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-xs leading-relaxed text-amber-900">
			<?php echo $this->lang->line('offline_today_unavailable'); ?>
		</div>
		<div class="space-y-2 text-sm">
			<div class="flex justify-between rounded bg-gray-100 px-3 py-2"><span>Cash</span><span x-text="parseFloat(today.totalCash||0).toFixed(2)"></span></div>
			<div class="flex justify-between rounded bg-white px-3 py-2"><span>Nett</span><span x-text="parseFloat(today.totalNett||0).toFixed(2)"></span></div>
			<div class="flex justify-between rounded bg-gray-100 px-3 py-2"><span>VISA</span><span x-text="parseFloat(today.totalVisa||0).toFixed(2)"></span></div>
			<div class="flex justify-between rounded bg-white px-3 py-2"><span>MASTER</span><span x-text="parseFloat(today.totalMaster||0).toFixed(2)"></span></div>
			<div class="flex justify-between rounded bg-gray-100 px-3 py-2"><span>Cheque</span><span x-text="parseFloat(today.totalCheque||0).toFixed(2)"></span></div>
			<div class="flex justify-between rounded bg-indigo-700 px-3 py-2 font-semibold text-white"><span><?php echo $lang_total; ?></span><span x-text="parseFloat(today.totalAmt||0).toFixed(2)"></span></div>
		</div>
	</div>
</div>

<!-- ============ OPENED BILLS MODAL ============ -->
<div x-show="showOpenedBill" x-cloak class="fixed inset-0 z-40 flex items-center justify-center bg-black/50 p-4" @click.self="showOpenedBill = false">
	<div class="max-h-[90dvh] w-full max-w-lg overflow-y-auto rounded-xl bg-white p-4 shadow-xl sm:p-6">
		<div class="mb-4 flex items-center justify-between">
			<h3 class="text-lg font-semibold text-gray-900"><?php echo $lang_opened_bill; ?></h3>
			<button type="button" @click="showOpenedBill = false" class="text-gray-400 hover:text-gray-600">✕</button>
		</div>
		<div class="mb-3">
			<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_search_opened_bills; ?> :</label>
			<input type="text" x-model="openedSearch" @input.debounce.300ms="loadOpenedBills(openedSearch)" placeholder="<?php echo $lang_ref_number; ?>"
				class="w-full rounded-lg border border-gray-400 px-3 py-2 text-sm" />
		</div>
		<div class="max-h-80 overflow-y-auto">
			<div x-html="openedBillsHtml"></div>
			<div x-show="!openedBillsHtml">
				<?php echo isset($opened_bills_html) ? $opened_bills_html : ''; ?>
			</div>
		</div>
	</div>
</div>

<!-- ============ ADD CUSTOMER MODAL ============ -->
<div x-show="showAddCustomer" x-cloak class="fixed inset-0 z-40 flex items-center justify-center bg-black/50 p-4" @click.self="showAddCustomer = false">
	<div class="max-h-[90dvh] w-full max-w-sm overflow-y-auto rounded-xl bg-white p-4 shadow-xl sm:p-6">
		<div class="mb-4 flex items-center justify-between">
			<h3 class="text-lg font-semibold text-gray-900"><?php echo $lang_add_new_customer; ?></h3>
			<button type="button" @click="showAddCustomer = false" class="text-gray-400 hover:text-gray-600">✕</button>
		</div>
		<div class="space-y-3">
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_customer_name; ?></label>
				<input type="text" x-model="newCust.fn" class="w-full rounded-lg border border-gray-400 px-3 py-2 text-sm" />
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_customer_email; ?></label>
				<input type="text" x-model="newCust.em" class="w-full rounded-lg border border-gray-400 px-3 py-2 text-sm" />
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_customer_mobile; ?></label>
				<input type="text" x-model="newCust.mb" class="w-full rounded-lg border border-gray-400 px-3 py-2 text-sm" />
			</div>
			<div class="flex justify-end pt-2">
				<!-- Locked on the first click, same as the sale Submit. -->
				<button type="button" @click="saveCustomer()" :disabled="savingCustomer"
					:class="savingCustomer ? 'cursor-wait opacity-60' : ''"
					class="rounded-lg bg-green-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-green-500"><?php echo $lang_add_customer; ?></button>
			</div>
		</div>
	</div>
</div>

<!-- ============ OUT OF STOCK ============ -->
<div x-show="showOutStock" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="showOutStock = false">
	<div class="w-full max-w-xs rounded-xl bg-white p-6 text-center shadow-xl">
		<p class="text-lg font-medium text-red-600"><?php echo $lang_out_of_stock; ?></p>
		<p class="mt-2 text-sm text-gray-600"><?php echo $lang_please_update_inven; ?></p>
		<button type="button" @click="showOutStock = false" class="mt-4 rounded-lg bg-gray-900 px-4 py-2 text-sm text-white">OK</button>
	</div>
</div>

<!-- ============ PRODUCT NOT FOUND (scan / search box) ============ -->
<div x-show="showNotFound" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="showNotFound = false">
	<div class="w-full max-w-xs rounded-xl bg-white p-6 text-center shadow-xl">
		<p class="text-lg font-medium text-red-600"><?php echo $lang_product_not_found; ?></p>
		<p class="mt-2 text-sm text-gray-600"><?php echo $lang_product_not_found_hint; ?></p>
		<p x-show="notFoundCode" x-cloak class="mt-2 rounded bg-gray-100 px-2 py-1 font-mono text-sm font-semibold text-gray-800" x-text="notFoundCode"></p>
		<button type="button" @click="showNotFound = false" class="mt-4 rounded-lg bg-gray-900 px-4 py-2 text-sm text-white">OK</button>
	</div>
</div>

<!-- ============ MIN QTY ============ -->
<div x-show="showMinQty" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="showMinQty = false">
	<div class="w-full max-w-xs rounded-xl bg-white p-6 text-center shadow-xl">
		<p class="text-sm text-gray-700"><?php echo $this->lang->line('qty_min_half'); ?></p>
		<button type="button" @click="showMinQty = false" class="mt-4 rounded-lg bg-gray-900 px-4 py-2 text-sm text-white">OK</button>
	</div>
</div>

<!-- ============ NO ITEM ============ -->
<div x-show="showNoItem" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @click.self="showNoItem = false">
	<div class="w-full max-w-xs rounded-xl bg-white p-6 text-center shadow-xl">
		<p class="text-lg font-medium text-green-600"><?php echo $lang_please_add_product; ?></p>
		<button type="button" @click="showNoItem = false" class="mt-4 rounded-lg bg-gray-900 px-4 py-2 text-sm text-white">OK</button>
	</div>
</div>
<?php
/*
 * __DIR__ (not 'includes/...'): a relative include inside THIS file would be
 * resolved against application/views/includes/ — this file's own directory —
 * so 'includes/x.php' would look for includes/includes/x.php and fail.
 * pos_tw.php can say 'includes/pos_tw_modals.php' because it lives one level up.
 */
require_once __DIR__ . '/pos_offline_modal.php';
?>