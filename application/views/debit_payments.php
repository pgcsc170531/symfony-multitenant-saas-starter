<?php
    require_once 'includes/tailwind_header.php';

    $custDtaData = $this->Constant_model->getDataOneColumn('customers', 'id', $cust_id);

    if (count($custDtaData) == 0) {
        redirect(base_url());
    }

    $fullname = $custDtaData[0]->fullname;
    $email = $custDtaData[0]->email;
    $mobile = $custDtaData[0]->mobile;
    $cust_id = $custDtaData[0]->id;
?>

<div class="w-full">
	<div class="mb-6">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $setting_site_name; ?></h1>
		<h2 class="mt-1 text-lg font-semibold uppercase text-gray-500"><?php echo $this->lang->line('customer_unpaid_receipt'); ?> : <?php echo $fullname; ?></h2>
	</div>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_sale_id; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('date'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_outlets; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('customer_name'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_grand_total; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('unpaid_amount'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_action; ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
<?php
    $orderResult = $this->db->query("SELECT * FROM orders WHERE customer_id = $cust_id ");
    $orderData = $orderResult->result();
    $order_result_count = count($orderData);

    if ($order_result_count > 0) {
        foreach ($orderData as $data) {
            $id = $data->id;
            $cust_name = $data->customer_name;
            $order_date = $data->ordered_datetime;
            $outlet_name = $data->outlet_name;
            $grandTotal = $data->grandtotal;
            $paid_amt = $data->paid_amt;

            $unpaid_amt = $paid_amt - $grandTotal; ?>
					<tr>
						<td class="px-4 py-3 text-gray-900"><?php echo $id; ?></td>
						<td class="whitespace-nowrap px-4 py-3 text-gray-900"><?php echo $order_date; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo $outlet_name; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo $cust_name; ?></td>
						<td class="px-4 py-3 font-semibold text-gray-900">₦<?php echo number_format($grandTotal, 2); ?></td>
						<td class="px-4 py-3 font-semibold text-red-600">₦<?php echo number_format($unpaid_amt, 2); ?></td>
						<td class="px-4 py-3">
							<?php if ($user_role < 3) { ?>
							<a href="<?=base_url()?>pos/deposit?id=<?php echo $id; ?>" class="rounded-md bg-accent px-3 py-1.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $this->lang->line('make_payment'); ?></a>
							<?php } ?>
						</td>
					</tr>
<?php
        }
    } else {
        ?>
					<tr>
						<td colspan="7" class="px-4 py-8 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
					</tr>
<?php
    }
    unset($orderData);
    unset($orderResult);
?>
				</tbody>
			</table>
		</div>
	</div>

	<div class="mt-6">
		<a href="<?=base_url()?>customers/view" class="text-sm text-gray-500 hover:text-gray-700">← <?php echo $lang_back; ?></a>
	</div>
</div>

<?php
    require_once 'includes/alert.php';
    require_once 'includes/tailwind_footer.php';
?>