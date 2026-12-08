<?php
    require_once 'includes/tailwind_header.php';
    require_once 'includes/alert.php';

    $r = $report;
    $currency = isset($currency) ? $currency : '';
?>
<div class="w-full">
	<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
		<h1 class="text-2xl font-semibold text-gray-900"><?php echo $this->lang->line('daily_report'); ?> — <?php echo date('d M Y', strtotime($r->report_date)); ?></h1>
		<div class="flex gap-2">
			<div class="relative" x-data="{ open: false }">
				<button type="button" @click="open = !open" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $this->lang->line('print_sales_report'); ?></button>
				<div x-show="open" x-cloak @click.outside="open = false" class="absolute right-0 z-10 mt-1 w-44 rounded-lg border border-gray-200 bg-white py-1 shadow-lg">
					<a href="<?=base_url()?>dailyreport/sales_slip?date=<?php echo $r->report_date; ?>&outlet_id=<?php echo $r->outlet_id; ?>&detail=0" target="_blank" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100"><?php echo $this->lang->line('summary_only'); ?></a>
					<a href="<?=base_url()?>dailyreport/sales_slip?date=<?php echo $r->report_date; ?>&outlet_id=<?php echo $r->outlet_id; ?>&detail=1" target="_blank" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100"><?php echo $this->lang->line('with_items'); ?></a>
				</div>
			</div>
			<a href="<?=base_url()?>dailyreport/pdf?date=<?php echo $r->report_date; ?>&outlet_id=<?php echo $r->outlet_id; ?>" target="_blank" class="rounded-lg bg-accent px-4 py-2 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $this->lang->line('print'); ?> / PDF</a>
			<a href="<?=base_url()?>dailyreport" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $this->lang->line('back'); ?></a>
		</div>
	</div>

	<?php require_once 'includes/offline_report_flag.php'; ?>

	<div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
		<div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $this->lang->line('today_sales'); ?></div>
			<div class="mt-1 text-xl font-bold text-gray-900"><?php echo $currency; ?> <?php echo number_format($r->total_sales, 2); ?></div>
		</div>
		<div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $this->lang->line('today_purchases'); ?></div>
			<div class="mt-1 text-xl font-bold text-gray-900"><?php echo $currency; ?> <?php echo number_format($r->total_stock_in, 2); ?></div>
		</div>
		<div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $this->lang->line('expenses'); ?></div>
			<div class="mt-1 text-xl font-bold text-gray-900"><?php echo $currency; ?> <?php echo number_format($r->total_expenses, 2); ?></div>
		</div>
		<div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $this->lang->line('repayments_received'); ?></div>
			<div class="mt-1 text-xl font-bold text-green-700"><?php echo $currency; ?> <?php echo number_format($r->total_repayments, 2); ?></div>
		</div>
		<div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $this->lang->line('credit_sales_today'); ?></div>
			<div class="mt-1 text-xl font-bold text-amber-700"><?php echo $currency; ?> <?php echo number_format($r->total_debits, 2); ?></div>
		</div>
		<div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $this->lang->line('outstanding_balance'); ?></div>
			<div class="mt-1 text-xl font-bold <?php echo $r->outstanding_balance > 0 ? 'text-red-700' : 'text-gray-900'; ?>"><?php echo $currency; ?> <?php echo number_format($r->outstanding_balance, 2); ?></div>
		</div>
		<div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $this->lang->line('returns'); ?></div>
			<div class="mt-1 text-xl font-bold text-blue-700"><?php echo $currency; ?> <?php echo number_format($r->total_returns, 2); ?></div>
		</div>
		<?php if ((float) $r->total_tax != 0) { ?>
		<div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $this->lang->line('tax'); ?></div>
			<div class="mt-1 text-xl font-bold text-gray-900"><?php echo $currency; ?> <?php echo number_format($r->total_tax, 2); ?></div>
		</div>
		<?php } ?>
	</div>

	<div class="mt-4 flex flex-wrap gap-x-6 gap-y-2 rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-600">
		<span><?php echo $this->lang->line('cash'); ?>: <strong class="text-gray-900"><?php echo $currency; ?> <?php echo number_format($r->cash_total, 2); ?></strong></span>
		<span><?php echo $this->lang->line('transfer_bank'); ?>: <strong class="text-gray-900"><?php echo $currency; ?> <?php echo number_format($r->transfer_total, 2); ?></strong></span>
		<span><?php echo $this->lang->line('others'); ?>: <strong class="text-gray-900"><?php echo $currency; ?> <?php echo number_format($r->other_payment_total, 2); ?></strong></span>
	</div>

	<?php
        // RESTAURANT MODE — the kitchen's own book.
        // A restaurant cannot cost a plate, so the day's margin is net sales minus the
        // running cost the kitchen recorded (its own sheet), never a per-plate figure.
        // Shown only when restaurant mode is on, so every other install reads exactly
        // the report it read before.
        $rc_on     = $this->Constant_model->get_restaurant_mode();
        $rc_cost   = isset($r->running_cost) ? (float) $r->running_cost : 0.0;
        $rc_margin = isset($r->gross_margin) ? (float) $r->gross_margin : 0.0;
        $rc_pct    = isset($r->margin_pct) ? (float) $r->margin_pct : 0.0;
        $rc_sheet  = $rc_on ? $this->Constant_model->running_cost_sheet($r->outlet_id, $r->report_date) : null;
    ?>
	<?php if ($rc_on) { ?>
	<div class="mt-6 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
		<div class="flex flex-wrap items-center justify-between gap-2">
			<h2 class="text-base font-semibold text-gray-900"><?php echo $this->lang->line('running_cost'); ?></h2>
			<a href="<?=base_url()?>restaurant/running_cost?outlet=<?php echo (int) $r->outlet_id; ?>&date=<?php echo $r->report_date; ?>"
				class="text-sm font-medium text-gray-600 underline hover:text-gray-900"><?php echo $this->lang->line($rc_sheet ? 'open_sheet' : 'running_cost_today'); ?></a>
		</div>

		<div class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3">
			<div>
				<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $this->lang->line('running_cost'); ?></div>
				<div class="mt-1 text-xl font-bold text-gray-900"><?php echo $currency; ?> <?php echo number_format($rc_cost, 2); ?></div>
			</div>
			<div>
				<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $this->lang->line('margin'); ?></div>
				<div class="mt-1 text-xl font-bold <?php echo ($rc_margin >= 0) ? 'text-green-700' : 'text-red-600'; ?>"><?php echo $currency; ?> <?php echo number_format($rc_margin, 2); ?></div>
			</div>
			<div>
				<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $this->lang->line('margin_percent'); ?></div>
				<div class="mt-1 text-xl font-bold <?php echo ($rc_margin >= 0) ? 'text-green-700' : 'text-red-600'; ?>"><?php echo number_format($rc_pct, 1); ?>%</div>
			</div>
		</div>

		<?php if (!$rc_sheet) { ?>
		<p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800"><?php echo $this->lang->line('running_cost_not_today'); ?></p>
		<?php } ?>
	</div>
	<?php } ?>

	<div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
		<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
			<div class="border-b border-gray-200 px-4 py-3">
				<h2 class="text-base font-semibold text-gray-900"><?php echo $this->lang->line('sold_items'); ?></h2>
			</div>
			<div class="overflow-x-auto">
				<table class="min-w-full divide-y divide-gray-200 text-sm">
					<thead class="bg-gray-50 text-left">
						<tr>
							<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('name'); ?></th>
							<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $this->lang->line('qty'); ?></th>
							<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $this->lang->line('total_amount'); ?></th>
						</tr>
					</thead>
					<tbody class="divide-y divide-gray-100">
					<?php if (count($r->sales_items) > 0) {
                        foreach ($r->sales_items as $si) { ?>
						<tr>
							<td class="px-4 py-2 text-gray-900"><?php echo $si['name']; ?></td>
							<td class="px-4 py-2 text-right text-gray-600"><?php echo number_format($si['qty']); ?></td>
							<td class="px-4 py-2 text-right text-gray-900"><?php echo number_format($si['amount'], 2); ?></td>
						</tr>
					<?php }
                        } else { ?>
						<tr><td colspan="3" class="px-4 py-6 text-center text-gray-400"><?php echo $this->lang->line('no_records'); ?></td></tr>
					<?php } ?>
					</tbody>
				</table>
			</div>
		</div>

		<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
			<div class="border-b border-gray-200 px-4 py-3">
				<h2 class="text-base font-semibold text-gray-900"><?php echo $this->lang->line('stock_in_items'); ?></h2>
			</div>
			<div class="overflow-x-auto">
				<table class="min-w-full divide-y divide-gray-200 text-sm">
					<thead class="bg-gray-50 text-left">
						<tr>
							<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('name'); ?></th>
							<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $this->lang->line('qty'); ?></th>
							<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $this->lang->line('unit_cost'); ?></th>
							<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $this->lang->line('total_amount'); ?></th>
						</tr>
					</thead>
					<tbody class="divide-y divide-gray-100">
					<?php if (count($r->stock_in_items) > 0) {
                        foreach ($r->stock_in_items as $si) { ?>
						<tr>
							<td class="px-4 py-2 text-gray-900"><?php echo $si['name']; ?></td>
							<td class="px-4 py-2 text-right text-gray-600"><?php echo number_format($si['qty']); ?></td>
							<td class="px-4 py-2 text-right text-gray-600"><?php echo number_format($si['cost'], 2); ?></td>
							<td class="px-4 py-2 text-right text-gray-900"><?php echo number_format($si['total'], 2); ?></td>
						</tr>
					<?php }
                        } else { ?>
						<tr><td colspan="4" class="px-4 py-6 text-center text-gray-400"><?php echo $this->lang->line('no_records'); ?></td></tr>
					<?php } ?>
					</tbody>
				</table>
			</div>
		</div>

		<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
			<div class="border-b border-gray-200 px-4 py-3">
				<h2 class="text-base font-semibold text-gray-900"><?php echo $this->lang->line('expense_details'); ?></h2>
			</div>
			<div class="overflow-x-auto">
				<table class="min-w-full divide-y divide-gray-200 text-sm">
					<thead class="bg-gray-50 text-left">
						<tr>
							<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('category'); ?></th>
							<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('reason'); ?></th>
							<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $this->lang->line('amount'); ?></th>
						</tr>
					</thead>
					<tbody class="divide-y divide-gray-100">
					<?php if (count($r->expense_items) > 0) {
                        foreach ($r->expense_items as $ei) { ?>
						<tr>
							<td class="px-4 py-2 text-gray-900"><?php echo $ei['category']; ?></td>
							<td class="px-4 py-2 text-gray-600"><?php echo $ei['reason']; ?></td>
							<td class="px-4 py-2 text-right font-medium text-red-600"><?php echo number_format($ei['amount'], 2); ?></td>
						</tr>
					<?php }
                        } else { ?>
						<tr><td colspan="3" class="px-4 py-6 text-center text-gray-400"><?php echo $this->lang->line('no_records'); ?></td></tr>
					<?php } ?>
					</tbody>
				</table>
			</div>
		</div>

		<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
			<div class="border-b border-gray-200 px-4 py-3">
				<h2 class="text-base font-semibold text-gray-900"><?php echo $this->lang->line('repayments_received'); ?></h2>
			</div>
			<div class="overflow-x-auto">
				<table class="min-w-full divide-y divide-gray-200 text-sm">
					<thead class="bg-gray-50 text-left">
						<tr>
							<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('customer'); ?></th>
							<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('paid_by'); ?></th>
							<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $this->lang->line('amount'); ?></th>
						</tr>
					</thead>
					<tbody class="divide-y divide-gray-100">
					<?php if (count($r->repayment_items) > 0) {
                        foreach ($r->repayment_items as $ri) { ?>
						<tr>
							<td class="px-4 py-2 text-gray-900"><?php echo $ri['customer']; ?></td>
							<td class="px-4 py-2 text-gray-600"><?php echo $ri['method']; ?></td>
							<td class="px-4 py-2 text-right font-medium text-green-700"><?php echo number_format($ri['amount'], 2); ?></td>
						</tr>
					<?php }
                        } else { ?>
						<tr><td colspan="3" class="px-4 py-6 text-center text-gray-400"><?php echo $this->lang->line('no_records'); ?></td></tr>
					<?php } ?>
					</tbody>
				</table>
			</div>
		</div>

		<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
			<div class="border-b border-gray-200 px-4 py-3">
				<h2 class="text-base font-semibold text-gray-900"><?php echo $this->lang->line('payment_methods'); ?></h2>
			</div>
			<div class="overflow-x-auto">
				<table class="min-w-full divide-y divide-gray-200 text-sm">
					<thead class="bg-gray-50 text-left">
						<tr>
							<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('payment_method'); ?></th>
							<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $this->lang->line('amount'); ?></th>
						</tr>
					</thead>
					<tbody class="divide-y divide-gray-100">
					<?php if (count($r->payment_methods) > 0) {
                        foreach ($r->payment_methods as $pm) { ?>
						<tr>
							<td class="px-4 py-2 text-gray-900"><?php echo $pm['method']; ?></td>
							<td class="px-4 py-2 text-right text-gray-900"><?php echo number_format($pm['amount'], 2); ?></td>
						</tr>
					<?php }
                        } else { ?>
						<tr><td colspan="2" class="px-4 py-6 text-center text-gray-400"><?php echo $this->lang->line('no_records'); ?></td></tr>
					<?php } ?>
					</tbody>
				</table>
			</div>
		</div>

		<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
			<div class="border-b border-gray-200 px-4 py-3">
				<h2 class="text-base font-semibold text-gray-900"><?php echo $this->lang->line('returned_items'); ?></h2>
			</div>
			<div class="overflow-x-auto">
				<table class="min-w-full divide-y divide-gray-200 text-sm">
					<thead class="bg-gray-50 text-left">
						<tr>
							<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('name'); ?></th>
							<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $this->lang->line('qty'); ?></th>
							<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $this->lang->line('amount'); ?></th>
						</tr>
					</thead>
					<tbody class="divide-y divide-gray-100">
					<?php if (count($r->return_items) > 0) {
                        foreach ($r->return_items as $ri) { ?>
						<tr>
							<td class="px-4 py-2 text-gray-900"><?php echo $ri['name']; ?></td>
							<td class="px-4 py-2 text-right text-gray-600"><?php echo number_format($ri['qty']); ?></td>
							<td class="px-4 py-2 text-right text-blue-700"><?php echo number_format($ri['amount'], 2); ?></td>
						</tr>
					<?php }
                        } else { ?>
						<tr><td colspan="3" class="px-4 py-6 text-center text-gray-400"><?php echo $this->lang->line('no_records'); ?></td></tr>
					<?php } ?>
					</tbody>
				</table>
			</div>
		</div>

		<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
			<div class="border-b border-gray-200 px-4 py-3">
				<h2 class="text-base font-semibold text-gray-900"><?php echo $this->lang->line('purchase_orders_created'); ?></h2>
			</div>
			<div class="overflow-x-auto">
				<table class="min-w-full divide-y divide-gray-200 text-sm">
					<thead class="bg-gray-50 text-left">
						<tr>
							<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('po_number'); ?></th>
							<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('supplier'); ?></th>
							<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $this->lang->line('total'); ?></th>
						</tr>
					</thead>
					<tbody class="divide-y divide-gray-100">
					<?php if (count($r->po_created_items) > 0) {
                        foreach ($r->po_created_items as $po) { ?>
						<tr>
							<td class="px-4 py-2 text-gray-900"><?php echo $po['number']; ?></td>
							<td class="px-4 py-2 text-gray-600"><?php echo $po['supplier']; ?></td>
							<td class="px-4 py-2 text-right text-gray-900"><?php echo number_format($po['total'], 2); ?></td>
						</tr>
					<?php }
                        } else { ?>
						<tr><td colspan="3" class="px-4 py-6 text-center text-gray-400"><?php echo $this->lang->line('no_records'); ?></td></tr>
					<?php } ?>
					</tbody>
				</table>
			</div>
		</div>

		<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
			<div class="border-b border-gray-200 px-4 py-3">
				<h2 class="text-base font-semibold text-gray-900"><?php echo $this->lang->line('top_customers'); ?></h2>
			</div>
			<div class="overflow-x-auto">
				<table class="min-w-full divide-y divide-gray-200 text-sm">
					<thead class="bg-gray-50 text-left">
						<tr>
							<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('customer'); ?></th>
							<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $this->lang->line('total'); ?></th>
						</tr>
					</thead>
					<tbody class="divide-y divide-gray-100">
					<?php if (count($r->top_customers) > 0) {
                        foreach ($r->top_customers as $tc) { ?>
						<tr>
							<td class="px-4 py-2 text-gray-900"><?php echo $tc['name']; ?></td>
							<td class="px-4 py-2 text-right font-medium text-gray-900"><?php echo number_format($tc['total'], 2); ?></td>
						</tr>
					<?php }
                        } else { ?>
						<tr><td colspan="2" class="px-4 py-6 text-center text-gray-400"><?php echo $this->lang->line('no_records'); ?></td></tr>
					<?php } ?>
					</tbody>
				</table>
			</div>
		</div>
	</div>

	<div class="mt-6 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="border-b border-gray-200 px-4 py-3">
			<h2 class="text-base font-semibold text-gray-900"><?php echo $this->lang->line('cashier_accountability'); ?></h2>
		</div>
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('sales_person'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('orders'); ?></th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $this->lang->line('total_amount'); ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
				<?php if (count($r->cashiers) > 0) {
                    foreach ($r->cashiers as $c) { ?>
					<tr>
						<td class="px-4 py-3 font-medium text-gray-900"><?php echo $c['name']; ?></td>
						<td class="px-4 py-3 text-gray-600"><?php echo $c['orders']; ?></td>
						<td class="px-4 py-3 text-right text-gray-900"><?php echo number_format($c['sales'], 2); ?></td>
					</tr>
				<?php }
                    } else { ?>
					<tr><td colspan="3" class="px-4 py-6 text-center text-gray-400"><?php echo $this->lang->line('no_records'); ?></td></tr>
				<?php } ?>
				</tbody>
			</table>
		</div>
	</div>
</div>

<?php
    require_once 'includes/tailwind_footer.php';
?>
