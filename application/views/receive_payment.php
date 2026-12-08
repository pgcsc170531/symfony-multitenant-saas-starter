<?php
    require_once 'includes/tailwind_header.php';
?>

<div class="w-full">
	<h1 class="mb-6 text-2xl font-semibold text-gray-900"><?php echo $lang_receive_payment; ?></h1>

	<?php require_once 'includes/alert.php'; ?>

	<div x-data="receivePayment()" class="space-y-5">
		<form @submit.prevent="submit()" class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_select_customer; ?></label>
				<div class="relative">
					<input type="text" x-model="term"
						@input.debounce.300ms="searchCustomer()"
						placeholder="<?php echo $lang_customer; ?>"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
					<ul x-show="open && results.length" x-cloak
						class="absolute z-50 mt-1 max-h-56 w-full overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-lg">
						<template x-for="c in results" :key="c.id">
							<li @click="selectCustomer(c)" class="cursor-pointer px-3 py-2 text-sm hover:bg-gray-100">
								<span x-text="c.fullname"></span>
							</li>
						</template>
					</ul>
				</div>
				<p x-show="selectedName" class="mt-1 text-xs text-gray-500" x-text="'Selected: ' + selectedName"></p>

				<!-- Balance signal: shown the moment a customer is picked so the
				     cashier knows what is owed before typing any amount. Red = the
				     customer owes the shop (a payment credits the account), green =
				     the account is already in credit. -->
				<div x-show="balanceState" x-cloak
					class="mt-2 flex items-center justify-between rounded-lg border px-3 py-2 text-sm"
					:class="{
						'border-red-200 bg-red-50 text-red-700': balanceState === 'owes',
						'border-green-200 bg-green-50 text-green-700': balanceState === 'credit',
						'border-gray-200 bg-gray-50 text-gray-600': balanceState === 'settled'
					}">
					<span class="font-medium" x-text="balanceLabel"></span>
					<span class="font-bold" x-show="balanceState !== 'settled'"
						x-text="currency + ' ' + money(Math.abs(balance))"></span>
				</div>
			</div>

			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_amount; ?></label>
				<input type="number" step="0.01" min="0" x-model="amount"
					class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
			</div>

			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_payment_method; ?></label>
				<select x-model="payment_method_id"
					class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
					<option value=""><?php echo $this->lang->line('select_payment_method'); ?></option>
					<?php foreach ($payment_methods as $pm) { ?>
						<option value="<?php echo $pm->id; ?>"><?php echo $pm->name; ?></option>
					<?php } ?>
				</select>
			</div>

			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_note; ?></label>
				<input type="text" x-model="note"
					class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
			</div>

			<div class="flex justify-end">
				<button type="submit" :disabled="loading"
					class="rounded-lg bg-accent px-5 py-2.5 text-sm font-medium text-white transition hover:bg-accent-dark disabled:opacity-60">
					<span x-show="!loading"><?php echo $lang_submit_payment; ?></span>
					<span x-show="loading"><?php echo $this->lang->line('please_wait'); ?></span>
				</button>
			</div>
		</form>

		<!-- Receipt (rendered only once a payment produced one; x-if keeps the
		     inner bindings from evaluating against a null receipt) -->
		<template x-if="receipt">
		<div x-show="receipt" x-cloak id="ledger-receipt" class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
			<div class="mb-4 flex items-center justify-between border-b border-gray-100 pb-3">
				<h2 class="text-base font-semibold text-gray-900"><?php echo $lang_receipt; ?></h2>
				<button type="button" @click="window.print()"
					class="rounded bg-accent px-3 py-1.5 text-xs font-medium text-white hover:bg-accent-dark"><?php echo $this->lang->line('print'); ?></button>
			</div>

			<dl class="space-y-2 text-sm">
				<div class="flex justify-between">
					<dt class="text-gray-500"><?php echo $this->lang->line('ref_number'); ?></dt>
					<dd class="font-medium text-gray-900" x-text="receipt.reference"></dd>
				</div>
				<div class="flex justify-between">
					<dt class="text-gray-500"><?php echo $lang_customer; ?></dt>
					<dd class="font-medium text-gray-900" x-text="receipt.customer_name"></dd>
				</div>
				<div class="flex justify-between">
					<dt class="text-gray-500"><?php echo $lang_amount_paid; ?></dt>
					<dd class="font-medium text-green-700" x-text="Number(receipt.amount_paid).toLocaleString()"></dd>
				</div>
				<div class="flex justify-between">
					<dt class="text-gray-500"><?php echo $lang_outstanding_balance; ?></dt>
					<dd class="font-medium text-amber-700" x-text="Number(receipt.outstanding).toLocaleString()"></dd>
				</div>
				<div class="flex justify-between">
					<dt class="text-gray-500"><?php echo $lang_payment_method; ?></dt>
					<dd class="font-medium text-gray-900" x-text="receipt.payment_method || '—'"></dd>
				</div>
				<div class="flex justify-between">
					<dt class="text-gray-500"><?php echo $lang_received_by; ?></dt>
					<dd class="font-medium text-gray-900" x-text="receipt.received_by || '—'"></dd>
				</div>
				<div class="flex justify-between">
					<dt class="text-gray-500"><?php echo $lang_date_time; ?></dt>
					<dd class="font-medium text-gray-900" x-text="receipt.datetime"></dd>
				</div>
			</dl>
		</div>
		</template>
	</div>
