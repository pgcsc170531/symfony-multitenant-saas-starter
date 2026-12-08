<?php
    $r = $report;
    $currency = isset($currency) ? $currency : '';
    $site_name = isset($site_name) ? $site_name : 'Business';
    $site_logo = isset($site_logo) ? $site_logo : '';
    $business_address = isset($business_address) ? $business_address : '';
    $business_phone = isset($business_phone) ? $business_phone : '';

    $outlet_label = ($r->outlet_id > 0) ? ('Outlet #' . $r->outlet_id) : $this->lang->line('all_outlets');
?>
<!DOCTYPE html>
<html>
<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<title><?php echo $this->lang->line('end_of_day_report'); ?> — <?php echo date('d M Y', strtotime($r->report_date)); ?></title>
	<link rel="stylesheet" href="<?=base_url()?>assets/css/tailwind.build.css?v=<?php echo @filemtime(FCPATH.'assets/css/tailwind.build.css'); ?>">
	<style>
		/* !important keeps the print rules winning over the utility classes the
                   markup also uses; harmless belt-and-braces. */
		@media print {
			.no-print { display: none !important; }
			body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
		}
	</style>
</head>
<body class="bg-gray-100 text-gray-900">
<div class="mx-auto my-6 max-w-4xl bg-white p-8 shadow-md">
	<div class="no-print mb-4 flex justify-end gap-2">
		<button onclick="window.print()" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white"><?php echo $this->lang->line('print'); ?></button>
		<button onclick="window.close()" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700"><?php echo $this->lang->line('close'); ?></button>
	</div>

	<!-- Header -->
	<div class="flex items-start justify-between border-b-2 border-gray-900 pb-4">
		<div>
			<?php if (!empty($site_logo) && file_exists(FCPATH . 'assets/img/logo/' . $site_logo)) { ?>
				<img src="<?php echo $this->Constant_model->logo_url($site_logo); ?>" class="h-16 w-auto object-contain" alt="" />
			<?php } ?>
			<h1 class="mt-1 text-2xl font-bold uppercase tracking-wide"><?php echo $site_name; ?></h1>
			<?php if (!empty($business_address)) { ?><p class="mt-1 text-xs text-gray-600"><?php echo $business_address; ?></p><?php } ?>
			<?php if (!empty($business_phone)) { ?><p class="text-xs text-gray-600"><?php echo $business_phone; ?></p><?php } ?>
		</div>
		<div class="text-right">
			<h2 class="text-lg font-bold uppercase tracking-wide"><?php echo $this->lang->line('end_of_day_report'); ?></h2>
			<p class="mt-1 text-sm font-semibold"><?php echo date('d M Y', strtotime($r->report_date)); ?></p>
			<p class="text-xs text-gray-600"><?php echo $outlet_label; ?></p>
		</div>
	</div>

	<!-- Summary -->
	<?php require_once 'includes/offline_report_flag.php'; ?>

	<div class="mt-6 grid grid-cols-2 gap-3 text-sm">
		<div class="rounded border border-gray-300 bg-gray-50 p-3"><span class="text-gray-600"><?php echo $this->lang->line('today_sales'); ?>:</span> <strong><?php echo $currency; ?> <?php echo number_format($r->total_sales, 2); ?></strong></div>
		<div class="rounded border border-gray-300 bg-gray-50 p-3"><span class="text-gray-600"><?php echo $this->lang->line('today_purchases'); ?>:</span> <strong><?php echo $currency; ?> <?php echo number_format($r->total_stock_in, 2); ?></strong></div>
		<div class="rounded border border-gray-300 bg-gray-50 p-3"><span class="text-gray-600"><?php echo $this->lang->line('expenses'); ?>:</span> <strong><?php echo $currency; ?> <?php echo number_format($r->total_expenses, 2); ?></strong></div>
		<div class="rounded border border-gray-300 bg-gray-50 p-3"><span class="text-gray-600"><?php echo $this->lang->line('repayments_received'); ?>:</span> <strong><?php echo $currency; ?> <?php echo number_format($r->total_repayments, 2); ?></strong></div>
		<div class="rounded border border-gray-300 bg-gray-50 p-3"><span class="text-gray-600"><?php echo $this->lang->line('credit_sales_today'); ?>:</span> <strong><?php echo $currency; ?> <?php echo number_format($r->total_debits, 2); ?></strong></div>
		<div class="rounded border border-gray-300 bg-gray-50 p-3"><span class="text-gray-600"><?php echo $this->lang->line('outstanding_balance'); ?>:</span> <strong><?php echo $currency; ?> <?php echo number_format($r->outstanding_balance, 2); ?></strong></div>
		<div class="rounded border border-gray-300 bg-gray-50 p-3"><span class="text-gray-600"><?php echo $this->lang->line('returns'); ?>:</span> <strong><?php echo $currency; ?> <?php echo number_format($r->total_returns, 2); ?></strong></div>
		<?php if ((float) $r->total_tax != 0) { ?>
		<div class="rounded border border-gray-300 bg-gray-50 p-3"><span class="text-gray-600"><?php echo $this->lang->line('tax'); ?>:</span> <strong><?php echo $currency; ?> <?php echo number_format($r->total_tax, 2); ?></strong></div>
		<?php } ?>
		<div class="rounded border border-gray-300 bg-gray-50 p-3"><span class="text-gray-600"><?php echo $this->lang->line('cash'); ?>:</span> <strong><?php echo $currency; ?> <?php echo number_format($r->cash_total, 2); ?></strong></div>
		<div class="rounded border border-gray-300 bg-gray-50 p-3"><span class="text-gray-600"><?php echo $this->lang->line('transfer_bank'); ?>:</span> <strong><?php echo $currency; ?> <?php echo number_format($r->transfer_total, 2); ?></strong></div>
		<div class="rounded border border-gray-300 bg-gray-50 p-3"><span class="text-gray-600"><?php echo $this->lang->line('others'); ?>:</span> <strong><?php echo $currency; ?> <?php echo number_format($r->other_payment_total, 2); ?></strong></div>
		<?php
            // Restaurant mode: the day's margin, from the kitchen's own running-cost
            // sheet. Printed so the owner sees it on the paper they already read.
            if ($this->Constant_model->get_restaurant_mode()) {
                $rc_cost_p   = isset($r->running_cost) ? (float) $r->running_cost : 0.0;
                $rc_margin_p = isset($r->gross_margin) ? (float) $r->gross_margin : 0.0;
                $rc_pct_p    = isset($r->margin_pct) ? (float) $r->margin_pct : 0.0;
            ?>
		<div class="rounded border border-gray-300 bg-gray-50 p-3"><span class="text-gray-600"><?php echo $this->lang->line('running_cost'); ?>:</span> <strong><?php echo $currency; ?> <?php echo number_format($rc_cost_p, 2); ?></strong></div>
		<div class="rounded border border-gray-300 bg-gray-50 p-3"><span class="text-gray-600"><?php echo $this->lang->line('margin'); ?>:</span> <strong><?php echo $currency; ?> <?php echo number_format($rc_margin_p, 2); ?> (<?php echo number_format($rc_pct_p, 1); ?>%)</strong></div>
		<?php } ?>
	</div>

	<?php
    if (!function_exists('dr_section')) {
        function dr_section($title, $headers, $rows, $empty)
        {
            echo '<div class="mt-6">';
            echo '<h3 class="border-b-2 border-gray-900 pb-1 text-xs font-bold uppercase tracking-wider text-gray-700">' . $title . '</h3>';
            echo '<table class="mt-2 w-full border-collapse text-sm">';
            echo '<thead><tr>';
            foreach ($headers as $h) {
                $align = (!empty($h['right'])) ? ' text-right' : '';
                echo '<th class="border border-gray-400 bg-gray-100 px-2 py-1.5 font-semibold' . $align . '">' . $h['label'] . '</th>';
            }
            echo '</tr></thead><tbody>';
            if (count($rows) > 0) {
                foreach ($rows as $row) {
                    echo '<tr>';
                    foreach ($row as $i => $cell) {
                        $align = (!empty($headers[$i]['right'])) ? ' text-right' : '';
                        echo '<td class="border border-gray-300 px-2 py-1.5' . $align . '">' . $cell . '</td>';
                    }
                    echo '</tr>';
                }
            } else {
                echo '<tr><td colspan="' . count($headers) . '" class="border border-gray-300 px-2 py-3 text-center text-gray-400">' . $empty . '</td></tr>';
            }
            echo '</tbody></table></div>';
        }
    }

    $empty = $this->lang->line('no_records');

    // Items sold.
    $rows = array();
    foreach ($r->sales_items as $si) {
        $rows[] = array($si['name'], number_format($si['qty']), $currency . ' ' . number_format($si['amount'], 2));
    }
    dr_section($this->lang->line('sold_items'), array(
        array('label' => $this->lang->line('name')),
        array('label' => $this->lang->line('qty'), 'right' => true),
        array('label' => $this->lang->line('total_amount'), 'right' => true),
    ), $rows, $empty);

    // Stock received.
    $rows = array();
    foreach ($r->stock_in_items as $si) {
        $rows[] = array($si['name'], number_format($si['qty']), number_format($si['cost'], 2), $currency . ' ' . number_format($si['total'], 2));
    }
    dr_section($this->lang->line('stock_in_items'), array(
        array('label' => $this->lang->line('name')),
        array('label' => $this->lang->line('qty'), 'right' => true),
        array('label' => $this->lang->line('unit_cost'), 'right' => true),
        array('label' => $this->lang->line('total_amount'), 'right' => true),
    ), $rows, $empty);

    // Payment methods.
    $rows = array();
    foreach ($r->payment_methods as $pm) {
        $rows[] = array($pm['method'], $currency . ' ' . number_format($pm['amount'], 2));
    }
    dr_section($this->lang->line('payment_methods'), array(
        array('label' => $this->lang->line('payment_method')),
        array('label' => $this->lang->line('amount'), 'right' => true),
    ), $rows, $empty);

    // Expense details.
    $rows = array();
    foreach ($r->expense_items as $ei) {
        $rows[] = array($ei['category'], $ei['reason'], $currency . ' ' . number_format($ei['amount'], 2));
    }
    dr_section($this->lang->line('expense_details'), array(
        array('label' => $this->lang->line('category')),
        array('label' => $this->lang->line('reason')),
        array('label' => $this->lang->line('amount'), 'right' => true),
    ), $rows, $empty);

    // Deposit (repayments).
    $rows = array();
    foreach ($r->repayment_items as $ri) {
        $rows[] = array($ri['customer'], $ri['method'], $currency . ' ' . number_format($ri['amount'], 2));
    }
    dr_section($this->lang->line('repayments_received'), array(
        array('label' => $this->lang->line('customer')),
        array('label' => $this->lang->line('paid_by')),
        array('label' => $this->lang->line('amount'), 'right' => true),
    ), $rows, $empty);

    // Returned items.
    $rows = array();
    foreach ($r->return_items as $ri) {
        $rows[] = array($ri['name'], number_format($ri['qty']), $currency . ' ' . number_format($ri['amount'], 2));
    }
    dr_section($this->lang->line('returned_items'), array(
        array('label' => $this->lang->line('name')),
        array('label' => $this->lang->line('qty'), 'right' => true),
        array('label' => $this->lang->line('amount'), 'right' => true),
    ), $rows, $empty);

    // Purchase orders created.
    $rows = array();
    foreach ($r->po_created_items as $po) {
        $rows[] = array($po['number'], $po['supplier'], $currency . ' ' . number_format($po['total'], 2));
    }
    dr_section($this->lang->line('purchase_orders_created'), array(
        array('label' => $this->lang->line('po_number')),
        array('label' => $this->lang->line('supplier')),
        array('label' => $this->lang->line('total'), 'right' => true),
    ), $rows, $empty);

    // Top customers.
    $rows = array();
    foreach ($r->top_customers as $tc) {
        $rows[] = array($tc['name'], $currency . ' ' . number_format($tc['total'], 2));
    }
    dr_section($this->lang->line('top_customers'), array(
        array('label' => $this->lang->line('customer')),
        array('label' => $this->lang->line('total'), 'right' => true),
    ), $rows, $empty);

    // Cashier accountability.
    $rows = array();
    foreach ($r->cashiers as $c) {
        $rows[] = array($c['name'], $c['orders'], $currency . ' ' . number_format($c['sales'], 2));
    }
    dr_section($this->lang->line('cashier_accountability'), array(
        array('label' => $this->lang->line('sales_person')),
        array('label' => $this->lang->line('orders'), 'right' => true),
        array('label' => $this->lang->line('total_amount'), 'right' => true),
    ), $rows, $empty);
	?>

	<!-- Signature block -->
	<div class="mt-12 grid grid-cols-2 gap-10 text-sm">
		<div class="border-t border-gray-400 pt-2 text-center text-gray-600">
			<?php echo $this->lang->line('prepared_by'); ?><br /><span class="text-xs">(_________________________)</span>
		</div>
		<div class="border-t border-gray-400 pt-2 text-center text-gray-600">
			<?php echo $this->lang->line('approved_by'); ?><br /><span class="text-xs">(_________________________)</span>
		</div>
	</div>

	<p class="mt-8 text-center text-xs text-gray-400"><?php echo $this->lang->line('thank_you'); ?> · <?php echo date('d M Y H:i'); ?></p>
</div>
<script>
	window.onload = function () { window.print(); };
</script>
</body>
</html>
