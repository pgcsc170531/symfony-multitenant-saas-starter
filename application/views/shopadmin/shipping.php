<?php $current = 'shipping'; require_once 'partials/head.php'; ?>

<h1 class="mb-4 text-xl font-semibold text-gray-900">Shipping &amp; fulfilment</h1>

<div class="space-y-3">
	<?php if (empty($orders)) { ?>
		<p class="text-sm text-gray-500">No orders.</p>
	<?php } ?>

	<?php foreach ($orders as $o) { ?>
	<div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm" x-data="shippingRow(<?php echo $o->id; ?>)">
		<div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
			<div>
				<p class="font-semibold text-gray-900"><?php echo $o->order_number; ?></p>
				<p class="text-sm text-gray-500"><?php echo htmlspecialchars($o->customer_name); ?> · <?php echo htmlspecialchars($o->customer_mobile); ?></p>
				<p class="mt-1 text-xs text-gray-400"><?php echo $o->fulfillment; ?> · <span class="font-medium"><?php echo $o->status; ?></span></p>
				<?php if ($o->fulfillment === 'delivery') { ?>
					<p class="mt-1 text-xs text-gray-400"><?php echo htmlspecialchars($o->delivery_address); ?>, <?php echo htmlspecialchars($o->delivery_city); ?></p>
				<?php } ?>
			</div>

			<div class="flex flex-wrap items-center gap-2">
				<?php if ($o->status === 'confirmed' && $o->fulfillment === 'delivery') { ?>
					<select data-shipper="<?php echo $o->id; ?>" class="rounded-lg border border-gray-300 px-2 py-1.5 text-xs">
						<option value="">Shipper...</option>
						<?php foreach ($shippers as $sp) { ?>
						<option value="<?php echo $sp->id; ?>"><?php echo htmlspecialchars($sp->fullname); ?></option>
						<?php } ?>
					</select>
					<button @click="assign(<?php echo $o->id; ?>)" class="rounded-lg bg-gray-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-gray-700">Assign</button>
				<?php } ?>

				<?php if ($o->status === 'processing' && $o->fulfillment === 'delivery') { ?>
					<button @click="markShipped()" class="rounded-lg bg-gray-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-gray-700">Mark shipped</button>
				<?php } ?>

				<?php if ($o->status === 'shipped') { ?>
					<button @click="markDelivered()" class="rounded-lg bg-gray-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-gray-700">Mark delivered</button>
				<?php } ?>

				<?php if ($o->status === 'confirmed' && $o->fulfillment === 'pickup') { ?>
					<button @click="markReady()" class="rounded-lg bg-gray-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-gray-700">Ready for pickup</button>
				<?php } ?>

				<?php if ($o->status === 'ready_for_pickup') { ?>
					<button @click="markPickedUp()" class="rounded-lg bg-gray-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-gray-700">Picked up</button>
				<?php } ?>

				<a href="<?=base_url()?>shopadmin/order_detail/<?php echo $o->id; ?>" class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs text-gray-700 hover:bg-gray-100">View</a>
			</div>
		</div>
	</div>
	<?php } ?>
</div>

<script>
	function shippingRow(orderId) {
		return {
			order_id: orderId,

			async post(url, data) {
				const res = await Kyahi.postJSON(url, data || { order_id: this.order_id });
				Kyahi.alert(res.success ? 'success' : 'error', res.message || 'Done.');
				if (res.success) setTimeout(function () { window.location.reload(); }, 2000);
			},

			assign(oid) {
				const sel = document.querySelector('[data-shipper="' + oid + '"]');
				if (!sel || !sel.value) { Kyahi.alert('error', 'Please choose a shipper.'); return; }
				this.post('<?=base_url()?>shopadmin/assign_shipper', { order_id: oid, shipper_id: sel.value });
			},
			markShipped() { this.post('<?=base_url()?>shopadmin/mark_shipped'); },
			markDelivered() { this.post('<?=base_url()?>shopadmin/mark_delivered'); },
			markReady() { this.post('<?=base_url()?>shopadmin/mark_ready_pickup'); },
			markPickedUp() { this.post('<?=base_url()?>shopadmin/mark_picked_up'); }
		};
	}
</script>

<?php require_once 'partials/foot.php'; ?>
