<?php
    /*
     * SUPPLIER LEDGER — one supplier's statement, plus the form that settles it.
     *
     * debit  = goods arrived and were not paid for -> we owe more
     * credit = money paid to the supplier         -> we owe less
     * balance shown after each row is the figure FROZEN on that row when it was
     * written (supplier_ledger.balance_after), so an old statement never changes
     * because something happened later.
     */
    require_once 'includes/tailwind_header.php';

    $balance_now  = (float) $balance;
    $total_debit  = 0;
    $total_credit = 0;

    foreach ($entries as $e) {
        if ($e->entry_type === 'debit') {
            $total_debit += (float) $e->amount;
        } else {
            $total_credit += (float) $e->amount;
        }
    }
?>
<div class="w-full" x-data="supplierLedger()">
	<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
		<div>
			<h1 class="text-xl font-bold text-gray-900"><?php echo $lang_supplier_ledger; ?></h1>
			<p class="text-sm text-gray-500">
				<?php echo htmlspecialchars($supplier->name); ?><?php if (!empty($supplier->tel)) { echo ' &middot; ' . htmlspecialchars($supplier->tel); } ?>
			</p>
		</div>
		<a href="<?=base_url()?>setting/suppliers" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_back; ?></a>
	</div>

	<?php if (!$ledger_ready) { ?>
	<div class="mb-4 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
		<?php echo $this->lang->line('supplier_ledger_not_ready'); ?>
	</div>
	<?php } ?>

	<div class="mb-4 grid gap-4 sm:grid-cols-3">
		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_outstanding_balance; ?></div>
			<div class="mt-1 text-2xl font-bold <?php echo $balance_now > 0 ? 'text-amber-700' : 'text-green-700'; ?>">
				<?php echo $currency; ?> <?php echo number_format($balance_now, 2); ?>
			</div>
			<div class="mt-1 text-xs text-gray-400"><?php echo $lang_ledger_help; ?></div>
		</div>
		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_debit; ?></div>
			<div class="mt-1 text-lg font-semibold text-gray-900"><?php echo $currency; ?> <?php echo number_format($total_debit, 2); ?></div>
		</div>
		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_credit; ?></div>
			<div class="mt-1 text-lg font-semibold text-gray-900"><?php echo $currency; ?> <?php echo number_format($total_credit, 2); ?></div>
		</div>
	</div>

	<div class="grid gap-4 lg:grid-cols-3">
		<!-- Statement -->
		<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm lg:col-span-2">
			<div class="overflow-x-auto">
				<table class="min-w-full divide-y divide-gray-200 text-sm">
					<thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wide text-gray-500">
						<tr>
							<th class="px-4 py-3"><?php echo $lang_date; ?></th>
							<th class="px-4 py-3"><?php echo $lang_reference; ?></th>
							<th class="px-4 py-3"><?php echo $lang_note; ?></th>
							<th class="px-4 py-3 text-right"><?php echo $lang_amount; ?></th>
							<th class="px-4 py-3 text-right"><?php echo $lang_balance; ?></th>
						</tr>
					</thead>
					<tbody class="divide-y divide-gray-100">
						<?php if (count($entries) > 0) {
                            foreach ($entries as $e) {
                                $is_debit = ($e->entry_type === 'debit'); ?>
						<tr>
							<td class="whitespace-nowrap px-4 py-3 text-gray-600"><?php echo date($dateformat . ' H:i', strtotime($this->Constant_model->ledger_row_date($e))); ?></td>
							<td class="px-4 py-3 font-medium text-gray-900">
								<?php echo htmlspecialchars((string) $e->reference_id); ?>
								<?php if (!empty($e->created_by_name)) { ?><div class="text-xs font-normal text-gray-400"><?php echo htmlspecialchars($e->created_by_name); ?></div><?php } ?>
							</td>
							<td class="px-4 py-3 text-gray-600"><?php echo htmlspecialchars((string) $e->note); ?></td>
							<td class="px-4 py-3 text-right font-semibold <?php echo $is_debit ? 'text-amber-700' : 'text-green-700'; ?>">
								<?php echo $is_debit ? '+' : '&minus;'; ?><?php echo number_format((float) $e->amount, 2); ?>
							</td>
							<td class="px-4 py-3 text-right font-semibold text-gray-900"><?php echo number_format((float) $e->balance_after, 2); ?></td>
						</tr>
						<?php }
                        } else { ?>
						<tr>
							<td colspan="5" class="px-4 py-8 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
						</tr>
						<?php } ?>
					</tbody>
					<?php if (count($entries) > 0) { ?>
					<tfoot class="bg-gray-50 text-sm font-semibold text-gray-900">
						<tr>
							<td colspan="3" class="px-4 py-3 text-right"><?php echo $lang_outstanding_balance; ?></td>
							<td class="px-4 py-3 text-right"><?php echo number_format($total_debit - $total_credit, 2); ?></td>
							<td class="px-4 py-3 text-right"><?php echo number_format($balance_now, 2); ?></td>
						</tr>
					</tfoot>
					<?php } ?>
				</table>
			</div>
		</div>

		<!-- Settle the account (the suppliers list links straight here with #pay) -->
		<div id="pay" class="scroll-mt-6 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<h2 class="mb-3 text-sm font-semibold text-gray-900"><?php echo $lang_pay_supplier; ?></h2>

			<div class="space-y-3">
				<div>
					<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $lang_amount; ?></label>
					<input type="number" step="0.01" min="0" inputmode="decimal" x-model="amount"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-right text-sm focus:border-gray-500 focus:outline-none" />
					<button type="button" @click="amount = '<?php echo number_format($balance_now > 0 ? $balance_now : 0, 2, '.', ''); ?>'"
						class="mt-1 text-xs font-medium text-blue-700 underline hover:text-accent-dark"><?php echo $lang_pay_full_balance; ?></button>
				</div>

				<div>
					<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $lang_payment_method; ?></label>
					<select x-model="methodId" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
						<option value="">&mdash;</option>
						<?php foreach ($payment_methods as $pm) { ?>
						<option value="<?php echo $pm->id; ?>"><?php echo htmlspecialchars($pm->name); ?></option>
						<?php } ?>
					</select>
				</div>

				<div>
					<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $lang_payment_date; ?></label>
					<input type="date" x-model="payDate" max="<?php echo $today; ?>"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
					<!-- Today by default; change it when the money moved on an earlier day. -->
					<div class="mt-1 text-[11px] text-gray-400"><?php echo $lang_payment_date_help; ?></div>
				</div>

				<div>
					<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $lang_note; ?></label>
					<textarea x-model="note" rows="2" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none"></textarea>
				</div>

				<button type="button" @click="submit()" :disabled="saving"
					:class="saving ? 'cursor-wait opacity-60' : ''"
					class="w-full rounded-lg bg-green-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-green-500"><?php echo $lang_pay_supplier; ?></button>
			</div>

			<!-- What was just recorded (the receipt opens in its own window) -->
			<div x-show="receipt" x-cloak class="mt-4 rounded-lg border border-green-200 bg-green-50 p-3 text-sm">
				<div class="font-semibold text-green-800"><span x-text="receipt ? receipt.reference : ''"></span></div>
				<div class="mt-1 space-y-0.5 text-green-900">
					<div class="flex justify-between"><span><?php echo $lang_amount; ?></span><span class="font-semibold" x-text="money(receipt ? receipt.amount_paid : 0)"></span></div>
					<div class="flex justify-between"><span><?php echo $lang_outstanding_balance; ?></span><span class="font-semibold" x-text="money(receipt ? receipt.balance : 0)"></span></div>
					<div class="flex justify-between"><span><?php echo $lang_payment_date; ?></span><span class="font-semibold" x-text="receipt ? receipt.payment_date : ''"></span></div>
				</div>
				<div class="mt-3 flex gap-2">
					<a :href="receipt ? receipt.receipt_url : '#'" target="_blank" rel="noopener" class="rounded-lg bg-accent px-3 py-2 text-xs font-medium text-white hover:bg-accent-dark"><?php echo $lang_print; ?></a>
					<button type="button" @click="finish()" class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs font-medium text-gray-700 hover:bg-gray-50">OK</button>
				</div>
			</div>
		</div>
	</div>
</div>

<script>
	function supplierLedger() {
		return {
			amount: '',
			methodId: '',
			note: '',
			// The money usually moves today, so today is the default answer.
			payDate: '<?php echo $today; ?>',
			saving: false,
			receipt: null,

			money(v) {
				return '<?php echo addslashes($currency); ?> ' + Number(v || 0).toFixed(2);
			},

			async submit() {
				if (this.saving) { return; }
				this.saving = true;
				try {
					const res = await fetch('<?=base_url()?>setting/submit_supplier_payment', {
						method: 'POST',
						headers: { 'X-Requested-With': 'XMLHttpRequest' },
						body: new URLSearchParams({
							supplier_id: '<?php echo (int) $supplier->id; ?>',
							amount: this.amount,
							payment_method_id: this.methodId,
							payment_date: this.payDate,
							note: this.note
						})
					});
					const data = await res.json();

					if (data && data.success) {
						this.receipt = (data.data && data.data.receipt) ? data.data.receipt : null;
						this.amount = '';
						this.note = '';
						Kyahi.alert('success', data.message);
					} else {
						Kyahi.alert('error', (data && data.message) ? data.message : 'Error');
					}
				} catch (e) { Kyahi.netError(e); }
				this.saving = false;
			},

			// Reload so the statement and the balance show the entry just posted.
			finish() { window.location.reload(); }
		};
	}
</script>

<?php
    require_once 'includes/alert.php';
    require_once 'includes/tailwind_footer.php';
?>
