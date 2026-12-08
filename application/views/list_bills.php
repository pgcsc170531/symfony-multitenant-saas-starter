<?php
    require_once 'includes/tailwind_header.php';

    $billResult = $this->db->query("SELECT * FROM suspend WHERE status = '0' ORDER BY id DESC ");
    $billRows = $billResult->num_rows();
    $alltotal = 0;
?>

<div class="w-full">
	<div class="mb-6">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $lang_opened_bill; ?></h1>
	</div>

	<?php if ($billRows > 0) { ?>
	<div class="mb-6">
		<div class="inline-block rounded-xl bg-accent p-4 text-white shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-white/80"><?php echo $this->lang->line('total_bill_amount'); ?></div>
			<div class="mt-1 text-2xl font-bold">₦<?php echo number_format($alltotal, 2); ?></div>
		</div>
	</div>
	<?php } ?>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_date; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_customer; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_outlets; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_ref_number; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_items; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_sub_total; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_tax; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_grand_total; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_action; ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
<?php
    if ($billRows > 0) {
        $billData = $billResult->result();

        foreach ($billData as $data) {
            $sus_id = $data->id;
            $cust_id = $data->customer_id;
            $ref_number = $data->ref_number;
            $outlet_id = $data->outlet_id;
            $subTotal = $data->subtotal;
            $tax = $data->tax;
            $grandTotal = $data->grandtotal;
            $alltotal += $grandTotal;
            $created_datetime = date("$setting_dateformat H:i A", strtotime($data->created_datetime));
            $total_items = $data->total_items;

            $outlet_name = '';
            $outletNameData = $this->Constant_model->getDataOneColumn('outlets', 'id', $outlet_id);
            if (count($outletNameData) > 0) {
                $outlet_name = $outletNameData[0]->name;
            }

            $customer_name = '';
            $customerData = $this->Constant_model->getDataOneColumn('customers', 'id', $cust_id);
            if (count($customerData) > 0) {
                $customer_name = $customerData[0]->fullname;
            } ?>
					<tr>
						<td class="whitespace-nowrap px-4 py-3 text-gray-900"><?php echo $created_datetime; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo $customer_name; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo $outlet_name; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo $ref_number; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo $total_items; ?></td>
						<td class="px-4 py-3 text-gray-900">₦<?php echo number_format($subTotal, 2); ?></td>
						<td class="px-4 py-3 text-gray-900">₦<?php echo number_format($tax, 2); ?></td>
						<td class="px-4 py-3 font-semibold text-gray-900">₦<?php echo number_format($grandTotal, 2); ?></td>
						<td class="px-4 py-3">
							<div class="flex items-center gap-2">
								<a href="<?=base_url()?>pos?suspend_id=<?php echo $sus_id; ?>" class="rounded-md bg-accent px-3 py-1.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $this->lang->line('bring_to_pos'); ?></a>
								<a href="<?=base_url()?>pos/view_hold?id=<?php echo $sus_id; ?>" class="rounded-md bg-gray-100 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-200"><?php echo $lang_view; ?></a>
								<a href="<?=base_url()?>sales/deleteSuspended?id=<?php echo $sus_id; ?>" onclick="return confirm('<?php echo $lang_confirm_to_delete_bill; ?>')" class="rounded-md bg-red-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-red-500"><?php echo $this->lang->line('delete'); ?></a>
							</div>
						</td>
					</tr>
<?php
        }
        unset($billData);
    }
    unset($billResult);

    if ($billRows == 0) {
        ?>
					<tr>
						<td colspan="9" class="px-4 py-8 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
					</tr>
<?php
    }
?>
				</tbody>
			</table>
		</div>
	</div>
</div>

<?php
    require_once 'includes/alert.php';
    require_once 'includes/tailwind_footer.php';
?>