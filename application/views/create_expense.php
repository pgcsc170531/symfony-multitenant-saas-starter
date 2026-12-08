<?php
    require_once 'includes/tailwind_header.php';
?>
<div class="mx-auto w-full max-w-4xl">
	<div class="mb-6">
		<h1 class="text-2xl font-semibold text-gray-900"><?php echo $lang_expenses; ?></h1>
	</div>

	<form action="<?=base_url()?>expenseorder/insertReturnOrder" method="post"
		onsubmit="return confirm('<?php echo $lang_are_you_confirm_return; ?>')"
		class="space-y-5 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">

		<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_outlets; ?> <span class="text-red-600">*</span></label>
				<select name="outlet" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
					<option value=""><?php echo $lang_search_outlet; ?></option>
					<?php
                        if ($user_role == 1) {
                            $outletData = $this->Constant_model->getDataOneColumnSortColumn('outlets', 'status', '1', 'name', 'ASC');
                        } else {
                            $outletData = $this->Constant_model->getDataOneColumn('outlets', 'id', "$user_outlet");
                        }
                        for ($u = 0; $u < count($outletData); ++$u) {
                            $outlet_id = $outletData[$u]->id;
                            $outlet_name = $outletData[$u]->name; ?>
						<option value="<?php echo $outlet_id; ?>"><?php echo $outlet_name; ?></option>
					<?php } ?>
				</select>
			</div>

			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_amount; ?> (<?php echo $currency; ?>) <span class="text-red-600">*</span></label>
				<input type="number" step="0.01" min="0.01" name="refund_amt" required autocomplete="off"
					class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
		</div>

		<div>
			<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('expenses_description'); ?></label>
			<textarea name="remark" rows="3" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none"></textarea>
		</div>

		<input type="hidden" id="tax" value="<?php echo $tax; ?>" />
		<input type="hidden" id="row_count" name="row_count" value="1" />

		<div class="flex justify-end">
			<button type="submit" class="rounded-lg bg-accent px-5 py-2.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_submit; ?></button>
		</div>
	</form>

	<?php if ($url_sales_id > 0) { ?>
	<?php
        $orderData = $this->Constant_model->getDataOneColumn('orders', 'id', $url_sales_id);
        if (count($orderData) == 1) {
            $ordered_dtm = date("$dateformat H:i A", strtotime($orderData[0]->ordered_datetime));
            $cust_fullname = $orderData[0]->customer_name;
            $outlet_id = $orderData[0]->outlet_id;
            $subTotal = $orderData[0]->subtotal;
            $dis_amt = $orderData[0]->discount_total;
            $tax_amt = $orderData[0]->tax;
            $grandTotal = $orderData[0]->grandtotal;
            $us_id = $orderData[0]->created_user_id;
            $pay_method_id = $orderData[0]->payment_method;
            $paid_amt = $orderData[0]->paid_amt;
            $return_change = $orderData[0]->return_change;
            $cheque_numb = $orderData[0]->cheque_number;
            $dis_percentage = $orderData[0]->discount_percentage;
            $card_numb = $orderData[0]->gift_card;

            $staff_name = '';
            $staffData = $this->Constant_model->getDataOneColumn('users', 'id', $us_id);
            if (count($staffData) == 1) {
                $staff_name = $staffData[0]->fullname;
            }

            $outlet_name = '';
            $outlet_address = '';
            $outlet_contact = '';
            $outletNameData = $this->Constant_model->getDataOneColumn('outlets', 'id', $outlet_id);
            if (count($outletNameData) == 1) {
                $outlet_name = $outletNameData[0]->name;
                $outlet_address = $outletNameData[0]->address;
                $outlet_contact = $outletNameData[0]->contact_number;
            }

            $pay_method_name = '';
            $payNameData = $this->Constant_model->getDataOneColumn('payment_method', 'id', $pay_method_id);
            if (count($payNameData) == 1) {
                $pay_method_name = $payNameData[0]->name;
            } ?>
	<div class="mt-6 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
		<h2 class="mb-4 text-center text-lg font-semibold text-gray-900"><?php echo $lang_previous_sales; ?></h2>

		<div class="text-sm text-gray-700">
			<p class="text-base font-semibold text-gray-900"><?php echo $outlet_name; ?></p>
			<p><?php echo $lang_address; ?> : <?php echo $outlet_address; ?></p>
			<p><?php echo $lang_telephone; ?> : <?php echo $outlet_contact; ?></p>
			<p><?php echo $lang_date; ?> : <?php echo $ordered_dtm; ?></p>
			<p><?php echo $lang_customer; ?> : <?php echo $cust_fullname; ?></p>
		</div>

		<div class="mt-4 overflow-x-auto">
			<table class="min-w-full border-collapse border border-gray-300 text-sm">
				<thead class="bg-gray-50">
					<tr>
						<th class="border border-gray-300 px-2 py-1 text-center">#</th>
						<th class="border border-gray-300 px-2 py-1 text-left"><?php echo $lang_products; ?></th>
						<th class="border border-gray-300 px-2 py-1 text-center"><?php echo $lang_quantity; ?></th>
						<th class="border border-gray-300 px-2 py-1 text-center"><?php echo $lang_per_item_price; ?></th>
						<th class="border border-gray-300 px-2 py-1 text-right"><?php echo $lang_total; ?></th>
					</tr>
				</thead>
				<tbody>
					<?php
                        $total_item_amt = 0;
                        $total_item_qty = 0;

                        $orderItemResult = $this->db->query("SELECT * FROM order_items WHERE order_id = '$url_sales_id' ORDER BY id ");
                        $orderItemData = $orderItemResult->result();
                        for ($i = 0; $i < count($orderItemData); ++$i) {
                            $pcode = $orderItemData[$i]->product_code;
                            $name = $orderItemData[$i]->product_name;
                            $qty = $orderItemData[$i]->qty;
                            $price = $orderItemData[$i]->price;
                            $each_row_price = $qty * $price;
                            $total_item_amt += $each_row_price; ?>
					<tr>
						<td class="border border-gray-300 px-2 py-1 text-center"><?php echo $i + 1; ?></td>
						<td class="border border-gray-300 px-2 py-1"><?php echo $name; ?><br /><span class="text-xs text-gray-500">[<?php echo $pcode; ?>]</span></td>
						<td class="border border-gray-300 px-2 py-1 text-center"><?php echo $qty; ?></td>
						<td class="border border-gray-300 px-2 py-1 text-center"><?php echo number_format($price, 2); ?></td>
						<td class="border border-gray-300 px-2 py-1 text-right"><?php echo number_format($each_row_price, 2); ?></td>
					</tr>
					<?php
                        $total_item_qty += $qty;
                        unset($pcode, $name, $qty, $price);
                        }
                        unset($orderItemResult, $orderItemData); ?>
				</tbody>
			</table>
		</div>

		<div class="mt-4 overflow-x-auto">
			<table class="min-w-full text-sm">
				<tbody>
					<tr>
						<td class="py-1 text-left"><?php echo $lang_total_items; ?></td>
						<td class="py-1 text-right font-semibold"><?php echo $total_item_qty; ?></td>
						<td class="py-1 text-left"><?php echo $lang_total; ?></td>
						<td class="py-1 text-right font-semibold"><?php echo number_format($total_item_amt, 2); ?></td>
					</tr>
					<?php if ($dis_amt > 0) { ?>
					<tr>
						<td></td><td></td>
						<td class="py-1 text-left"><?php echo $lang_discount; ?><?php if (!empty($dis_percentage)) { echo ' ('.$dis_percentage.')'; } ?></td>
						<td class="py-1 text-right font-semibold">-<?php echo $dis_amt; ?></td>
					</tr>
					<?php } ?>
					<tr>
						<td></td><td></td>
						<td class="py-1 text-left"><?php echo $lang_sub_total; ?></td>
						<td class="py-1 text-right font-semibold"><?php echo $subTotal; ?></td>
					</tr>
					<tr>
						<td></td><td></td>
						<td class="py-1 text-left"><?php echo $lang_tax; ?></td>
						<td class="py-1 text-right font-semibold"><?php echo $tax_amt; ?></td>
					</tr>
					<tr class="border-t border-gray-300">
						<td colspan="2" class="py-1 text-left font-semibold"><?php echo $lang_grand_total; ?></td>
						<td colspan="2" class="py-1 text-right font-semibold"><?php echo $grandTotal; ?></td>
					</tr>
					<tr>
						<td colspan="2" class="py-1 text-left font-semibold"><?php echo $lang_paid_amt; ?></td>
						<td colspan="2" class="py-1 text-right font-semibold"><?php echo $paid_amt; ?></td>
					</tr>
					<?php if ($return_change > 0) { ?>
					<tr>
						<td colspan="2" class="py-1 text-left font-semibold"><?php echo $lang_return_change; ?></td>
						<td colspan="2" class="py-1 text-right font-semibold"><?php echo $return_change; ?></td>
					</tr>
					<?php } ?>
					<tr class="border-t border-gray-300">
						<td class="py-1 text-left font-semibold"><?php echo $lang_paid_by; ?> :</td>
						<td colspan="3" class="py-1 text-right font-semibold">
							<?php echo $pay_method_name; ?>
							<?php
                                if ($pay_method_id == '5') {
                                    echo '(Cheque No. : '.$cheque_numb.')';
                                }
                                if ($pay_method_id == '7') {
                                    echo '(Card Number : '.$card_numb.')';
                                } ?>
						</td>
					</tr>
				</tbody>
			</table>
		</div>
	</div>
	<?php } ?>
	<?php } ?>
</div>

<?php
    require_once 'includes/tailwind_footer.php';
?>
