<?php $current = 'orders'; require_once 'partials/head.php'; ?>

<div class="mb-4 flex items-center justify-between">
	<a href="<?=base_url()?>shopadmin" class="text-sm text-gray-500 hover:text-gray-800">&larr; Orders</a>
</div>

<div x-data="shopOrderAdmin()" class="mx-auto max-w-4xl space-y-6">

	<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:p-6">
		<div class="flex flex-wrap items-start justify-between gap-2">
			<div>
				<h1 class="text-lg font-semibold text-gray-900"><?php echo $order->order_number; ?></h1>
				<p class="mt-1 text-sm text-gray-500"><?php echo $order->created_datetime; ?></p>
			</div>
			<span class="rounded-full bg-gray-100 px-3 py-1 text-xs font-medium text-gray-700"><?php echo $order->status; ?></span>
		</div>

		<div class="mt-4 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
			<div class="rounded-lg bg-gray-50 p-3">
				<p class="text-xs text-gray-500">Customer</p>
				<p class="font-medium text-gray-900"><?php echo htmlspecialchars($order->customer_name); ?></p>
				<p class="text-xs text-gray-500"><?php echo htmlspecialchars($order->customer_mobile); ?></p>
			</div>
			<div class="rounded-lg bg-gray-50 p-3">
				<p class="text-xs text-gray-500">Payment</p>
				<p class="font-medium text-gray-900"><?php echo $order->payment_mode; ?> · <?php echo $order->payment_status; ?></p>
				<?php if (!empty($order->proof_sent_datetime)) { ?>
					<p class="mt-1 text-xs font-medium text-green-700">Customer says proof sent via WhatsApp</p>
				<?php } ?>
			</div>
			<?php if ($order->fulfillment === 'delivery') { ?>
			<div class="rounded-lg bg-gray-50 p-3 sm:col-span-2">
				<p class="text-xs text-gray-500">Delivery address</p>
				<p class="font-medium text-gray-900"><?php echo htmlspecialchars($order->delivery_address); ?>, <?php echo htmlspecialchars($order->delivery_city); ?></p>
			</div>
			<?php } ?>
		</div>

		<?php if (!empty($order->note)) { ?>
			<p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-700">Note: <?php echo htmlspecialchars($order->note); ?></p>
		<?php } ?>

		<div class="mt-5 border-t border-gray-100 pt-4">
			<?php foreach ($order->items as $item) { ?>
			<div class="flex items-center justify-between py-2 text-sm">
				<div>
					<p class="font-medium text-gray-900"><?php echo htmlspecialchars($item->product_name); ?></p>
					<p class="text-xs text-gray-500"><?php echo $item->price; ?> × <?php echo $item->qty; ?> <span class="ml-2 text-gray-400">(<?php echo $item->stock_status; ?>)</span></p>
				</div>
				<p class="font-semibold text-gray-900"><?php echo number_format($item->line_total, 2); ?></p>
			</div>
			<?php } ?>
		</div>

		<div class="mt-4 space-y-1 border-t border-gray-100 pt-4 text-sm">
			<div class="flex justify-between"><span class="text-gray-600">Subtotal</span><span><?php echo number_format($order->subtotal, 2); ?></span></div>
			<div class="flex justify-between"><span class="text-gray-600">Delivery fee</span><span><?php echo number_format($order->delivery_fee, 2); ?></span></div>
			<div class="flex justify-between text-base font-semibold"><span>Total</span><span><?php echo number_format($order->grandtotal, 2); ?></span></div>
		</div>

		<?php if (!empty($order->payments)) { ?>
		<div class="mt-5 border-t border-gray-100 pt-4">
			<h2 class="mb-2 text-sm font-semibold text-gray-900">Payments</h2>
			<?php foreach ($order->payments as $p) { ?>
			<div class="flex items-center justify-between rounded-lg bg-gray-50 px-3 py-2 text-sm">
				<span class="text-gray-600"><?php echo $p->payment_method_name; ?> (<?php echo number_format($p->amount, 2); ?>)</span>
				<span class="font-medium"><?php echo $p->status; ?></span>
				<?php if (!empty($p->proof_file)) { ?>
					<a href="<?=base_url()?>assets/upload/shop_payments/<?php echo $p->proof_file; ?>" target="_blank" class="text-gray-900 underline">Proof</a>
				<?php } ?>
			</div>
			<?php } ?>
		</div>
		<?php } ?>

		<!-- Shortfall panel -->
		<div x-show="shortfalls.length > 0" x-cloak class="mt-5 rounded-lg border border-red-200 bg-red-50 p-4">
			<h3 class="text-sm font-semibold text-red-700">Insufficient stock for:</h3>
			<ul class="mt-2 space-y-1 text-sm text-red-700">
				<template x-for="s in shortfalls" :key="s.name">
					<li x-text="s.name + ' (requested ' + s.requested + ', available ' + s.available + ')'"></li>
				</template>
			</ul>
			<div class="mt-3 flex gap-2">
				<button @click="confirmAvailableOnly()" class="rounded-lg bg-gray-900 px-3 py-2 text-xs font-medium text-white hover:bg-gray-700">Confirm available items only</button>
				<button @click="holdOrder()" class="rounded-lg border border-gray-300 px-3 py-2 text-xs font-medium text-gray-700 hover:bg-gray-100">Hold / keep pending</button>
			</div>
		</div>

		<!-- Actions -->
		<div class="mt-5 flex flex-wrap gap-2 border-t border-gray-100 pt-4">
			<?php if ($order->status === 'pending') { ?>
				<?php if ($order->payment_mode === 'bank_transfer' && $order->payment_status === 'pending_confirmation') { ?>
					<button @click="confirmPayment()" :disabled="busy" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700 disabled:opacity-60">Confirm payment</button>
					<button @click="declinePayment()" :disabled="busy" class="rounded-lg border border-gray-300 px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 disabled:opacity-60">Decline payment</button>
				<?php } else { ?>
					<button @click="confirmOrder()" :disabled="busy" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700 disabled:opacity-60">Confirm order</button>
				<?php } ?>
				<button @click="cancelOrder()" :disabled="busy" class="rounded-lg border border-gray-300 px-4 py-2 text-sm text-gray-700 hover:bg-gray-100 disabled:opacity-60">Cancel order</button>
			<?php } ?>

			<?php if ($order->status === 'confirmed' && $order->fulfillment === 'delivery') { ?>
				<select id="shipperSelect" class="rounded-lg border border-gray-300 px-3 py-2 text-sm">
					<option value="">Choose shipper...</option>
					<?php foreach ($shippers as $sp) { ?>
					<option value="<?php echo $sp->id; ?>"><?php echo htmlspecialchars($sp->fullname); ?></option>
					<?php } ?>
				</select>
				<button @click="assignShipper()" :disabled="busy" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700 disabled:opacity-60">Assign shipper</button>
			<?php } ?>

			<?php if ($order->status === 'confirmed' && $order->fulfillment === 'pickup') { ?>
				<button @click="markReady()" :disabled="busy" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700 disabled:opacity-60">Mark ready for pickup</button>
			<?php } ?>

			<?php if ($order->status === 'processing' && $order->fulfillment === 'delivery') { ?>
				<button @click="markShipped()" :disabled="busy" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700 disabled:opacity-60">Mark shipped</button>
			<?php } ?>

			<?php if ($order->status === 'processing' && $order->fulfillment === 'pickup') { ?>
				<button @click="markReady()" :disabled="busy" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700 disabled:opacity-60">Mark ready for pickup</button>
			<?php } ?>

			<?php if ($order->status === 'ready_for_pickup') { ?>
				<button @click="markPickedUp()" :disabled="busy" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700 disabled:opacity-60">Mark picked up</button>
			<?php } ?>

			<?php if ($order->status === 'shipped') { ?>
				<button @click="markDelivered()" :disabled="busy" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700 disabled:opacity-60">Mark delivered</button>
			<?php } ?>
		</div>
	</div>
