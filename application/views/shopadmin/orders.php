<?php $current = 'orders'; require_once 'partials/head.php'; ?>

<h1 class="mb-4 text-xl font-semibold text-gray-900">Incoming orders</h1>

<div class="mb-4 flex flex-wrap gap-2 text-sm">
	<?php
		$tabs = array('pending' => 'Pending', 'confirmed' => 'Confirmed', 'processing' => 'Processing', 'ready_for_pickup' => 'Ready for pickup', 'shipped' => 'Shipped', 'delivered' => 'Delivered', 'picked_up' => 'Picked up', 'cancelled' => 'Cancelled', 'all' => 'All');
		foreach ($tabs as $key => $label) {
			$active = (isset($status) && $status === $key) ? 'bg-gray-900 text-white' : 'border border-gray-300 text-gray-600 hover:bg-gray-100';
			echo '<a href="' . base_url() . 'shopadmin/orders/' . $key . '" class="rounded-full px-3 py-1 text-xs ' . $active . '">' . $label . '</a>';
		}
	?>
</div>

<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
	<!-- Phones: 8 columns can't fit, so scroll the table sideways instead of
	     stretching the page (which was breaking the whole layout). -->
	<div class="overflow-x-auto overscroll-contain">
	<table class="min-w-full whitespace-nowrap text-sm">
		<thead class="border-b border-gray-100 bg-gray-50 text-left text-xs text-gray-500">
			<tr>
				<th class="px-4 py-3">Order</th>
				<th class="px-4 py-3">Customer</th>
				<th class="px-4 py-3">Items</th>
				<th class="px-4 py-3">Total</th>
				<th class="px-4 py-3">Fulfillment</th>
				<th class="px-4 py-3">Payment</th>
				<th class="px-4 py-3">Status</th>
				<th class="px-4 py-3"></th>
			</tr>
		</thead>
		<tbody class="divide-y divide-gray-100">
			<?php if (empty($orders)) { ?>
				<tr><td colspan="8" class="px-4 py-8 text-center text-gray-500">No orders.</td></tr>
			<?php } ?>
			<?php foreach ($orders as $o) { ?>
			<tr>
				<td class="px-4 py-3 font-medium text-gray-900"><?php echo $o->order_number; ?><br><span class="text-xs text-gray-400"><?php echo $o->created_datetime; ?></span></td>
				<td class="px-4 py-3"><?php echo htmlspecialchars($o->customer_name); ?><br><span class="text-xs text-gray-400"><?php echo htmlspecialchars($o->customer_mobile); ?></span></td>
				<td class="px-4 py-3"><?php echo $o->item_count; ?></td>
				<td class="px-4 py-3 font-semibold"><?php echo number_format($o->grandtotal, 2); ?></td>
				<td class="px-4 py-3"><?php echo $o->fulfillment; ?></td>
				<td class="px-4 py-3"><?php echo $o->payment_mode; ?><br><span class="text-xs text-gray-400"><?php echo $o->payment_status; ?></span></td>
				<td class="px-4 py-3"><span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs"><?php echo $o->status; ?></span></td>
				<td class="px-4 py-3 text-right"><a href="<?=base_url()?>shopadmin/order_detail/<?php echo $o->id; ?>" class="font-medium text-gray-900 underline">View</a></td>
			</tr>
			<?php } ?>
		</tbody>
	</table>
	</div>
</div>

<?php require_once 'partials/foot.php'; ?>
