<?php
    require_once 'includes/tailwind_header.php';

    $orderDtaData = $this->Constant_model->getDataOneColumn('orders', 'id', "$id");
    if (count($orderDtaData) == 0) {
        redirect(base_url());
    }

    $order_cust_name       = $orderDtaData[0]->customer_name;
    $cust_id               = $orderDtaData[0]->customer_id;
    $order_date            = date("$dateformat H:i A", strtotime($orderDtaData[0]->ordered_datetime));
    $order_outlet_name     = $orderDtaData[0]->outlet_name;
    $order_outlet_address  = $orderDtaData[0]->outlet_address;
    $order_outlet_contact  = $orderDtaData[0]->outlet_contact;
    $order_subTotal        = $orderDtaData[0]->subtotal;
    $order_gstTotal        = $orderDtaData[0]->tax;
    $order_grandTotal      = $orderDtaData[0]->grandtotal;
    $order_disAmt          = $orderDtaData[0]->discount_total;
    $order_disPer          = $orderDtaData[0]->discount_percentage;
    $order_total_item      = $orderDtaData[0]->total_items;
    $vt_status             = $orderDtaData[0]->vt_status;

    $order_alr_paid_amt = 0;
    $unpaid_amt = 0;
    if ($vt_status == "0") {
        $orderPaymentResult = $this->db->query("SELECT payment_amount FROM order_payments WHERE order_id = '$id' ");
        $orderPaymentData = $orderPaymentResult->result();
        for ($opd = 0; $opd < count($orderPaymentData); $opd++) {
            $order_alr_paid_amt += $orderPaymentData[$opd]->payment_amount;
        }
        unset($orderPaymentData);
        unset($orderPaymentResult);

        $unpaid_amt = $order_alr_paid_amt - $order_grandTotal;
    }

    $all_total_grandTotal_amt = 0;
    $totalUnpaid_amt = 0;
    $all_sumPaidTotal = 0;

    $historyData = $this->Constant_model->getDataOneColumnSortColumn('orders', 'customer_id', "$cust_id", 'id', 'DESC');

    for ($h = 0; $h < count($historyData); ++$h) {
        $all_grandTotal = $historyData[$h]->grandtotal;
        $all_paidTotal = $historyData[$h]->paid_amt;

        $all_total_grandTotal_amt += $all_grandTotal;
        $all_sumPaidTotal += $all_paidTotal;
        $totalUnpaid_amt = $all_total_grandTotal_amt - $all_sumPaidTotal;
    }
    unset($historyData);
?>

<?php
    $flashAlertMsg = $this->session->flashdata('alert_msg');
    if (!empty($flashAlertMsg)) {
        $flash_status = $flashAlertMsg[0];
        $flash_desc = $flashAlertMsg[2];
        $flash_is_success = ($flash_status == 'success');
?>
	<div class="mb-4 rounded-lg border px-4 py-3 text-sm font-medium <?php echo $flash_is_success ? 'border-green-200 bg-green-50 text-green-800' : 'border-red-200 bg-red-50 text-red-800'; ?>">
		<?php echo $flash_desc; ?>
	</div>
<?php
    }
?>

<div class="w-full" x-data="{ payMethod: '', payAmt: '', unpaidAmt: parseFloat('<?php echo abs($totalUnpaid_amt); ?>') }">
	<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $lang_make_payment_for_sale; ?> : <?php echo $id; ?></h1>
		<a href="<?=base_url()?>pos/deposit?id=<?php echo $id; ?>" target="_blank" class="rounded-lg bg-accent px-4 py-2 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_print; ?></a>
	</div>

	<div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
		<div class="mx-auto max-w-3xl">
			<h2 class="text-xl font-bold text-gray-900"><?php echo $order_outlet_name; ?></h2>
			<p class="mt-1 text-sm text-gray-600"><?php echo $lang_address; ?> : <?php echo $order_outlet_address; ?></p>
			<p class="text-sm text-gray-600"><?php echo $lang_telephone; ?> : <?php echo $order_outlet_contact; ?></p>
			<p class="text-sm text-gray-600"><?php echo $lang_ordered_date; ?> : <?php echo $order_date; ?></p>
			<p class="text-sm text-gray-600"><?php echo $lang_customers; ?> : <?php echo $order_cust_name; ?></p>

			<div class="mt-5 overflow-x-auto">
				<table class="min-w-full text-sm">
					<thead>
						<tr class="border-b border-gray-200 text-left text-gray-600">
							<th class="py-2 pr-2">#</th>
							<th class="py-2 pr-2"><?php echo $lang_products; ?></th>
							<th class="py-2 pr-2"><?php echo $lang_quantity; ?></th>
							<th class="py-2 pr-2"><?php echo $lang_per_item_price; ?></th>
							<th class="py-2 text-right"><?php echo $lang_total; ?></th>
						</tr>
					</thead>
					<tbody class="divide-y divide-gray-100">
