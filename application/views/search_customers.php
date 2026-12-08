<?php
    require_once 'includes/tailwind_header.php';
?>

<div class="w-full">
	<div class="mb-6">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $lang_search_customer; ?></h1>
	</div>

	<div class="mb-6 flex flex-col gap-4">
		<div class="flex justify-end gap-2">
			<?php if ($user_role < 3) { ?>
			<a href="<?=base_url()?>customers/addCustomer" class="rounded-lg bg-accent px-4 py-2.5 text-sm font-medium text-white hover:bg-accent-dark">+ <?php echo $lang_add_customer; ?></a>
			<?php } ?>
			<a href="<?=base_url()?>customers/exportSearchCustomer?search_name=<?php echo $search_name; ?>&search_email=<?php echo $search_email; ?>&search_mobile=<?php echo $search_mobile; ?>" class="rounded-lg border border-gray-300 px-4 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_export; ?></a>
		</div>

		<form action="<?=base_url()?>customers/searchcustomer" method="get" class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<div class="grid grid-cols-1 gap-4 md:grid-cols-4">
				<div>
					<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $lang_name; ?></label>
					<input type="text" name="name" value="<?php echo $search_name; ?>" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
				</div>
				<div>
					<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $this->lang->line('shop_address'); ?></label>
					<input type="text" name="email" value="<?php echo $search_email; ?>" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
				</div>
				<div>
					<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $lang_mobile; ?></label>
					<input type="text" name="mobile" value="<?php echo $search_mobile; ?>" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
				</div>
				<div class="flex items-end">
					<button type="submit" class="w-full rounded-lg bg-accent px-4 py-2.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_search; ?></button>
				</div>
			</div>
		</form>
	</div>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_customer_name; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('shop_address'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_mobile; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_action; ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
<?php
    $result_count = 0;
    $sort = '';

    if (!empty($search_name)) {
        $sort .= " AND fullname LIKE '%$search_name%' ";
    }
    if (!empty($search_email)) {
        $sort .= " AND email LIKE '%$search_email%' ";
    }
    if (!empty($search_mobile)) {
        $sort .= " AND mobile LIKE '%$search_mobile%' ";
    }

    $searchResult = $this->db->query("SELECT * FROM customers WHERE created_datetime != '0000-00-00 00:00:00' $sort ORDER BY fullname ASC ");
    $searchRows = $searchResult->num_rows();

    if ($searchRows > 0) {
        $searchData = $searchResult->result();
        $result_count = count($searchData);

        for ($s = 0; $s < count($searchData); ++$s) {
            $cust_id = $searchData[$s]->id;
            $cust_fn = $searchData[$s]->fullname;
            $cust_em = $searchData[$s]->email;
            $cust_mb = $searchData[$s]->mobile; ?>
					<tr>
						<td class="px-4 py-3 font-medium text-gray-900"><?php echo $cust_fn; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo empty($cust_em) ? '-' : $cust_em; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo empty($cust_mb) ? '-' : $cust_mb; ?></td>
						<td class="px-4 py-3">
							<div class="flex items-center gap-2">
								<a href="<?=base_url()?>customers/edit_customer?cust_id=<?php echo $cust_id; ?>" class="rounded-md bg-accent px-3 py-1.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_edit; ?></a>
								<a href="<?=base_url()?>customers/customer_history?cust_id=<?php echo $cust_id; ?>" class="rounded-md bg-gray-100 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-200"><?php echo $lang_sales_history; ?></a>
								<a href="<?=base_url()?>customers/debit_history?cust_id=<?php echo $cust_id; ?>" class="rounded-md bg-gray-100 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-200"><?php echo $this->lang->line('debit'); ?></a>
							</div>
						</td>
					</tr>
<?php
            unset($cust_id);
            unset($cust_fn);
            unset($cust_em);
            unset($cust_mb);
        }
        unset($searchData);
    } else {
        ?>
					<tr>
						<td colspan="4" class="px-4 py-8 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
					</tr>
<?php
    }
    unset($searchResult);
    unset($searchRows);
?>
				</tbody>
			</table>
		</div>
	</div>

	<?php if ($result_count > 0) { ?>
	<div class="mt-4 text-sm text-gray-500">Showing 1 to <?php echo $result_count; ?> of <?php echo $result_count; ?> <?php echo ($result_count == 1) ? 'entry' : 'entries'; ?></div>
	<?php } ?>
</div>

<?php
    require_once 'includes/alert.php';
    require_once 'includes/tailwind_footer.php';
?>