</div>

<script>
	function receivePayment() {
		return {
			term: '',
			results: [],
			selectedId: null,
			selectedName: '',
			open: false,
			amount: '',
			payment_method_id: '',
			note: '',
			loading: false,
			receipt: null,

			// Balance signal (set when a customer is picked).
			balance: 0,
			balanceState: '',
			balanceLabel: '',
			currency: '<?php echo $currency; ?>',

			async searchCustomer() {
				// Typing means the customer shown is no longer the one picked, so drop
				// the stale selection — a balance must never describe someone else.
				if (this.selectedName && this.term !== this.selectedName) {
					this.clearSelection();
				}

				if (!this.term || this.term.length < 1) {
					this.results = [];
					this.open = false;
					return;
				}
				try {
					const res = await Kyahi.postJSON('<?=base_url()?>debit/search_customer_ajax', { term: this.term });
					this.results = (res.success && res.data.customers) ? res.data.customers : [];
					this.open = this.results.length > 0;
				} catch (e) {
					this.results = [];
					this.open = false;
				}
			},

			selectCustomer(c) {
				this.selectedId = c.id;
				this.selectedName = c.fullname;
				this.term = c.fullname;
				this.open = false;
				this.loadBalance(c.id);
			},

			// Pull this customer's ledger balance for the signal panel.
			async loadBalance(id) {
				this.resetBalance();
				try {
					const res = await Kyahi.postJSON('<?=base_url()?>debit/customer_balance_ajax', { customer_id: id });
					if (!res.success) {
						return;
					}
					this.balance = Number(res.data.balance) || 0;
					this.balanceState = res.data.state;
					if (this.balanceState === 'owes') {
						this.balanceLabel = '<?php echo $lang_balance_owes; ?>';
					} else if (this.balanceState === 'credit') {
						this.balanceLabel = '<?php echo $lang_balance_in_credit; ?>';
					} else {
						this.balanceLabel = '<?php echo $lang_account_settled; ?>';
					}
				} catch (e) {
					// Leave the panel hidden rather than guess a figure.
					this.resetBalance();
				}
			},

			resetBalance() {
				this.balance = 0;
				this.balanceState = '';
				this.balanceLabel = '';
			},

			clearSelection() {
				this.selectedId = null;
				this.selectedName = '';
				this.resetBalance();
			},

			money(n) {
				return (parseFloat(n) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
			},

			async submit() {
				if (!this.selectedId) {
					Kyahi.alert('error', '<?php echo $lang_select_customer; ?>');
					return;
				}

				this.loading = true;
				try {
					const res = await Kyahi.postJSON('<?=base_url()?>debit/submit_ledger_payment', {
						customer_id: this.selectedId,
						amount: this.amount,
						payment_method_id: this.payment_method_id,
						note: this.note
					});
					if (res.success) {
						this.receipt = res.data.receipt;
						this.amount = '';
						this.note = '';
						Kyahi.alert('success', res.message);
						if (res.data.receipt && res.data.receipt.receipt_url) {
							setTimeout(function () { window.location.href = res.data.receipt.receipt_url; }, 2000);
						}
					} else {
						Kyahi.alert('error', res.message);
					}
				} catch (e) { Kyahi.netError(e); } finally {
					this.loading = false;
				}
			}
		};
	}
</script>

<style>
	@media print {
		body * { visibility: hidden; }
		#ledger-receipt, #ledger-receipt * { visibility: visible; }
		#ledger-receipt {
			position: absolute;
			inset: 0;
			width: 80mm;
			margin: 0 auto;
			border: none;
			box-shadow: none;
			font-family: monospace;
		}
		#ledger-receipt button { display: none; }
	}
</style>

<?php
    require_once 'includes/tailwind_footer.php';
?>