<?php
    $total_item_amt = 0;

    $orderItemResult = $this->db->query("SELECT * FROM order_items WHERE order_id = '$id' ORDER BY id ");
    $orderItemData = $orderItemResult->result();
    for ($i = 0; $i < count($orderItemData); ++$i) {
        $pcode = $orderItemData[$i]->product_code;
        $name = $orderItemData[$i]->product_name;
        $qty = $orderItemData[$i]->qty;
        $price = $orderItemData[$i]->price;

        $each_row_price = $qty * $price; ?>
						<tr>
							<td class="py-2 pr-2 text-gray-900"><?php echo $i + 1; ?></td>
							<td class="py-2 pr-2 text-gray-900"><?php echo $name; ?><br /><span class="text-xs text-gray-400">[<?php echo $pcode; ?>]</span></td>
							<td class="py-2 pr-2 text-gray-900"><?php echo $qty; ?></td>
							<td class="py-2 pr-2 text-gray-900">₦<?php echo number_format($price, 2); ?></td>
							<td class="py-2 text-right text-gray-900">₦<?php echo number_format($each_row_price, 2); ?></td>
						</tr>
<?php
        $total_item_amt += $each_row_price;

        unset($pcode);
        unset($name);
        unset($qty);
        unset($price);
    }
    unset($orderItemResult);
    unset($orderItemData);
?>
					</tbody>
				</table>
			</div>

			<div class="mt-4 border-t border-gray-200 pt-4 text-sm">
				<div class="flex justify-between py-1">
					<span class="text-gray-600"><?php echo $lang_total_items; ?></span>
					<span class="font-bold text-gray-900"><?php echo $order_total_item; ?></span>
				</div>
				<div class="flex justify-between py-1">
					<span class="text-gray-600"><?php echo $lang_total; ?></span>
					<span class="font-bold text-gray-900">₦<?php echo number_format($total_item_amt, 2); ?></span>
				</div>
<?php
    if ($order_disAmt > 0) {
        ?>
				<div class="flex justify-between py-1">
					<span class="text-gray-600"><?php echo $lang_discount_amount; ?><?php if (!empty($order_disPer)) { echo ' ('.$order_disPer.')'; } ?></span>
					<span class="font-bold text-gray-900">-₦<?php echo number_format($order_disAmt, 2); ?></span>
				</div>
<?php
    }
?>
				<div class="flex justify-between py-1">
					<span class="text-gray-600"><?php echo $lang_sub_total; ?></span>
					<span class="font-bold text-gray-900">₦<?php echo number_format($order_subTotal, 2); ?></span>
				</div>
				<div class="flex justify-between py-1">
					<span class="text-gray-600"><?php echo $lang_tax; ?></span>
					<span class="font-bold text-gray-900">₦<?php echo number_format($order_gstTotal, 2); ?></span>
				</div>
				<div class="flex justify-between border-t border-gray-200 py-2 pt-3">
					<span class="font-bold text-gray-900"><?php echo $lang_grand_total; ?></span>
					<span class="font-bold text-gray-900">₦<?php echo number_format($order_grandTotal, 2); ?></span>
				</div>
				<div class="flex justify-between py-1">
					<span class="font-bold text-gray-900"><?php echo $lang_paid_amt; ?></span>
					<span class="font-bold text-gray-900">₦<?php echo number_format($order_alr_paid_amt, 2); ?></span>
				</div>
