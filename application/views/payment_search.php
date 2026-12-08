<?php
    require_once 'includes/tailwind_header.php';

    $url_name = '';
    $url_start = '';
    $url_end = '';

    if (isset($_GET['report'])) {
        $url_name = $_GET['search_name'];
        $url_start = $_GET['start_date'];
        $url_end = $_GET['end_date'];
    }
?>

<div class="w-full">
	<div class="mb-6">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $this->lang->line('repayment_list'); ?></h1>
	</div>

	<form action="<?=base_url()?>debit/repayment_list" method="get" class="mb-6 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
		<div class="grid grid-cols-1 gap-4 md:grid-cols-4">
			<div>
				<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $lang_customer_name; ?></label>
				<input type="text" name="search_name" value="<?php echo $url_name; ?>" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<div>
				<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $lang_date_from; ?></label>
				<input type="date" name="start_date" value="<?php echo $url_start; ?>" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<div>
				<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $lang_date_to; ?></label>
				<input type="date" name="end_date" value="<?php echo $url_end; ?>" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<div class="flex items-end">
				<input type="hidden" name="report" value="1" />
				<button type="submit" class="w-full rounded-lg bg-accent px-4 py-2.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_search; ?></button>
			</div>
		</div>
	</form>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_date; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_customer_name; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('received_by'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_payment_methods; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('payment_amount'); ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
<?php
    $name_sort = '';
    $date_sort = '';
    $order_result_count = 0;

    if (!empty($url_name)) {
        $name_sort = " AND customer_name LIKE '%$url_name%' ";
    }

    if (!empty($url_start) && !empty($url_end)) {
        $date_sort = " AND created_datetime >= '$url_start 00:00:00' AND created_datetime <= '$url_end 23:59:59' ";
    }

    $orderResult = $this->db->query("SELECT * FROM orderpayment_list WHERE 1=1 $name_sort $date_sort ORDER BY id DESC ");
    $orderData = $orderResult->result();
    $order_result_count = count($orderData);
    $all_payment = 0;

    if ($order_result_count > 0) {
        foreach ($orderData as $data) {
            $cust_name = $data->customer_name;
            $order_date = date("$display_dateformat", strtotime($data->created_datetime));
            $payment_method_name = $data->payment_method_name;
            $payment_amount = $data->payment_amount;
            $created_user_id = $data->created_user_id;

            $staff_name = '';
            $staffData = $this->Constant_model->getDataOneColumn('users', 'id', $created_user_id);
            if (count($staffData) > 0) {
                $staff_name = $staffData[0]->fullname;
            }
            $all_payment += $payment_amount; ?>
					<tr>
						<td class="whitespace-nowrap px-4 py-3 text-gray-900"><?php echo $order_date; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo $cust_name; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo $staff_name; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo $payment_method_name; ?></td>
						<td class="px-4 py-3 font-semibold text-gray-900">₦<?php echo number_format($payment_amount, 2); ?></td>
					</tr>
<?php
        }
    } else {
        ?>
					<tr>
						<td colspan="5" class="px-4 py-8 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
					</tr>
<?php
    }
    unset($orderData);
    unset($orderResult);
?>
				</tbody>
				<tfoot>
					<tr class="bg-gray-50">
						<td colspan="4" class="px-4 py-3 text-right font-bold text-gray-900"><?php echo $lang_total; ?>:</td>
						<td class="px-4 py-3 font-bold text-gray-900">₦<?php echo number_format($all_payment, 2); ?></td>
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