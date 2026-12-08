<?php require_once 'partials/head.php'; ?>

<?php
    $track_fulfillment = isset($order->fulfillment) ? $order->fulfillment : 'pickup';
    $track_status      = isset($order->status) ? $order->status : 'pending';

    if ($track_fulfillment === 'delivery') {
        $track_steps = array('Order placed', 'Payment confirmed', 'Processing', 'Shipped', 'Delivered');
    } else {
        $track_steps = array('Order placed', 'Payment confirmed', 'Ready for pickup', 'Picked up');
    }

    $track_current = 1;
    if ($track_status === 'confirmed') {
        $track_current = 2;
    } elseif ($track_fulfillment === 'delivery' && $track_status === 'processing') {
        $track_current = 3;
    } elseif ($track_fulfillment === 'delivery' && $track_status === 'shipped') {
        $track_current = 4;
    } elseif ($track_fulfillment === 'delivery' && $track_status === 'delivered') {
        $track_current = 5;
    } elseif ($track_fulfillment === 'pickup' && $track_status === 'ready_for_pickup') {
        $track_current = 3;
    } elseif ($track_fulfillment === 'pickup' && $track_status === 'picked_up') {
        $track_current = 4;
    } elseif ($track_status === 'cancelled') {
        $track_current = -1;
    }
?>

