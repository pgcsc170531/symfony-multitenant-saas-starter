<?php
/**
 * Offline POS — cashier-facing modals.
 * ============================================================================
 * Included from pos_tw_modals.php, so it lives inside the main <form> and
 * inside the posApp() Alpine scope.
 *
 * Only three things are ever shown here:
 *   1. "Credit is not available offline"  — the refusal (§7.1)
 *   2. "Saved on this till"               — the NOT SYNCED confirmation (§9)
 *   3. the offline banner inside the Payment modal
 * ============================================================================
 */
    $lang_off_title   = $this->lang->line('offline_credit_blocked_title');
    $lang_off_body    = $this->lang->line('offline_credit_blocked_body');
    $lang_off_collect = $this->lang->line('offline_collect_full');
    $lang_off_reassure = $this->lang->line('offline_credit_reassure');
    $lang_off_deposit = $this->lang->line('offline_deposit_blocked');
    $lang_off_gift    = $this->lang->line('offline_giftcard_blocked');
    $lang_off_saved   = $this->lang->line('offline_sale_saved');
    $lang_off_saved_b = $this->lang->line('offline_sale_saved_body');
    $lang_off_hold    = $this->lang->line('offline_hold_blocked');
    $lang_off_print   = $this->lang->line('offline_print_receipt');
    $lang_off_new     = $this->lang->line('offline_new_sale');
    $lang_off_ref     = $this->lang->line('offline_reference');
    $lang_off_banner  = $this->lang->line('offline_payment_banner');
?>

<!-- ============ OFFLINE: CREDIT REFUSED ============ -->
<div x-show="offlineCredit" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
	<div class="w-full max-w-md rounded-xl bg-white p-5 shadow-xl sm:p-6">
		<div class="mb-3 flex items-start gap-3">
			<span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-amber-100 text-lg">⚠</span>
			<h3 class="text-lg font-semibold text-gray-900"><?php echo $lang_off_title; ?></h3>
		</div>

		<!-- The reason is explained, not just refused. Tone matters. -->
		<p class="text-sm leading-relaxed text-gray-700"><?php echo $lang_off_body; ?></p>

		<div x-show="offlineCredit && offlineCredit.reason === 'deposit'" x-cloak
			class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">
			<?php echo $lang_off_deposit; ?>
		</div>
		<div x-show="offlineCredit && offlineCredit.reason === 'gift_card'" x-cloak
			class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">
			<?php echo $lang_off_gift; ?>
		</div>

		<div class="mt-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-center">
			<div class="text-[11px] font-semibold uppercase tracking-wide text-amber-700"><?php echo $lang_off_collect; ?></div>
			<div class="mt-0.5 text-2xl font-extrabold text-amber-800"
				x-text="money(offlineCredit ? offlineCredit.amount : 0)"></div>
		</div>

		<p class="mt-3 text-xs leading-relaxed text-gray-500"><?php echo $lang_off_reassure; ?></p>

		<div class="mt-5 flex flex-col gap-2 sm:flex-row">
			<button type="button" @click="offlineCredit = null; showPayment = true"
				class="flex-1 rounded-lg bg-gray-900 px-4 py-2.5 text-sm font-medium text-white hover:bg-gray-700"><?php echo $lang_off_collect; ?></button>
			<button type="button" @click="offlineCredit = null"
				class="rounded-lg border border-gray-300 px-4 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $this->lang->line('cancel'); ?></button>
		</div>
	</div>
</div>

<!-- ============ OFFLINE: SALE SAVED ON THIS TILL ============ -->
<div x-show="offlineSaved" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
	<div class="w-full max-w-md rounded-xl bg-white p-5 shadow-xl sm:p-6">
		<div class="mb-2 flex items-start gap-3">
			<span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-sky-100 text-lg">✔</span>
			<h3 class="text-lg font-semibold text-gray-900"><?php echo $lang_off_saved; ?></h3>
		</div>
		<p class="text-sm leading-relaxed text-gray-700"><?php echo $lang_off_saved_b; ?></p>

		<div class="mt-4 space-y-1 rounded-lg bg-gray-100 px-3 py-3 text-sm">
			<div class="flex justify-between gap-3">
				<span class="text-gray-500"><?php echo $lang_off_ref; ?></span>
				<span class="break-all text-right font-mono text-xs font-semibold text-gray-900"
					x-text="offlineSaved ? offlineSaved.offline_ref : ''"></span>
			</div>
			<div class="flex justify-between">
				<span class="text-gray-500"><?php echo $lang_total_payable; ?></span>
				<span class="font-bold text-gray-900" x-text="money(offlineSaved ? offlineSaved.grandtotal : 0)"></span>
			</div>
			<div class="flex justify-between text-xs text-gray-500">
				<span><?php echo $this->lang->line('date'); ?></span>
				<span x-text="offlineSaved ? offlineSaved.created_datetime : ''"></span>
			</div>
		</div>

		<div class="mt-5 flex flex-col gap-2 sm:flex-row">
			<button type="button" @click="printOfflineReceipt()"
				class="flex-1 rounded-lg bg-gray-900 px-4 py-2.5 text-sm font-medium text-white hover:bg-gray-700"><?php echo $lang_off_print; ?></button>
			<button type="button" @click="shareOfflineReceipt()" x-show="canShare"
				class="rounded-lg bg-green-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-green-500"><?php echo $this->lang->line('share'); ?></button>
			<button type="button" @click="finishOfflineSale()"
				class="rounded-lg border border-gray-300 px-4 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_off_new; ?></button>
		</div>
	</div>
</div>

<!-- ============ OFFLINE: HELD BILLS ARE LOCAL ONLY ============ -->
<div x-show="offlineHoldBlocked" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4" @click.self="offlineHoldBlocked = false">
	<div class="w-full max-w-sm rounded-xl bg-white p-6 text-center shadow-xl">
		<p class="text-base font-medium text-gray-900"><?php echo $lang_off_hold; ?></p>
		<button type="button" @click="offlineHoldBlocked = false"
			class="mt-4 rounded-lg bg-gray-900 px-4 py-2 text-sm text-white">OK</button>
	</div>
</div>
