<?php
    require_once 'includes/tailwind_header.php';
    require_once 'includes/alert.php';
?>
<div class="w-full">
	<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
		<h1 class="text-2xl font-semibold text-gray-900"><?php echo $this->lang->line('return_purchase_order'); ?></h1>
		<a href="<?=base_url()?>purchase_order/return_purchase_order" class="rounded-lg bg-accent px-4 py-2 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $this->lang->line('add_return_po'); ?></a>
	</div>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('return_po_number'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('suppliers'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('created_date'); ?></th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $this->lang->line('return_po_amount'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('status'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('action'); ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
				<?php
					$po_total = 0;
					if (count($results) > 0) {
						foreach ($results as $data) {
							$id = $data->id;
							$po_numb = $data->po_number;
							$po_date = $data->po_date;
							$status_id = $data->status;
							$grandtotal = $data->grandTotal;
							$supplier_name = $data->supplier_name;
							$po_total += $grandtotal;
				?>
					<tr>
						<td class="px-4 py-3 font-medium text-gray-900"><?php echo $po_numb; ?></td>
						<td class="px-4 py-3 text-gray-600"><?php echo $supplier_name; ?></td>
						<td class="px-4 py-3 text-gray-600"><?php echo date("$dateformat", strtotime($po_date)); ?></td>
						<td class="px-4 py-3 text-right text-gray-900"><?php echo number_format($grandtotal, 2); ?></td>
						<td class="px-4 py-3">
							<?php if ($status_id == '1') { ?>
							<span class="font-medium text-gray-600"><?php echo $this->lang->line('created'); ?></span>
							<?php } elseif ($status_id == '2') { ?>
							<span class="font-medium text-green-700"><?php echo $this->lang->line('success_status'); ?></span>
							<?php } else { ?>
							<span class="font-medium text-amber-600"><?php echo $this->lang->line('received_instock'); ?></span>
							<?php } ?>
						</td>
						<td class="px-4 py-3 whitespace-nowrap">
							<a href="<?=base_url()?>purchase_order/return_viewpo?id=<?php echo $id; ?>" class="cursor-pointer font-medium text-gray-700 hover:text-gray-900"><?php echo $this->lang->line('view'); ?></a>
						</td>
					</tr>
				<?php
						}
					} else {
				?>
					<tr><td colspan="6" class="px-4 py-6 text-center text-gray-400"><?php echo $this->lang->line('no_match_found'); ?></td></tr>
				<?php } ?>
					<tr>
						<td colspan="3" class="px-4 py-3 text-right font-semibold text-gray-700"><?php echo $this->lang->line('total'); ?></td>
						<td class="px-4 py-3 text-right font-bold text-gray-900"><?php echo number_format($po_total, 2); ?></td>
						<td class="px-4 py-3"></td>
						<td class="px-4 py-3"></td>
					</tr>
				</tbody>
			</table>
		</div>
	</div>

	<?php if (!empty($links)) { ?>
	<div class="mt-2 flex flex-wrap items-center justify-between gap-3">
		<div class="text-sm text-gray-500"><?php echo $displayshowingentries; ?></div>
		<?php echo $links; ?>
	</div>
	<?php } ?>
</div>

<?php
    require_once 'includes/tailwind_footer.php';
?>
