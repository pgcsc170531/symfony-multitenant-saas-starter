<?php
    require_once 'includes/tailwind_header.php';

    // Ledger-driven balance — ONE rule (Constant_model::customer_balances), so this
    // page, the receipts, the customer list and the ledger page always agree.
    // Opening balances carried over from the previous software are ledger entries
    // and are therefore included automatically.
    $balances = array();
    foreach ($this->Constant_model->customer_balances() as $cust_id => $parts) {
        $balances[$cust_id] = $parts['balance'];
    }

    $total_outstanding = 0;
    foreach ($balances as $bal) {
        if ($bal > 0) {
            $total_outstanding += $bal;
        }
    }
?>

<div class="w-full">
	<div class="mb-6">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $setting_site_name; ?></h1>
		<h2 class="mt-1 text-lg font-semibold uppercase text-gray-500"><?php echo $this->lang->line('customers_balance_report'); ?></h2>
	</div>

	<div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
		<div class="rounded-xl bg-accent p-4 text-white shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-white/80"><?php echo $this->lang->line('total_credit'); ?></div>
			<div class="mt-1 text-2xl font-bold">₦<?php echo number_format($total_outstanding, 2); ?></div>
		</div>
		<div class="text-sm text-gray-500"><?php echo date('d-m-Y'); ?></div>
	</div>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_customer_name; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_mobile; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('current_balance'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_action; ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<?php if (count($results) > 0) {
                        foreach ($results as $data) {
                            $cust_id = $data->id;
                            $cust_fn = $data->fullname;
                            $cust_mb = $data->mobile;
                            $current_bal = isset($balances[$cust_id]) ? $balances[$cust_id] : 0;

                            if ($current_bal <= 0) {
                                continue;
                            } ?>
					<tr>
						<td class="px-4 py-3 font-medium text-gray-900"><?php echo $cust_fn; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo empty($cust_mb) ? '-' : $cust_mb; ?></td>
						<td class="px-4 py-3 font-semibold text-red-600">₦<?php echo number_format($current_bal, 2); ?></td>
						<td class="px-4 py-3">
							<div class="flex items-center gap-2">
								<a href="<?=base_url()?>customers/edit_customer?cust_id=<?php echo $cust_id; ?>" class="rounded-md bg-accent px-3 py-1.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_edit; ?></a>
								<a href="<?=base_url()?>customers/customer_history?cust_id=<?php echo $cust_id; ?>" class="rounded-md bg-gray-100 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-200"><?php echo $lang_sales_history; ?></a>
							</div>
						</td>
					</tr>
					<?php }
                    } else { ?>
					<tr>
						<td colspan="4" class="px-4 py-8 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
					</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
	</div>
</div>

<?php
    require_once 'includes/alert.php';
    require_once 'includes/tailwind_footer.php';
?>