<main class="mx-auto w-full max-w-3xl flex-1 px-4 py-6">
	<div class="mb-4 flex items-center justify-between">
		<a href="<?=base_url()?>shop" class="text-sm text-gray-500 hover:text-gray-800">&larr; Back to shop</a>
	</div>

	<div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
		<div class="flex items-start justify-between">
			<div>
				<h1 class="text-lg font-semibold text-gray-900"><?php echo $order->order_number; ?></h1>
				<p class="mt-1 text-sm text-gray-500"><?php echo $order->created_datetime; ?></p>
			</div>
			<span class="rounded-full bg-gray-100 px-3 py-1 text-xs font-medium text-gray-700"><?php echo $order->status; ?></span>
		</div>

		<?php if ($track_current === -1) { ?>
		<div class="mt-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm font-medium text-red-700">Order cancelled</div>
		<?php } else { ?>
		<div class="mt-5 overflow-x-auto border-t border-gray-100 pt-5">
			<div class="flex min-w-max items-start">
				<?php foreach ($track_steps as $i => $label) {
					$done   = ($i < $track_current) || ($track_current >= count($track_steps));
					$active = ($i === $track_current);
				?>
					<?php if ($i > 0) { ?>
					<div class="mt-3.5 h-0.5 flex-1 <?php echo $done ? 'bg-green-500' : 'bg-gray-200'; ?>"></div>
					<?php } ?>
					<div class="flex flex-col items-center px-1">
						<div class="flex h-7 w-7 items-center justify-center rounded-full text-xs font-bold <?php echo $done ? 'bg-green-500 text-white' : ($active ? 'bg-gray-900 text-white ring-4 ring-gray-100' : 'bg-gray-200 text-gray-500'); ?>">
							<?php echo $done ? '✓' : ($i + 1); ?>
						</div>
						<p class="mt-1.5 w-20 text-center text-[10px] leading-tight sm:text-xs <?php echo $done ? 'font-medium text-green-700' : ($active ? 'font-semibold text-gray-900' : 'text-gray-400'); ?>"><?php echo $label; ?></p>
					</div>
				<?php } ?>
			</div>
		</div>
		<?php } ?>

		<div class="mt-4 grid grid-cols-2 gap-3 text-sm">
			<div class="rounded-lg bg-gray-50 p-3">
				<p class="text-xs text-gray-500">Fulfillment</p>
				<p class="font-medium text-gray-900"><?php echo $order->fulfillment; ?></p>
			</div>
			<div class="rounded-lg bg-gray-50 p-3">
				<p class="text-xs text-gray-500">Payment</p>
				<p class="font-medium text-gray-900"><?php echo $order->payment_mode; ?> · <?php echo $order->payment_status; ?></p>
			</div>
			<?php if ($order->fulfillment === 'delivery') { ?>
			<div class="col-span-2 rounded-lg bg-gray-50 p-3">
				<p class="text-xs text-gray-500">Delivery address</p>
				<p class="font-medium text-gray-900"><?php echo htmlspecialchars($order->delivery_address); ?>, <?php echo htmlspecialchars($order->delivery_city); ?></p>
			</div>
			<?php } ?>
		</div>

		<div class="mt-5 border-t border-gray-100 pt-4">
			<?php foreach ($order->items as $item) { ?>
			<div class="flex items-center justify-between py-2 text-sm">
				<div>
					<p class="font-medium text-gray-900"><?php echo htmlspecialchars($item->product_name); ?></p>
					<p class="text-xs text-gray-500"><?php echo $currency; ?><?php echo number_format($item->price, 2); ?> × <?php echo $item->qty; ?></p>
				</div>
				<p class="font-semibold text-gray-900"><?php echo $currency; ?><?php echo number_format($item->line_total, 2); ?></p>
			</div>
			<?php } ?>
		</div>

		<div class="mt-4 space-y-1 border-t border-gray-100 pt-4 text-sm">
			<div class="flex justify-between"><span class="text-gray-600">Subtotal</span><span class="font-medium"><?php echo $currency; ?><?php echo number_format($order->subtotal, 2); ?></span></div>
			<div class="flex justify-between"><span class="text-gray-600">Delivery fee</span><span class="font-medium"><?php echo $currency; ?><?php echo number_format($order->delivery_fee, 2); ?></span></div>
			<div class="flex justify-between text-base font-semibold"><span>Total</span><span><?php echo $currency; ?><?php echo number_format($order->grandtotal, 2); ?></span></div>
		</div>

		<?php if ($order->payment_mode === 'bank_transfer' && in_array($order->payment_status, array('pending_confirmation', 'unpaid', 'declined'))) { ?>
		<div class="mt-6 rounded-lg border border-gray-200 p-4" x-data="shopOrder()">
			<h2 class="text-sm font-semibold text-gray-900">How to pay</h2>
			<p class="mt-1 text-xs text-gray-500">Transfer the total amount to the account below, then send your proof on WhatsApp so we can verify it quickly.</p>

			<div class="mt-3 space-y-1 rounded-lg bg-gray-50 p-3 text-sm">
				<?php $bank = shop_payment_bank_details(); ?>
				<?php if (!empty($bank['bank_name'])) { ?><p><span class="text-gray-500">Bank:</span> <span class="font-medium text-gray-900"><?php echo htmlspecialchars($bank['bank_name']); ?></span></p><?php } ?>
				<?php if (!empty($bank['account_name'])) { ?><p><span class="text-gray-500">Account name:</span> <span class="font-medium text-gray-900"><?php echo htmlspecialchars($bank['account_name']); ?></span></p><?php } ?>
				<?php if (!empty($bank['account_number'])) { ?><p><span class="text-gray-500">Account number:</span> <span class="font-medium text-gray-900"><?php echo htmlspecialchars($bank['account_number']); ?></span></p><?php } ?>
				<p><span class="text-gray-500">Order ID:</span> <span class="font-medium text-gray-900"><?php echo htmlspecialchars($order->order_number); ?></span></p>
				<p><span class="text-gray-500">Amount:</span> <span class="font-medium text-gray-900"><?php echo $currency; ?><?php echo number_format($order->grandtotal, 2); ?></span></p>
			</div>

			<?php $wa = shop_payment_whatsapp(); if (!empty($wa)) { ?>
			<button type="button" @click="sendWhatsApp()"
				class="mt-3 w-full rounded-lg bg-green-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-green-700">
				Send payment proof on WhatsApp
			</button>
			<?php } ?>

			<?php if (!empty($order->proof_sent_datetime)) { ?>
			<p class="mt-3 rounded-lg bg-green-50 px-3 py-2 text-xs font-medium text-green-700">Proof sent — we'll confirm your payment shortly.</p>
			<?php } else { ?>
			<button type="button" @click="markProofSent()" :disabled="marking"
				class="mt-3 w-full rounded-lg border border-green-600 px-4 py-2.5 text-sm font-medium text-green-700 hover:bg-green-50 disabled:opacity-60">
				<span x-show="!marking">I've sent my payment proof on WhatsApp</span>
				<span x-show="marking">Saving…</span>
			</button>
			<?php } ?>

			<div class="mt-3 text-center">
				<button type="button" @click="showUpload = !showUpload" class="text-xs text-gray-500 underline hover:text-gray-700">Or upload proof here</button>
			</div>

			<div x-show="showUpload" x-cloak class="mt-3 border-t border-gray-100 pt-3">
				<p class="text-xs text-gray-500">JPG, PNG or WEBP, up to 2 MB.</p>
				<form @submit.prevent="upload()" class="mt-2 space-y-3">
					<input type="file" name="proof" accept=".jpg,.jpeg,.png,.webp" required
						class="block w-full text-sm text-gray-600 file:mr-3 file:rounded-lg file:border-0 file:bg-gray-900 file:px-3 file:py-2 file:text-xs file:font-medium file:text-white" />
					<button type="submit" :disabled="uploading"
						class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700 disabled:opacity-60">
						<span x-show="!uploading">Upload proof</span>
						<span x-show="uploading">Uploading...</span>
					</button>
				</form>
			</div>
		</div>
		<?php } ?>

		<?php if (!empty($order->payments)) { ?>
		<div class="mt-6">
			<h2 class="mb-2 text-sm font-semibold text-gray-900">Payments</h2>
			<?php foreach ($order->payments as $p) { ?>
			<div class="flex items-center justify-between rounded-lg bg-gray-50 px-3 py-2 text-sm">
				<span class="text-gray-600"><?php echo $p->payment_method_name; ?></span>
				<span class="font-medium"><?php echo $p->status; ?></span>
			</div>
			<?php } ?>
		</div>
		<?php } ?>
	</div>
