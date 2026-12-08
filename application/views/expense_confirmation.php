<?php
    require_once 'includes/tailwind_header.php';

    $returnData = $this->Constant_model->getDataTwoColumn('orders', 'id', $return_id, 'status', '2');
    if (count($returnData) == 0) {
        redirect(base_url().'dashboard');
    }

    $ret_cust_name = $returnData[0]->customer_name;
    $ret_date_time = date("$site_dateformat", strtotime($returnData[0]->ordered_datetime));
    $ret_outlet_id = $returnData[0]->outlet_id;
    $ret_subTotal = $returnData[0]->subtotal;
    $ret_taxTotal = $returnData[0]->tax;
    $ret_grandTotal = $returnData[0]->grandtotal;
    $ret_paid_by = $returnData[0]->payment_method;
    $ret_cheque_no = $returnData[0]->cheque_number;
    $ret_paid_amt = $returnData[0]->paid_amt;
    $ret_staff_id = $returnData[0]->created_user_id;
    $ret_vt_status = $returnData[0]->refund_status;
    $ret_remark = $returnData[0]->remark;

    $outlet_name = $returnData[0]->outlet_name;
    $pay_name = $returnData[0]->payment_method_name;

    $staff_name = '';
    $staffData = $this->Constant_model->getDataOneColumn('users', 'id', $ret_staff_id);
    if (count($staffData) == 1) {
        $staff_name = $staffData[0]->fullname;
    }
?>
<div class="mx-auto w-full max-w-2xl">
	<div class="mb-6">
		<h1 class="text-2xl font-semibold text-gray-900"><?php echo $lang_return_order_confirmation; ?></h1>
	</div>

	<div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
		<div class="flex flex-wrap items-start justify-between gap-4">
			<div>
				<p class="text-xs uppercase tracking-wide text-gray-500"><?php echo $lang_outlets; ?></p>
				<p class="mt-1 text-sm font-medium text-gray-900"><?php echo $outlet_name; ?></p>
			</div>
			<div class="text-right">
				<p class="text-xs uppercase tracking-wide text-gray-500"><?php echo $lang_amount; ?></p>
				<p class="mt-1 text-lg font-semibold text-gray-900">
					<?php echo number_format($ret_paid_amt, 2); ?> <span class="text-sm font-normal text-gray-500"><?php echo $site_currency; ?></span>
				</p>
			</div>
		</div>

		<div class="mt-5 border-t border-gray-100 pt-4">
			<p class="text-xs uppercase tracking-wide text-gray-500"><?php echo $lang_remark; ?></p>
			<p class="mt-1 whitespace-pre-line text-sm text-gray-800"><?php echo nl2br($ret_remark); ?></p>
		</div>

		<div class="mt-5 border-t border-gray-100 pt-4">
			<p class="text-xs uppercase tracking-wide text-gray-500"><?php echo $lang_date; ?></p>
			<p class="mt-1 text-sm text-gray-800"><?php echo $ret_date_time; ?></p>
		</div>

		<div class="mt-6 flex justify-end">
			<a href="<?=base_url()?>expenseorder/printReturn?return_id=<?php echo $return_id; ?>"
				class="rounded-lg bg-accent px-4 py-2 text-sm font-medium text-white hover:bg-accent-dark">
				<?php echo $lang_print_return_order_receipt; ?>
			</a>
		</div>
	</div>
</div>

<?php
    require_once 'includes/tailwind_footer.php';
?>