</div>

<script>
	function shopOrderAdmin() {
		return {
			busy: false,
			shortfalls: [],

			async post(url, data) {
				this.busy = true;
				try {
					const res = await Kyahi.postJSON(url, data);
					if (res.success) {
						Kyahi.alert('success', res.message || 'Done.');
						setTimeout(function () { window.location.reload(); }, 2000);
					} else {
						if (res.data && res.data.shortfalls) {
							this.shortfalls = res.data.shortfalls;
						}
						Kyahi.alert('error', res.message || Kyahi.msg('unknown'));
					}
					return res;
				} catch (e) { Kyahi.netError(e); } finally {
					this.busy = false;
				}
			},

			confirmOrder() { this.post('<?=base_url()?>shopadmin/confirm_order', { order_id: <?php echo $order->id; ?> }); },
			confirmPayment() { this.post('<?=base_url()?>shopadmin/confirm_payment', { order_id: <?php echo $order->id; ?> }); },
			declinePayment() {
				const note = prompt('Reason for declining:');
				if (note === null) return;
				this.post('<?=base_url()?>shopadmin/decline_payment', { order_id: <?php echo $order->id; ?>, note: note });
			},
			confirmAvailableOnly() { this.post('<?=base_url()?>shopadmin/confirm_available_only', { order_id: <?php echo $order->id; ?> }); },
			holdOrder() {
				const note = prompt('Note to customer:');
				if (note === null) return;
				this.post('<?=base_url()?>shopadmin/hold_order', { order_id: <?php echo $order->id; ?>, note: note });
			},
			cancelOrder() { this.post('<?=base_url()?>shopadmin/cancel_order', { order_id: <?php echo $order->id; ?> }); },
			assignShipper() {
				const sel = document.getElementById('shipperSelect');
				if (!sel || !sel.value) {
					Kyahi.alert('error', 'Please choose a shipper.');
					return;
				}
				this.post('<?=base_url()?>shopadmin/assign_shipper', { order_id: <?php echo $order->id; ?>, shipper_id: sel.value });
			},
			markShipped() { this.post('<?=base_url()?>shopadmin/mark_shipped', { order_id: <?php echo $order->id; ?> }); },
			markDelivered() { this.post('<?=base_url()?>shopadmin/mark_delivered', { order_id: <?php echo $order->id; ?> }); },
			markReady() { this.post('<?=base_url()?>shopadmin/mark_ready_pickup', { order_id: <?php echo $order->id; ?> }); },
			markPickedUp() { this.post('<?=base_url()?>shopadmin/mark_picked_up', { order_id: <?php echo $order->id; ?> }); }
		};
	}
</script>

<?php require_once 'partials/foot.php'; ?>
