<?php
    require_once 'includes/tailwind_header.php';

    $total_loss_gain = 0;

    // Defensive: a report is opened from the list with a real count id, but a
    // stale bookmark or a count removed in another tab can still reach here.
    // Printing PHP notices on top of a hand-out report is worse than saying so.
    if (!isset($stock_take) || !is_object($stock_take)) {
        ?>
        <div class="m-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
            <?php echo $this->lang->line('stock_take_not_found'); ?>
            <a href="<?=base_url()?>stock_take/index" class="ms-2 font-semibold underline"><?php echo $this->lang->line('back_to_list'); ?></a>
        </div>
        <?php
        require_once 'includes/footer.php';
        return;
    }
?>

<div class="w-full">
	<div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $this->lang->line('stock_take_report'); ?></h1>
		<a href="<?=base_url()?>stock_take/index" class="rounded-lg border border-gray-300 px-4 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $this->lang->line('back_to_list'); ?></a>
	</div>

	<div class="mb-6 grid grid-cols-1 gap-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:grid-cols-3">
		<div>
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $this->lang->line('reference_no'); ?></div>
			<div class="mt-1 text-sm font-semibold text-gray-900"><?php echo $stock_take->reference_no; ?></div>
		</div>
		<div>
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $this->lang->line('status'); ?></div>
			<div class="mt-1"><span class="rounded bg-green-100 px-2 py-0.5 text-xs font-semibold text-green-700"><?php echo $this->lang->line('completed'); ?></span></div>
		</div>
		<div>
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $this->lang->line('date_closed'); ?></div>
			<div class="mt-1 text-sm font-semibold text-gray-900"><?php echo date('d-m-Y H:i A', strtotime($stock_take->closed_datetime)); ?></div>
		</div>
	</div>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_product_code; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_product_name; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('expected_qty'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('counted_qty'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('variance'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('unit_cost'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('variance_value'); ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<?php if (count($items) > 0) {
                        foreach ($items as $item) {
                            $total_loss_gain += $item->variance_value; ?>
					<tr>
						<td class="px-4 py-3 font-medium text-gray-900"><?php echo $item->product_code; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo $item->name; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo $item->system_qty; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo $item->counted_qty; ?></td>
						<td class="px-4 py-3 font-semibold <?php echo ($item->variance < 0) ? 'text-red-600' : (($item->variance > 0) ? 'text-green-600' : 'text-gray-500'); ?>">
							<?php echo ($item->variance > 0 ? '+' : '') . $item->variance; ?>
						</td>
						<td class="px-4 py-3 text-gray-900"><?php echo number_format($item->cost_price, 2); ?></td>
						<td class="px-4 py-3 font-semibold <?php echo ($item->variance_value < 0) ? 'text-red-600' : (($item->variance_value > 0) ? 'text-green-600' : 'text-gray-500'); ?>">
							<?php echo ($item->variance_value > 0 ? '+' : '') . number_format($item->variance_value, 2); ?>
						</td>
					</tr>
					<?php }
                    } else { ?>
					<tr>
						<td colspan="7" class="px-4 py-8 text-center text-gray-400"><?php echo $this->lang->line('no_items_counted'); ?></td>
					</tr>
					<?php } ?>
				</tbody>
				<?php if (count($items) > 0) { ?>
				<tfoot>
					<tr class="bg-gray-50">
						<td colspan="6" class="px-4 py-3 text-right font-bold text-gray-900"><?php echo $this->lang->line('net_total_loss_gain'); ?>:</td>
						<td class="px-4 py-3 text-base font-bold <?php echo ($total_loss_gain < 0) ? 'text-red-600' : 'text-green-600'; ?>">
							<?php echo ($total_loss_gain > 0 ? '+' : '') . number_format($total_loss_gain, 2); ?>
						</td>
					</tr>
				</tfoot>
				<?php } ?>
			</table>
		</div>
	</div>
</div>

<?php
    require_once 'includes/alert.php';
    require_once 'includes/tailwind_footer.php';
?>