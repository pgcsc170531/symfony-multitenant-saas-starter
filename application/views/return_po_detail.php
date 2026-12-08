<?php
    require_once 'includes/tailwind_header.php';

    $poDtaData = $this->Constant_model->getDataOneColumn('return_purchases', 'id', $id);

    if (count($poDtaData) == 0) {
        redirect(base_url());
    }

    $po_numb          = $poDtaData[0]->po_number;
    $po_outlet_name   = $poDtaData[0]->outlet_name;
    $po_supplier_name = $poDtaData[0]->supplier_name;
    $po_date          = $poDtaData[0]->po_date;
    $po_note          = $poDtaData[0]->note;
    $po_status        = $poDtaData[0]->status;

    $po_date_display = $po_date;
    if (!empty($po_date) && strtotime($po_date) !== false) {
        $po_date_display = date($dateformat, strtotime($po_date));
    }

    if ($po_status == '1') {
        $status_label = $this->lang->line('created');
        $status_color = 'bg-gray-100 text-gray-700';
    } elseif ($po_status == '2') {
        $status_label = $this->lang->line('success_status');
        $status_color = 'bg-green-100 text-green-700';
    } else {
        $status_label = $this->lang->line('received_instock');
        $status_color = 'bg-amber-100 text-amber-700';
    }
?>

<div class="w-full">
	<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
		<h1 class="text-2xl font-semibold text-gray-900"><?php echo $this->lang->line('return_purchase_order'); ?></h1>
		<a href="<?=base_url()?>purchase_order/return_po_view" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $this->lang->line('back'); ?></a>
	</div>

	<div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
		<div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
			<div><span class="text-sm text-gray-500"><?php echo $this->lang->line('return_po_number'); ?></span><div class="font-medium text-gray-900"><?php echo $po_numb; ?></div></div>
			<div><span class="text-sm text-gray-500"><?php echo $this->lang->line('outlets'); ?></span><div class="font-medium text-gray-900"><?php echo $po_outlet_name; ?></div></div>
			<div><span class="text-sm text-gray-500"><?php echo $this->lang->line('suppliers'); ?></span><div class="font-medium text-gray-900"><?php echo $po_supplier_name; ?></div></div>
			<div><span class="text-sm text-gray-500"><?php echo $this->lang->line('created_date'); ?></span><div class="font-medium text-gray-900"><?php echo $po_date_display; ?></div></div>
			<div class="sm:col-span-2"><span class="text-sm text-gray-500"><?php echo $this->lang->line('note'); ?></span><div class="font-medium text-gray-900"><?php echo $po_note; ?></div></div>
			<div><span class="text-sm text-gray-500"><?php echo $this->lang->line('status'); ?></span><div><span class="mt-1 inline-flex rounded-full px-3 py-1 text-xs font-medium <?php echo $status_color; ?>"><?php echo $status_label; ?></span></div></div>
		</div>
	</div>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('product_code'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('product_name'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('return_qty'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('each_cost'); ?> (<?php echo $currency; ?>)</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<?php
                        $poItemData = $this->Constant_model->getDataOneColumnSortColumn('return_purchase_order_items', 'po_id', $id, 'id', 'ASC');
                        foreach ($poItemData as $it) {
                            $po_item_pcode = $it->product_code;
                            $po_item_qty   = $it->ordered_qty;
                            $po_rec_cost   = $it->cost;

                            $poNameResult = $this->db->query("SELECT name FROM products WHERE code = '$po_item_pcode'");
                            $po_name = $poNameResult->num_rows() > 0 ? $poNameResult->row()->name : ''; ?>
					<tr>
						<td class="px-4 py-3 text-gray-900"><?php echo $po_item_pcode; ?></td>
						<td class="px-4 py-3 text-gray-600"><?php echo $po_name; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo $po_item_qty; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo number_format($po_rec_cost, 2, '.', ''); ?></td>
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
