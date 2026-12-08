<?php
    require_once 'includes/tailwind_header.php';

    $url_outlet = '';
    $url_start = '';
    $url_end = '';

    if (isset($_GET['report'])) {
        $url_outlet = isset($_GET['outlet']) ? $_GET['outlet'] : '';
        $url_start = isset($_GET['start_date']) ? $_GET['start_date'] : '';
        $url_end = isset($_GET['end_date']) ? $_GET['end_date'] : '';
    }

    // Accept both the ISO value the date inputs send and legacy links in the
    // site's display format.
    $normalise_date = function ($value, $format) {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return $value;
        }
        $dt = DateTime::createFromFormat($format, $value);
        if ($dt) {
            return $dt->format('Y-m-d');
        }
        $ts = strtotime($value);

        return $ts ? date('Y-m-d', $ts) : '';
    };

    $start_db = $normalise_date($url_start, $site_dateformat);
    $end_db = $normalise_date($url_end, $site_dateformat);
?>
<style>
    @media print {
        .no-print { display: none !important; }
        body { text-transform: uppercase; }
    }
</style>

<div class="w-full">
	<div class="mb-6">
		<h1 class="text-2xl font-semibold text-gray-900"><?php echo $lang_expenses; ?></h1>
	</div>

	<form action="<?=base_url()?>expenseorder/expense_report" method="get"
		class="no-print mb-4 grid grid-cols-1 gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-4">
		<div>
			<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_outlets; ?></label>
			<select name="outlet" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
				<?php if ($user_role == '1') { ?>
				<option value=""><?php echo $lang_choose_outlet; ?></option>
				<option value="-" <?php if ($url_outlet == '-') { echo 'selected="selected"'; } ?>><?php echo $lang_all_outlets; ?></option>
				<?php } ?>
				<?php
                    if ($user_role == '1') {
                        $outletData = $this->Constant_model->getDataAll('outlets', 'id', 'ASC');
                    } else {
                        $outletData = $this->Constant_model->getDataOneColumn('outlets', 'id', "$user_outlet");
                    }
                    for ($o = 0; $o < count($outletData); ++$o) {
                        $outlet_id = $outletData[$o]->id;
                        $outlet_fn = $outletData[$o]->name; ?>
				<option value="<?php echo $outlet_id; ?>" <?php if ($url_outlet == $outlet_id) { echo 'selected="selected"'; } ?>><?php echo $outlet_fn; ?></option>
				<?php } ?>
			</select>
		</div>

		<div>
			<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_start_date; ?></label>
			<input type="date" name="start_date" required value="<?php echo htmlspecialchars($start_db); ?>"
				class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
		</div>

		<div>
			<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_end_date; ?></label>
			<input type="date" name="end_date" required value="<?php echo htmlspecialchars($end_db); ?>"
				class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
		</div>

		<div class="flex items-end">
			<input type="hidden" name="report" value="1" />
			<button type="submit" class="w-full rounded-lg bg-accent px-4 py-2 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_get_report; ?></button>
		</div>
	</form>

	<?php if ($start_db !== '' && $end_db !== '') { ?>
	<?php
        $total_sub_amt = 0;
        $total_tax_amt = 0;
        $total_grand_amt = 0;

        $start_date = $start_db.' 00:00:00';
        $end_date = $end_db.' 23:59:59';

        $outlet_sort = '';
        if ($url_outlet == '-') {
            $outlet_sort = ' AND outlet_id > 0 ';
        } else {
            $outlet_sort = " AND outlet_id = '$url_outlet' ";
        }

        $orderResult = $this->db->query("SELECT * FROM orders WHERE ordered_datetime >= '$start_date' AND ordered_datetime <= '$end_date' AND status = '2'  $outlet_sort ORDER BY ordered_datetime DESC ");
        $orderRows = $orderResult->num_rows();
        $orderData = ($orderRows > 0) ? $orderResult->result() : array();
    ?>
	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_date; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600">#</th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('expenses_description'); ?></th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $lang_amount; ?> (<?php echo $site_currency; ?>)</th>
						<th class="no-print px-4 py-3 font-medium text-gray-600"><?php echo $lang_action; ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<?php if ($orderRows > 0) { ?>
					<?php for ($od = 0; $od < count($orderData); ++$od) {
                        $order_id = $orderData[$od]->id;
                        $order_dtm = date("$site_dateformat H:i A", strtotime($orderData[$od]->ordered_datetime));
                        $outlet_id = $orderData[$od]->outlet_id;
                        $subTotal = $orderData[$od]->subtotal;
                        $tax = $orderData[$od]->tax;
                        $grandTotal = $orderData[$od]->grandtotal;
                        $ret_remark = $orderData[$od]->remark;

                        $total_sub_amt += $subTotal;
                        $total_tax_amt += $tax;
                        $total_grand_amt += $grandTotal; ?>
					<tr>
						<td class="whitespace-nowrap px-4 py-3 text-gray-700"><?php echo $order_dtm; ?></td>
						<td class="px-4 py-3 text-gray-700"><?php echo $order_id; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo nl2br($ret_remark); ?></td>
						<td class="whitespace-nowrap px-4 py-3 text-right font-medium text-gray-900"><?php echo number_format($subTotal, 2, '.', ''); ?></td>
						<td class="no-print px-4 py-3">
							<a href="<?=base_url()?>expenseorder/printReturn?return_id=<?php echo $order_id; ?>"
								class="rounded-md bg-gray-100 px-2.5 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-200"><?php echo $lang_view; ?></a>
						</td>
					</tr>
					<?php } ?>
					<?php } else { ?>
					<tr>
						<td colspan="5" class="px-4 py-8 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
					</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>

		<?php if ($orderRows > 0) { ?>
		<div class="flex items-center justify-end gap-2 border-t border-gray-200 px-4 py-3 text-sm">
			<span class="font-medium text-gray-600"><?php echo $lang_total; ?> (<?php echo $site_currency; ?>) :</span>
			<span class="text-lg font-bold text-gray-900"><?php echo number_format($total_sub_amt, 2); ?></span>
		</div>
		<?php } ?>
	</div>
	<?php } ?>
</div>

<?php
    require_once 'includes/tailwind_footer.php';
?>
