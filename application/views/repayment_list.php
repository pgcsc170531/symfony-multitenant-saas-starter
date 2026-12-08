<?php
    require_once 'includes/tailwind_header.php';

    $url_name  = '';
    $url_start = '';
    $url_end   = '';

    if (isset($_GET['report'])) {
        $url_name  = isset($_GET['search_name']) ? strip_tags($_GET['search_name']) : '';
        $url_start = isset($_GET['start_date']) ? strip_tags($_GET['start_date']) : '';
        $url_end   = isset($_GET['end_date']) ? strip_tags($_GET['end_date']) : '';
    }

    $start_dtm = (!empty($url_start)) ? $url_start.' 00:00:00' : date('Y-m-d 00:00:00', strtotime('-6 days'));
    $end_dtm   = (!empty($url_end)) ? $url_end.' 23:59:59' : date('Y-m-d 23:59:59');

    if (empty($url_start)) {
        $url_start = date('Y-m-d', strtotime('-6 days'));
    }
    if (empty($url_end)) {
        $url_end = date('Y-m-d');
    }

    $range_presets = array(
        $this->lang->line('today')       => array(date('Y-m-d'), date('Y-m-d')),
        $this->lang->line('last_7_days') => array(date('Y-m-d', strtotime('-6 days')), date('Y-m-d')),
        $this->lang->line('last_30_days') => array(date('Y-m-d', strtotime('-29 days')), date('Y-m-d')),
        $this->lang->line('this_month')  => array(date('Y-m-01'), date('Y-m-t')),
        $this->lang->line('last_month')  => array(date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month'))),
    );

    $name_sort = '';
    if (!empty($url_name)) {
        $name_sort = " AND c.fullname LIKE '%".$this->db->escape_str($url_name)."%' ";
    }

    $query = "SELECT cl.*, c.fullname AS customer_name, u.fullname AS staff_name
              FROM customer_ledger cl
              LEFT JOIN customers c ON c.id = cl.customer_id
              LEFT JOIN users u ON u.id = cl.created_user_id
              WHERE cl.deleted_at IS NULL
                AND cl.entry_type = 'credit'
                AND cl.created_datetime >= '".$start_dtm."'
                AND cl.created_datetime <= '".$end_dtm."'
                ".$name_sort."
              ORDER BY cl.id DESC";

    $ledgerData = $this->db->query($query)->result();

    $total_amount = 0;
?>
<div class="w-full">
	<h1 class="mb-6 text-2xl font-semibold text-gray-900"><?php echo $this->lang->line('deposit_list'); ?></h1>

	<form action="<?=base_url()?>debit/deposit_today" method="get" class="mb-5 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
		<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('customer_name'); ?></label>
				<input type="text" name="search_name" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" value="<?php echo $url_name; ?>" />
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('date_from'); ?></label>
				<input type="date" name="start_date" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" value="<?php echo $url_start; ?>" />
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('date_to'); ?></label>
				<input type="date" name="end_date" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" value="<?php echo $url_end; ?>" />
			</div>
			<div class="flex items-end">
				<input type="hidden" name="report" value="1" />
				<button class="w-full rounded-lg bg-accent px-4 py-2 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $this->lang->line('search'); ?></button>
			</div>
		</div>

		<div class="mt-3 flex flex-wrap items-center gap-1.5 border-t border-gray-100 pt-3 text-xs">
			<span class="text-gray-500"><?php echo $this->lang->line('custom_range'); ?>:</span>
			<?php foreach ($range_presets as $preset_label => $preset_range) { ?>
			<a href="<?=base_url()?>debit/deposit_today?report=1&amp;search_name=<?php echo urlencode($url_name); ?>&amp;start_date=<?php echo $preset_range[0]; ?>&amp;end_date=<?php echo $preset_range[1]; ?>"
				class="rounded-md bg-gray-100 px-2.5 py-1 font-medium text-gray-700 hover:bg-gray-200"><?php echo $preset_label; ?></a>
			<?php } ?>
		</div>
	</form>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('date'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('customer_name'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('description'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('payment_method'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('received_by'); ?></th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $this->lang->line('amount'); ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
				<?php if (count($ledgerData) > 0) {
                    foreach ($ledgerData as $row) {
                        $desc = !empty($row->note) ? $row->note : $this->lang->line('payment_received');
                        $method = !empty($row->payment_method_name) ? $row->payment_method_name : '-';
                        $staff = !empty($row->staff_name) ? $row->staff_name : '-';
                        $total_amount += (float) $row->amount; ?>
					<tr>
						<td class="px-4 py-3 text-gray-600"><?php echo date("$display_dateformat", strtotime($row->created_datetime)); ?></td>
						<td class="px-4 py-3 font-medium text-gray-900"><?php echo $row->customer_name; ?></td>
						<td class="px-4 py-3 text-gray-600"><?php echo $desc; ?></td>
						<td class="px-4 py-3 text-gray-600"><?php echo $method; ?></td>
						<td class="px-4 py-3 text-gray-600"><?php echo $staff; ?></td>
						<td class="px-4 py-3 text-right font-medium text-green-700"><?php echo number_format($row->amount, 2); ?></td>
					</tr>
				<?php }
                    } else { ?>
					<tr>
						<td colspan="6" class="px-4 py-6 text-center text-gray-400">
							<?php echo $this->lang->line('no_match_found'); ?>
							<span class="block text-xs"><?php echo date('d/m/Y', strtotime($url_start)); ?> - <?php echo date('d/m/Y', strtotime($url_end)); ?></span>
						</td>
					</tr>
				<?php } ?>
					<tr class="bg-gray-50">
						<td class="px-4 py-3 font-medium text-gray-900" colspan="5"><?php echo $this->lang->line('total'); ?></td>
						<td class="px-4 py-3 text-right font-medium text-green-700"><?php echo number_format($total_amount, 2); ?></td>
					</tr>
				</tbody>
			</table>
		</div>
	</div>
</div>

<?php
    require_once 'includes/tailwind_footer.php';
?>