</main>

<script>
	function shopOrder() {
		return {
			uploading: false,
			showUpload: false,
			marking: false,

			sendWhatsApp() {
				const number = '<?php echo shop_payment_whatsapp(); ?>';
				const orderNo = '<?php echo addslashes($order->order_number); ?>';
				const amount = '<?php echo $currency; ?><?php echo number_format($order->grandtotal, 2); ?>';
				const name = '<?php echo addslashes(isset($order->customer_name) ? $order->customer_name : ''); ?>';
				const msg = 'Hello, I just placed order ' + orderNo + ' for ' + amount + '. My name is ' + name + '. Sending my payment proof below.';
				window.open('https://wa.me/' + number + '?text=' + encodeURIComponent(msg), '_blank');
			},

			async markProofSent() {
				this.marking = true;
				try {
					const res = await Kyahi.postJSON('<?=base_url()?>shop/mark_proof_sent', {
						order_id: '<?php echo $order->id; ?>'
					});
					if (res.success) {
						Kyahi.alert('success', res.message || 'Noted.');
						setTimeout(function () { window.location.reload(); }, 2000);
					} else {
						Kyahi.alert('error', res.message || Kyahi.msg('unknown'));
					}
				} catch (e) { Kyahi.netError(e); } finally {
					this.marking = false;
				}
			},

			async upload() {
				this.uploading = true;
				try {
					const form = this.$el.closest('form');
					const fd = new FormData(form);
					fd.append('order_id', '<?php echo $order->id; ?>');
					const res = await fetch('<?=base_url()?>shop/upload_proof', {
						method: 'POST',
						headers: { 'X-Requested-With': 'XMLHttpRequest' },
						body: fd
					}).then(function (r) { return r.json(); });

					if (res.success) {
						Kyahi.alert('success', res.message || 'Proof uploaded.');
						setTimeout(function () { window.location.reload(); }, 2000);
					} else {
						Kyahi.alert('error', res.message || Kyahi.msg('unknown'));
					}
				} catch (e) { Kyahi.netError(e); } finally {
					this.uploading = false;
				}
			}
		};
	}
</script>

<?php require_once 'partials/foot.php'; ?>
