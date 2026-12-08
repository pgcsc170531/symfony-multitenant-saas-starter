<?php
    require_once 'includes/tailwind_header.php';

    $returnData = $this->Constant_model->getDataTwoColumn('orders', 'id', $return_id, 'status', '2');
    if (count($returnData) == 0) {
        redirect(base_url().'dashboard');
    }

    $ret_cust_name = $returnData[0]->customer_name;
    $outlet_name = $returnData[0]->outlet_name;

    $items = array();
    $total_amount = 0;
    $itemResult = $this->db->query("SELECT * FROM return_items WHERE order_id = '$return_id' ORDER BY id ");
    $itemData = $itemResult->result();
    for ($i = 0; $i < count($itemData); ++$i) {
        $pcode = $itemData[$i]->product_code;
        $price = $itemData[$i]->price;
        $qty = $itemData[$i]->qty;
        $cond = $itemData[$i]->item_condition;

        $amount = $qty * $price;
        $total_amount += $amount;

        $p_name = '';
        $pNameData = $this->Constant_model->getDataOneColumn('products', 'code', $pcode);
        if (count($pNameData) == 1) {
            $p_name = $pNameData[0]->name;
        }

        $items[] = array('code' => $pcode, 'name' => $p_name, 'qty' => $qty, 'price' => $price, 'amount' => $amount, 'cond' => $cond);
    }
    unset($itemResult);
    unset($itemData);

    // Update the return order totals once (negative = refund).
    $upd_data = array(
        'subtotal' => '-'.$total_amount,
        'grandtotal' => '-'.$total_amount,
    );
    $this->Constant_model->updateData('orders', $upd_data, $return_id);
?>

<div class="w-full">
	<div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $lang_return_order_confirmation; ?></h1>
		<div class="flex gap-2">
			<a href="<?=base_url()?>returnorder/create_return" class="rounded-lg border border-gray-300 px-4 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_back; ?></a>
			<a href="<?=base_url()?>returnorder/printReturn?return_id=<?php echo $return_id; ?>" target="_blank" class="rounded-lg bg-accent px-4 py-2.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_print_return_order_receipt; ?></a>
		</div>
	</div>

	<div class="mb-6 grid grid-cols-1 gap-4 rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:grid-cols-2">
		<div>
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_customer; ?></div>
			<div class="mt-1 text-sm font-semibold text-gray-900"><?php echo $ret_cust_name; ?></div>
		</div>
		<div>
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_outlets; ?></div>
			<div class="mt-1 text-sm font-semibold text-gray-900"><?php echo $outlet_name; ?></div>
		</div>
	</div>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_product_code; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_product_name; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_return_quantity; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('price'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_amount; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_condition; ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<?php foreach ($items as $it) { ?>
					<tr>
						<td class="px-4 py-3 font-medium text-gray-900"><?php echo $it['code']; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo $it['name']; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo $it['qty']; ?></td>
						<td class="px-4 py-3 text-gray-900">₦<?php echo number_format($it['price'], 2); ?></td>
						<td class="px-4 py-3 font-semibold text-gray-900">₦<?php echo number_format($it['amount'], 2); ?></td>
						<td class="px-4 py-3">
							<?php if ($it['cond'] == '1') { ?>
							<span class="rounded bg-green-100 px-2 py-0.5 text-xs font-semibold text-green-700"><?php echo $lang_good; ?></span>
							<?php } else { ?>
							<span class="rounded bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-700"><?php echo $lang_not_good; ?></span>
							<?php } ?>
						</td>
					</tr>
					<?php } ?>
				</tbody>
				<tfoot>
					<tr class="bg-gray-50">
						<td colspan="4" class="px-4 py-3 text-right font-bold text-gray-900"><?php echo $lang_grand_total; ?>:</td>
						<td class="px-4 py-3 font-bold text-gray-900">₦<?php echo number_format($total_amount, 2); ?></td>
						<td></td>
					</tr>
				</tfoot>
			</table>
		</div>
	</div>
</div>

<?php
    require_once 'includes/alert.php';
    require_once 'includes/tailwind_footer.php';
?>

