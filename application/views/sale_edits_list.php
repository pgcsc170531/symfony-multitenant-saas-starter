<?php
    require_once 'includes/tailwind_header.php';

    $lang_edit_sale_audit = $this->lang->line('sale_edit_audit');
    if (empty($lang_edit_sale_audit)) { $lang_edit_sale_audit = 'Sale Edit Audit'; }
?>
<div class="w-full">
	<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
		<div>
			<h1 class="text-2xl font-semibold text-gray-900"><?php echo $lang_edit_sale_audit; ?></h1>
			<p class="mt-1 text-sm text-gray-500">Every time a sale is edited, the change is recorded here together with how the difference was settled on the customer's account.</p>
		</div>
		<a href="<?=base_url()?>dashboard" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Back</a>
	</div>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600">Date</th>
						<th class="px-4 py-3 font-medium text-gray-600">Sale</th>
						<th class="px-4 py-3 font-medium text-gray-600">Customer</th>
						<th class="px-4 py-3 font-medium text-gray-600">Outlet</th>
						<th class="px-4 py-3 font-medium text-gray-600">Edited by</th>
						<th class="px-4 py-3 text-right font-medium text-gray-600">Old total</th>
						<th class="px-4 py-3 text-right font-medium text-gray-600">New total</th>
						<th class="px-4 py-3 text-right font-medium text-gray-600">Difference</th>
						<th class="px-4 py-3 font-medium text-gray-600">Details</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<?php if (empty($edits)) { ?>
					<tr><td colspan="9" class="px-4 py-6 text-center text-gray-400">No sale edits recorded yet.</td></tr>
					<?php } ?>
					<?php foreach ($edits as $e) {
						$diff = (float) $e->new_grandtotal - (float) $e->old_grandtotal;
						$before = json_decode($e->before_json, true);
						$after  = json_decode($e->after_json, true);
						if (!is_array($before)) { $before = array(); }
						if (!is_array($after)) { $after = array(); }
					?>
					<tr>
						<td class="px-4 py-3 text-gray-600"><?php echo $e->edited_datetime; ?></td>
						<td class="px-4 py-3 font-medium text-gray-900">#<?php echo $e->order_id; ?></td>
						<td class="px-4 py-3 text-gray-600"><?php echo htmlspecialchars($e->customer_name); ?></td>
						<td class="px-4 py-3 text-gray-600"><?php echo htmlspecialchars($e->outlet_name); ?></td>
						<td class="px-4 py-3 text-gray-600"><?php echo htmlspecialchars($e->edited_by); ?></td>
						<td class="px-4 py-3 text-right text-gray-900"><?php echo number_format($e->old_grandtotal, 2); ?></td>
						<td class="px-4 py-3 text-right text-gray-900"><?php echo number_format($e->new_grandtotal, 2); ?></td>
						<td class="px-4 py-3 text-right font-semibold <?php echo $diff > 0 ? 'text-amber-600' : ($diff < 0 ? 'text-green-700' : 'text-gray-500'); ?>"><?php echo number_format($diff, 2); ?></td>
						<td class="px-4 py-3">
							<details>
								<summary class="cursor-pointer text-gray-700 hover:text-gray-900">View</summary>
								<?php if (!empty($e->note)) { ?>
								<p class="mb-2 text-xs text-gray-600"><span class="font-semibold text-gray-700">Settlement:</span> <?php echo htmlspecialchars($e->note); ?></p>
								<?php } ?>
								<div class="grid grid-cols-1 gap-3 text-xs sm:grid-cols-2">
									<div>
										<p class="mb-1 font-semibold text-gray-700">Before</p>
										<ul class="space-y-0.5 text-gray-600">
										<?php foreach ($before as $b) { ?>
											<li><?php echo htmlspecialchars($b['product_name']); ?> — <?php echo $b['qty']; ?> × <?php echo number_format($b['price'], 2); ?></li>
										<?php } ?>
										</ul>
									</div>
									<div>
										<p class="mb-1 font-semibold text-gray-700">After</p>
										<ul class="space-y-0.5 text-gray-600">
										<?php foreach ($after as $a) { ?>
											<li><?php echo htmlspecialchars($a['product_name']); ?> — <?php echo $a['qty']; ?> × <?php echo number_format($a['price'], 2); ?></li>
										<?php } ?>
										</ul>
									</div>
								</div>
							</details>
						</td>
					</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
	</div>
</div>

<?php
    require_once 'includes/tailwind_footer.php';
?>
