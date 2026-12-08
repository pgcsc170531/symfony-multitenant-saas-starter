<?php $current = 'payments'; require_once 'partials/head.php'; ?>

<h1 class="mb-4 text-xl font-semibold text-gray-900">Pending payment confirmations</h1>
<p class="mb-4 text-sm text-gray-500">Review each proof image, then confirm (which also deducts stock and creates the POS sale) or decline.</p>

<div class="space-y-4">
	<?php if (empty($orders)) { ?>
		<p class="text-sm text-gray-500">Nothing waiting for confirmation.</p>
	<?php } ?>

	<?php foreach ($orders as $o) { ?>
	<div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm" x-data="paymentRow(<?php echo $o->id; ?>)">
		<div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
			<div class="flex-1">
				<p class="font-semibold text-gray-900"><?php echo $o->order_number; ?></p>
				<p class="text-sm text-gray-500"><?php echo htmlspecialchars($o->customer_name); ?> · <?php echo htmlspecialchars($o->customer_mobile); ?></p>
				<p class="mt-1 text-sm font-semibold text-gray-900"><?php echo number_format($o->grandtotal, 2); ?> (<?php echo $o->payment_mode; ?>)</p>
				<?php if ($o->latest_payment && !empty($o->latest_payment->proof_file)) { ?>
					<a href="<?=base_url()?>assets/upload/shop_payments/<?php echo $o->latest_payment->proof_file; ?>" target="_blank"
						class="mt-2 inline-flex items-center gap-1 rounded-lg border border-gray-200 px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50">View proof image &nearr;</a>
				<?php } ?>
			</div>

			<div class="w-full sm:w-72">
				<div x-show="shortfalls.length > 0" x-cloak class="mb-3 rounded-lg border border-red-200 bg-red-50 p-3">
					<p class="text-xs font-semibold text-red-700">Insufficient stock:</p>
					<ul class="mt-1 text-xs text-red-700">
						<template x-for="s in shortfalls" :key="s.name">
							<li x-text="s.name + ' (' + s.requested + ' → ' + s.available + ')'"></li>
						</template>
					</ul>
					<div class="mt-2 flex flex-wrap gap-1.5">
						<button @click="confirmAvailableOnly()" class="rounded bg-gray-900 px-2 py-1 text-[11px] font-medium text-white hover:bg-gray-700">Available only</button>
						<button @click="holdOrder()" class="rounded border border-gray-300 px-2 py-1 text-[11px] text-gray-700 hover:bg-gray-100">Hold</button>
					</div>
				</div>

				<div class="flex gap-2">
					<button @click="confirm()" :disabled="busy" class="flex-1 rounded-lg bg-gray-900 px-3 py-2 text-xs font-medium text-white hover:bg-gray-700 disabled:opacity-60">Confirm</button>
					<button @click="decline()" :disabled="busy" class="flex-1 rounded-lg border border-gray-300 px-3 py-2 text-xs text-gray-700 hover:bg-gray-100 disabled:opacity-60">Decline</button>
				</div>
				<a href="<?=base_url()?>shopadmin/order_detail/<?php echo $o->id; ?>" class="mt-2 block text-center text-xs text-gray-500 underline">Open order</a>
			</div>
		</div>
	</div>
	<?php } ?>
</div>

<script>
	function paymentRow(orderId) {
		return {
			order_id: orderId,
			busy: false,
			shortfalls: [],

			async confirm() {
				this.busy = true;
				try {
					const res = await Kyahi.postJSON('<?=base_url()?>shopadmin/confirm_payment', { order_id: this.order_id });
					if (res.success) {
						Kyahi.alert('success', res.message || 'Payment confirmed.');
						setTimeout(function () { window.location.reload(); }, 2000);
					} else {
						if (res.data && res.data.shortfalls) {
							this.shortfalls = res.data.shortfalls;
						}
						Kyahi.alert('error', res.message || Kyahi.msg('unknown'));
					}
				} catch (e) { Kyahi.netError(e); } finally {
					this.busy = false;
				}
			},

			async decline() {
				const note = prompt('Reason for declining:');
				if (note === null) return;
				this.busy = true;
				try {
					const res = await Kyahi.postJSON('<?=base_url()?>shopadmin/decline_payment', { order_id: this.order_id, note: note });
					Kyahi.alert(res.success ? 'success' : 'error', res.message);
					if (res.success) setTimeout(function () { window.location.reload(); }, 2000);
				} catch (e) { Kyahi.netError(e); } finally {
					this.busy = false;
				}
			},

			async confirmAvailableOnly() {
				this.busy = true;
				try {
					const res = await Kyahi.postJSON('<?=base_url()?>shopadmin/confirm_available_only', { order_id: this.order_id });
					if (res.success) {
						Kyahi.alert('success', res.message);
						setTimeout(function () { window.location.reload(); }, 2000);
					} else {
						Kyahi.alert('error', res.message || Kyahi.msg('unknown'));
					}
				} catch (e) { Kyahi.netError(e); } finally {
					this.busy = false;
				}
			},

			async holdOrder() {
				const note = prompt('Note to customer:');
				if (note === null) return;
				this.busy = true;
				try {
					const res = await Kyahi.postJSON('<?=base_url()?>shopadmin/hold_order', { order_id: this.order_id, note: note });
					Kyahi.alert(res.success ? 'success' : 'error', res.message);
					if (res.success) setTimeout(function () { window.location.reload(); }, 2000);
				} catch (e) { Kyahi.netError(e); } finally {
					this.busy = false;
				}
			}
		};
	}
</script>

<?php require_once 'partials/foot.php'; ?>
