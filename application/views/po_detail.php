<?php
    require_once 'includes/tailwind_header.php';

    $poDtaData = $this->Constant_model->getDataOneColumn('purchase_order', 'id', $id);

    if (count($poDtaData) == 0) {
        redirect(base_url());
    }

    $po_numb           = $poDtaData[0]->po_number;
    $po_outlet_name    = $poDtaData[0]->outlet_name;
    $po_supplier_name  = $poDtaData[0]->supplier_name;
    $po_date           = $poDtaData[0]->po_date;
    $po_note           = $poDtaData[0]->note;
    $po_status         = $poDtaData[0]->status;
    $discount          = $poDtaData[0]->discount_amount;
    $subTotal          = $poDtaData[0]->subTotal;
    $taxTotal          = $poDtaData[0]->tax;
    $grandTotal        = $poDtaData[0]->grandTotal;
    $supplier_tax_per  = $poDtaData[0]->supplier_tax;

    // Legacy side-effect preserved: recompute sale_value from received items.
    $poItemData = $this->Constant_model->getDataOneColumnSortColumn('purchase_order_items', 'po_id', $id, 'id', 'ASC');
    $tpvalue = 0;
    foreach ($poItemData as $it) {
        $tpvalue += ((float) $it->received_qty * (float) $it->price);
    }
    $this->db->where('id', $id);
    $this->db->update('purchase_order', array('sale_value' => $tpvalue));

    $lang_waiting_from_supplier = $this->lang->line('waiting_from_supplier');

    $po_date_display = $po_date;
    if (!empty($po_date) && strtotime($po_date) !== false) {
        $po_date_display = date($dateformat, strtotime($po_date));
    }

    if ($po_status == '1') {
        $status_label = $lang_created;
        $status_color = 'bg-gray-100 text-gray-700';
    } elseif ($po_status == '2') {
        $status_label = $lang_sent_to_supplier;
        $status_color = 'bg-amber-100 text-amber-700';
    } else {
        $status_label = $lang_received_from_supplier;
        $status_color = 'bg-green-100 text-green-700';
    }

    $po_edited = isset($poDtaData[0]->is_edited) ? $poDtaData[0]->is_edited : 0;
?>

<div class="w-full">
	<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
		<h1 class="text-2xl font-semibold text-gray-900"><?php echo $lang_received_from_supplier; ?></h1>
		<div class="flex gap-2">
			<?php if ($po_status != '1') { ?>
			<a href="<?=base_url()?>purchase_order/exportPurchaseOrder?id=<?php echo $id; ?>" target="_blank" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_print_purchase_order; ?></a>
			<?php } ?>
			<a href="<?=base_url()?>purchase_order/po_view" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_back; ?></a>
		</div>
	</div>

	<div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
		<div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
			<div><span class="text-sm text-gray-500"><?php echo $lang_purchase_order_number; ?></span><div class="font-medium text-gray-900"><?php echo $po_numb; ?></div></div>
			<div><span class="text-sm text-gray-500"><?php echo $lang_outlets; ?></span><div class="font-medium text-gray-900"><?php echo $po_outlet_name; ?></div></div>
			<div><span class="text-sm text-gray-500"><?php echo $lang_suppliers; ?></span><div class="font-medium text-gray-900"><?php echo $po_supplier_name; ?></div></div>
			<div><span class="text-sm text-gray-500"><?php echo $lang_created_date; ?></span><div class="font-medium text-gray-900"><?php echo $po_date_display; ?></div></div>
			<div class="sm:col-span-2"><span class="text-sm text-gray-500"><?php echo $lang_note; ?></span><div class="font-medium text-gray-900"><?php echo $po_note; ?></div></div>
			<div><span class="text-sm text-gray-500"><?php echo $lang_purchase_order_status; ?></span><div class="flex items-center gap-2"><span class="mt-1 inline-flex rounded-full px-3 py-1 text-xs font-medium <?php echo $status_color; ?>"><?php echo $status_label; ?></span><?php if ($po_edited == 1) { ?><span class="mt-1 inline-flex rounded-full bg-orange-100 px-2 py-0.5 text-xs font-medium text-orange-700"><?php echo $this->lang->line('edited'); ?></span><?php } ?></div></div>
		</div>
	</div>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_product_code; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_product_name; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_ordered_quantity; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_received_quantity; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_each_cost; ?> (<?php echo $currency; ?>)</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<?php foreach ($poItemData as $it) {
                        $po_item_pcode = $it->product_code;
                        $po_item_qty   = $it->ordered_qty;
                        $po_rec_qty    = $it->received_qty;
                        $po_rec_cost   = $it->cost;

                        $poNameResult = $this->db->query("SELECT name FROM products WHERE code = '$po_item_pcode'");
                        $po_name = $poNameResult->num_rows() > 0 ? $poNameResult->row()->name : ''; ?>
					<tr>
						<td class="px-4 py-3 text-gray-900"><?php echo $po_item_pcode; ?></td>
						<td class="px-4 py-3 text-gray-600"><?php echo $po_name; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo $po_item_qty; ?></td>
						<td class="px-4 py-3 text-gray-900">
							<?php if ($po_status == '2') {
                                echo $lang_waiting_from_supplier;
                            } else {
                                echo $po_rec_qty;
                            } ?>
						</td>
						<td class="px-4 py-3 text-gray-900">
							<?php if ($po_status == '2') {
                                echo $lang_waiting_from_supplier;
                            } else {
                                echo number_format($po_rec_cost, 2, '.', '');
                            } ?>
						</td>
					</tr>
					<?php } ?>
					<?php if ($po_status == '3') { ?>
					<tr class="border-t-2 border-gray-300">
						<td class="px-4 py-3 text-right font-medium text-gray-700" colspan="4"><?php echo $lang_discount_amount; ?> (<?php echo $currency; ?>)</td>
						<td class="px-4 py-3 font-medium text-gray-900"><?php echo number_format($discount, 2, '.', ''); ?></td>
					</tr>
					<tr>
						<td class="px-4 py-3 text-right font-medium text-gray-700" colspan="4"><?php echo $lang_total; ?> (<?php echo $currency; ?>)</td>
						<td class="px-4 py-3 font-medium text-gray-900"><?php echo number_format($subTotal, 2, '.', ''); ?></td>
					</tr>
					<tr>
						<td class="px-4 py-3 text-right font-medium text-gray-700" colspan="4"><?php echo $lang_tax; ?> (<?php echo $supplier_tax_per; ?>%) (<?php echo $currency; ?>)</td>
						<td class="px-4 py-3 font-medium text-gray-900"><?php echo number_format($taxTotal, 2, '.', ''); ?></td>
					</tr>
					<tr class="bg-gray-50">
						<td class="px-4 py-3 text-right font-semibold text-gray-900" colspan="4"><?php echo $lang_totat_payable; ?> (<?php echo $currency; ?>)</td>
						<td class="px-4 py-3 font-semibold text-gray-900"><?php echo number_format($grandTotal, 2, '.', ''); ?></td>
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
