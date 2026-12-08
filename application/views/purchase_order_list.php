<?php
    require_once 'includes/tailwind_header.php';
    require_once 'includes/alert.php';

    $lang_total         = $this->lang->line('total');
    $lang_checked_audit = $this->lang->line('checked_by_audit');
    $lang_received      = $this->lang->line('received_instock');
    $lang_po_value      = $this->lang->line('po_purchase_value');
    $lang_delete        = $this->lang->line('delete');
?>
<script>
	async function poDelete(id, numb) {
		if (!confirm('<?php echo addslashes($lang_delete); ?>: ' + numb + '?')) { return; }
		try {
			const res = await fetch('<?=base_url()?>purchase_order/deletePO?id=' + id + '&po_numb=' + encodeURIComponent(numb), { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
			const data = await res.json();
			if (data.success) { Kyahi.alert('success', data.message); setTimeout(function () { location.reload(); }, 2000); }
			else { Kyahi.alert('error', data.message); }
		} catch (e) { Kyahi.netError(e); }
	}
</script>

<div class="w-full">
	<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
		<h1 class="text-2xl font-semibold text-gray-900"><?php echo $lang_purchase_order; ?></h1>
		<div class="flex flex-wrap items-center gap-2">
			
			<a href="<?=base_url()?>purchase_order/create_purchase_order" class="rounded-lg bg-accent px-4 py-2 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_create_purchase_order; ?></a>
			
			<?php if ($this->Constant_model->can('return_purchase_order')) { ?>
			<a href="<?=base_url()?>purchase_order/return_purchase_order" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $this->lang->line('add_return_po'); ?></a>
			<?php } ?>
			<a href="<?=base_url()?>purchase_order/product_report" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $this->lang->line('purchase_product_report'); ?></a>
		</div>
	</div>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_purchase_order_number; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_suppliers; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_created_date; ?></th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $lang_po_value; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_status; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_action; ?></th>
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
							<span class="font-medium text-gray-600"><?php echo $lang_created; ?></span>
							<?php } elseif ($status_id == '2') { ?>
							<span class="font-medium text-amber-600"><?php echo $lang_checked_audit; ?></span>
							<?php } elseif ($status_id == '3') { ?>
							<span class="font-medium text-green-700"><?php echo $lang_received; ?></span>
							<?php } ?>
							<?php if (isset($data->is_edited) && $data->is_edited == 1) { ?>
							<span class="ml-2 inline-flex rounded-full bg-orange-100 px-2 py-0.5 text-xs font-medium text-orange-700"><?php echo $this->lang->line('edited'); ?></span>
							<?php } ?>
						</td>
						<td class="px-4 py-3 whitespace-nowrap">
							<?php if ($status_id == '1') { ?>
								<a href="<?=base_url()?>purchase_order/editpo?id=<?php echo $id; ?>" class="cursor-pointer font-medium text-accent hover:text-accent-dark"><?php echo $lang_edit; ?></a>
								<?php if ($user_role == '2') { ?>
								<button type="button" onclick="poDelete('<?php echo $id; ?>', '<?php echo $po_numb; ?>')" class="ml-3 cursor-pointer font-medium text-red-600 hover:text-red-800"><?php echo $lang_delete; ?></button>
								<?php } ?>
							<?php } elseif ($status_id == '2') { ?>
								<a href="<?=base_url()?>purchase_order/editpo?id=<?php echo $id; ?>" class="cursor-pointer font-medium text-accent hover:text-accent-dark"><?php echo $lang_edit; ?></a>
								<a href="<?=base_url()?>purchase_order/receivepo?id=<?php echo $id; ?>" class="ml-3 cursor-pointer font-medium text-gray-700 hover:text-gray-900"><?php echo $lang_receive; ?></a>
								<a href="<?=base_url()?>purchase_order/viewpo?id=<?php echo $id; ?>" class="ml-3 cursor-pointer font-medium text-gray-700 hover:text-gray-900"><?php echo $lang_view; ?></a>
								<?php if ($user_role < 3) { ?>
								<button type="button" onclick="poDelete('<?php echo $id; ?>', '<?php echo $po_numb; ?>')" class="ml-3 cursor-pointer font-medium text-red-600 hover:text-red-800"><?php echo $lang_delete; ?></button>
								<?php } ?>
							<?php } else { ?>
								<a href="<?=base_url()?>purchase_order/viewpo?id=<?php echo $id; ?>" class="cursor-pointer font-medium text-gray-700 hover:text-gray-900"><?php echo $lang_view; ?></a>
							<?php } ?>
						</td>
					</tr>
				<?php
						}
					} else {
				?>
					<tr><td colspan="6" class="px-4 py-6 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td></tr>
				<?php } ?>
					<tr>
						<td colspan="3" class="px-4 py-3 text-right font-semibold text-gray-700"><?php echo $lang_total; ?></td>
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