<?php
    if ($unpaid_amt < 0) {
        ?>
				<div class="flex justify-between py-1">
					<span class="font-bold text-gray-900"><?php echo $lang_unpaid_amount; ?></span>
					<span class="font-bold text-gray-900">₦<?php echo number_format($unpaid_amt, 2); ?></span>
				</div>
<?php
    }

    $loadOrdPayResult = $this->db->query("SELECT * FROM order_payments WHERE order_id = '$id' ORDER BY id ");
    $loadOrdPayData = $loadOrdPayResult->result();
    for ($lop = 0; $lop < count($loadOrdPayData); $lop++) {
        $loadOrdPay_meth_id = $loadOrdPayData[$lop]->payment_method_id;
        $loadOrdPay_name = $loadOrdPayData[$lop]->payment_method_name;
        $loadOrdPay_amt = $loadOrdPayData[$lop]->payment_amount;
        $loadOrdPay_number = $loadOrdPayData[$lop]->number;
        $loadOrdPay_date = date("$dateformat", strtotime($loadOrdPayData[$lop]->created_datetime));
?>
				<div class="flex justify-between border-t border-gray-200 py-2 pt-3">
					<span class="font-bold text-gray-900"><?php echo $lang_paid_by; ?></span>
					<span class="text-right font-bold text-gray-900">
						<?php echo $loadOrdPay_name; ?> [<?php echo $loadOrdPay_date; ?>]
<?php
        if (strlen($loadOrdPay_number) > 0) {
            if (($loadOrdPay_meth_id == "3") || ($loadOrdPay_meth_id == "4")) {
                echo '<br /><span class="text-xs text-gray-500">[Card Number : '.$loadOrdPay_number.']</span>';
            } elseif ($loadOrdPay_meth_id == "5") {
                echo '<br /><span class="text-xs text-gray-500">[Cheque Number : '.$loadOrdPay_number.']</span>';
            } elseif ($loadOrdPay_meth_id == "7") {
                echo '<br /><span class="text-xs text-gray-500">[Gift Card Number : '.$loadOrdPay_number.']</span>';
            }
        }
?>
					</span>
					<span class="font-bold text-gray-900">₦<?php echo number_format($loadOrdPay_amt, 2); ?></span>
				</div>
<?php
        unset($loadOrdPay_date);
        unset($loadOrdPay_number);
        unset($loadOrdPay_amt);
        unset($loadOrdPay_name);
        unset($loadOrdPay_meth_id);
    }
    unset($loadOrdPayData);
    unset($loadOrdPayResult);
?>
				<div class="flex justify-between border-t border-gray-200 py-2 pt-3">
					<span class="font-bold text-gray-900"><?php echo $this->lang->line('outstanding_balance'); ?></span>
					<span class="font-bold text-red-600">₦<?php echo number_format($totalUnpaid_amt, 2); ?></span>
				</div>
			</div>

<?php
    if ($vt_status == '0') {
        ?>
			<form action="<?=base_url()?>debit/submitDebitPayment" method="post" class="mt-6 border-t border-gray-200 pt-6">
				<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_payment_methods; ?></label>
						<select name="payment_method" x-model="payMethod" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
							<option value=""><?php echo $lang_select_payment_method; ?></option>
<?php
        $payMethodData = $this->Constant_model->getDataOneColumnSortColumn('payment_method', 'status', '1', 'name', 'ASC');
        for ($m = 0; $m < count($payMethodData); ++$m) {
            $payMethod_id = $payMethodData[$m]->id;
            $payMethod_name = $payMethodData[$m]->name;

            if (($payMethod_id == '6') || ($payMethod_id == '7')) {
                continue;
            }
?>
							<option value="<?php echo $payMethod_id; ?>"><?php echo $payMethod_name; ?></option>
<?php
            unset($payMethod_name);
            unset($payMethod_id);
        }
        unset($payMethodData);
?>
						</select>
					</div>

					<div x-show="payMethod == '5'" x-cloak>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_cheque_number; ?> :</label>
						<input type="text" name="cheque" x-bind:required="payMethod == '5'" placeholder="<?php echo $lang_cheque_number; ?>" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
					</div>

					<div x-show="payMethod == '3' || payMethod == '4'" x-cloak>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_card_number; ?> :</label>
						<input type="text" name="add_card_numb" x-bind:required="payMethod == '3' || payMethod == '4'" placeholder="<?php echo $lang_card_number; ?>" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
					</div>

					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('payment_amount'); ?> :</label>
						<input type="number" step="0.01" min="0" name="payment_amount" x-model="payAmt" placeholder="0.00" required autocomplete="off" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
						<p x-show="parseFloat(payAmt || 0) > unpaidAmt" x-cloak class="mt-1 text-xs text-red-600"><?php echo $this->lang->line('payment_exceeds_outstanding'); ?></p>
					</div>
				</div>

				<div class="mt-5 flex items-center gap-3">
					<input type="hidden" name="id" value="<?php echo $id; ?>" />
					<input type="hidden" name="unpaidAmt" value="<?php echo abs($totalUnpaid_amt); ?>" />
					<button type="submit" x-show="parseFloat(payAmt || 0) <= unpaidAmt" x-cloak class="rounded-lg bg-accent px-5 py-2.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_submit_payment; ?></button>
					<a href="<?=base_url()?>debit/view" class="rounded-lg border border-gray-300 px-5 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_back; ?></a>
				</div>
			</form>
<?php
    } else {
        ?>
			<div class="mt-6 border-t border-gray-200 pt-6">
				<a href="<?=base_url()?>debit/view" class="inline-block rounded-lg border border-gray-300 px-5 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_back; ?></a>
			</div>
<?php
    }
?>
		</div>
	</div>
</div>

<?php
    require_once 'includes/alert.php';
    require_once 'includes/tailwind_footer.php';
?>