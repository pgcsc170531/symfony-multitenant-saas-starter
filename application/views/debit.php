<?php
    require_once 'includes/tailwind_header.php';
?>
<div class="w-full">
	<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
		<h1 class="text-2xl font-semibold text-gray-900"><?php echo $lang_debit; ?></h1>
		<?php if ($user_role < 3) { ?>
		<a href="<?=base_url()?>debit/exportDebit" class="rounded-lg bg-accent px-4 py-2 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_export_to_excel; ?></a>
		<?php } ?>
	</div>

	<form action="<?=base_url()?>debit/searchDebit" method="get" class="mb-5 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
		<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_customer_name; ?></label>
				<input type="text" name="search_name" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_date_from; ?></label>
				<input type="date" name="start_date" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_date_to; ?></label>
				<input type="date" name="end_date" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
			</div>
			<div class="flex items-end">
				<input type="hidden" name="report" value="1" />
				<button class="w-full rounded-lg bg-accent px-4 py-2 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_search; ?></button>
			</div>
		</div>
	</form>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_sale_id; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_date; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_outlets; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_customer_name; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_grand_total; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_unpaid_amount; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_action; ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
				<?php
                    if (count($results) > 0) {
                        foreach ($results as $data) {
                            $id = $data->id;
                            $cust_name = $data->customer_name;
                            $order_date = date("$display_dateformat", strtotime($data->ordered_datetime));
                            $outlet_name = $data->outlet_name;
                            $grandTotal = $data->grandtotal;
                            $paid_amt = $data->paid_amt;

                            $unpaid_amt = $paid_amt - $grandTotal; ?>
					<tr>
						<td class="px-4 py-3 font-medium text-gray-900"><?php echo $id; ?></td>
						<td class="px-4 py-3 text-gray-600"><?php echo $order_date; ?></td>
						<td class="px-4 py-3 text-gray-600"><?php echo $outlet_name; ?></td>
						<td class="px-4 py-3 text-gray-600"><?php echo $cust_name; ?></td>
						<td class="px-4 py-3 text-gray-600"><?php echo number_format($grandTotal, 2); ?></td>
						<td class="px-4 py-3 text-amber-700"><?php echo number_format($unpaid_amt, 2); ?></td>
						<td class="px-4 py-3">
						<?php if ($user_role == '3' || $user_role == '2') { ?>
							<a href="<?=base_url()?>debit/receive_payment" class="rounded bg-gray-100 px-3 py-1 text-xs text-gray-800 hover:bg-gray-200"><?php echo $this->lang->line('receive_payment'); ?></a>
						<?php } ?>
						</td>
					</tr>
				<?php
                        }
                    } else {
                        ?>
					<tr>
						<td colspan="7" class="px-4 py-6 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
					</tr>
				<?php
                    }
                ?>
				</tbody>
			</table>
		</div>
		<div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 px-4 py-3 text-sm">
			<span class="text-gray-500"><?php echo $displayshowingentries; ?></span>
			<div class="pagination-links"><?php echo $links; ?></div>
		</div>
	</div>
</div>

<style>
	.pagination-links ul { display: flex; flex-wrap: wrap; gap: 0.25rem; list-style: none; margin: 0; padding: 0; }
	.pagination-links li a { display: inline-block; padding: 0.25rem 0.6rem; border-radius: 0.375rem; color: #374151; background: #f3f4f6; text-decoration: none; }
	.pagination-links li.active a { background: #111827; color: #fff; }
	.pagination-links li.disabled a { color: #9ca3af; pointer-events: none; }
</style>

<?php
    require_once 'includes/tailwind_footer.php';
?>