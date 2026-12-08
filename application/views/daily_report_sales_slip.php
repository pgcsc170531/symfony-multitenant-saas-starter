<?php
    $r = $report;
    $currency = isset($currency) ? $currency : '';
    $site_name = isset($site_name) ? $site_name : 'Business';
    $site_logo = isset($site_logo) ? $site_logo : '';
    $business_address = isset($business_address) ? $business_address : '';
    $business_phone = isset($business_phone) ? $business_phone : '';
    $outlet_label = isset($outlet_label) ? $outlet_label : '';
    $prepared_by = isset($prepared_by) ? $prepared_by : '';
    $detail = isset($detail) ? (int) $detail : 0;
    $order_count = isset($order_count) ? (int) $order_count : 0;
    $units_sold = isset($units_sold) ? (float) $units_sold : 0;

    $pos_total = isset($r->pos_total) ? (float) $r->pos_total : 0.0;
    $other_total = isset($r->other_payment_total) ? (float) $r->other_payment_total : 0.0;
    $other_rest = $other_total - $pos_total;

    $item_ledger = (isset($r->item_ledger) && is_array($r->item_ledger)) ? $r->item_ledger : array();

    // Totals for the owner's summary: opening / sold / closing, each qty + retail value.
    $tot_open_qty = 0.0;  $tot_open_val = 0.0;
    $tot_sold_qty = 0.0;  $tot_sold_val = 0.0;
    $tot_close_qty = 0.0; $tot_close_val = 0.0;
    foreach ($item_ledger as $it) {
        $oq = (float) $it['opening'];
        $sq = (float) $it['sold'];
        $cq = (float) $it['closing'];
        $price = isset($it['price']) ? (float) $it['price'] : 0.0;

        $ov = isset($it['opening_value']) ? (float) $it['opening_value'] : ($oq * $price);
        $sv = isset($it['sold_value']) ? (float) $it['sold_value'] : ($sq * $price);
        $cv = isset($it['closing_value']) ? (float) $it['closing_value'] : (float) $it['value'];

        $tot_open_qty += $oq;  $tot_open_val += $ov;
        $tot_sold_qty += $sq;  $tot_sold_val += $sv;
        $tot_close_qty += $cq; $tot_close_val += $cv;
    }
    $total_value = $tot_close_val;

    $logo_path = (!empty($site_logo) && file_exists(FCPATH . 'assets/img/logo/' . $site_logo)) ? $this->Constant_model->logo_url($site_logo) : '';
?>
<!DOCTYPE html>
<html dir="<?php echo ($this->session->userdata('site_lang') === 'arabic') ? 'rtl' : 'ltr'; ?>">
<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<title><?php echo $this->lang->line('daily_sales_report'); ?> — <?php echo date('d M Y', strtotime($date)); ?></title>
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
<div class="mx-auto my-6 bg-white p-6 shadow-md <?php echo $detail ? 'max-w-4xl p-8' : 'max-w-[80mm] p-4'; ?>">
	<div class="no-print mb-4 flex justify-end gap-2">
		<button onclick="window.print()" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white"><?php echo $this->lang->line('print'); ?></button>
		<button onclick="window.close()" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700"><?php echo $this->lang->line('close'); ?></button>
	</div>

<?php if (!$detail) { ?>
	<!-- ============ SUMMARY SLIP (receipt style) ============ -->
	<div class="text-center text-xs leading-snug">
		<?php if ($logo_path) { ?>
			<img src="<?php echo $logo_path; ?>" class="mx-auto h-12 w-auto object-contain" alt="" />
		<?php } ?>
		<h1 class="mt-1 text-sm font-bold uppercase"><?php echo $site_name; ?></h1>
		<h2 class="mt-1 text-sm font-bold uppercase"><?php echo $this->lang->line('daily_sales_report'); ?></h2>
		<p class="mt-1"><?php echo date('d M Y', strtotime($date)); ?> · <?php echo $outlet_label; ?></p>
	</div>

	<div class="my-3 border-t-2 border-gray-800"></div>

	<div class="space-y-1.5 text-xs">
		<div class="flex justify-between border-b border-gray-300 pb-1"><span class="text-gray-600"><?php echo $this->lang->line('today_sales'); ?></span><strong><?php echo $currency; ?> <?php echo number_format($r->total_sales, 2); ?></strong></div>
		<div class="flex justify-between"><span class="text-gray-600"><?php echo $this->lang->line('cash'); ?></span><span><?php echo $currency; ?> <?php echo number_format($r->cash_total, 2); ?></span></div>
		<div class="flex justify-between"><span class="text-gray-600"><?php echo $this->lang->line('transfer_bank'); ?></span><span><?php echo $currency; ?> <?php echo number_format($r->transfer_total, 2); ?></span></div>
		<div class="flex justify-between"><span class="text-gray-600"><?php echo $this->lang->line('pos'); ?></span><span><?php echo $currency; ?> <?php echo number_format($pos_total, 2); ?></span></div>
		<?php if ($other_rest > 0.005) { ?>
		<div class="flex justify-between"><span class="text-gray-600"><?php echo $this->lang->line('others'); ?></span><span><?php echo $currency; ?> <?php echo number_format($other_rest, 2); ?></span></div>
		<?php } ?>
		<?php if ((float) $r->total_debits != 0) { ?>
		<div class="flex justify-between"><span class="text-gray-600"><?php echo $this->lang->line('credit_sales_today'); ?></span><span><?php echo $currency; ?> <?php echo number_format($r->total_debits, 2); ?></span></div>
		<?php } ?>
		<div class="flex justify-between"><span class="text-gray-600"><?php echo $this->lang->line('sold_items'); ?></span><span><?php echo number_format($units_sold); ?></span></div>
		<div class="flex justify-between"><span class="text-gray-600"><?php echo $this->lang->line('orders'); ?></span><span><?php echo number_format($order_count); ?></span></div>
	</div>

	<?php if (count($item_ledger) > 0) { ?>
	<div class="my-3 border-t-2 border-gray-800"></div>
	<div class="space-y-1 text-xs">
		<div class="flex justify-between"><span class="text-gray-600"><?php echo $this->lang->line('opening'); ?></span><span><?php echo number_format($tot_open_qty, 2); ?> <?php echo $this->lang->line('qty'); ?> · <?php echo $currency; ?> <?php echo number_format($tot_open_val, 2); ?></span></div>
		<div class="flex justify-between"><span class="text-gray-600"><?php echo $this->lang->line('sold'); ?></span><span><?php echo number_format($tot_sold_qty, 2); ?> <?php echo $this->lang->line('qty'); ?> · <?php echo $currency; ?> <?php echo number_format($tot_sold_val, 2); ?></span></div>
		<div class="flex justify-between border-t border-gray-400 pt-1 font-semibold"><span><?php echo $this->lang->line('closing'); ?></span><span><?php echo number_format($tot_close_qty, 2); ?> <?php echo $this->lang->line('qty'); ?> · <?php echo $currency; ?> <?php echo number_format($tot_close_val, 2); ?></span></div>
	</div>
	<?php } ?>

	<div class="my-3 border-t border-gray-300"></div>

<?php } else { ?>
	<!-- ============ WITH ITEMS (A4) ============ -->
	<div class="flex items-start justify-between border-b-2 border-gray-900 pb-4">
		<div>
			<?php if ($logo_path) { ?>
				<img src="<?php echo $logo_path; ?>" class="h-16 w-auto object-contain" alt="" />
			<?php } ?>
			<h1 class="mt-1 text-2xl font-bold uppercase tracking-wide"><?php echo $site_name; ?></h1>
			<?php if (!empty($business_address)) { ?><p class="mt-1 text-xs text-gray-600"><?php echo $business_address; ?></p><?php } ?>
			<?php if (!empty($business_phone)) { ?><p class="text-xs text-gray-600"><?php echo $business_phone; ?></p><?php } ?>
		</div>
		<div class="text-right">
			<h2 class="text-lg font-bold uppercase tracking-wide"><?php echo $this->lang->line('daily_sales_report'); ?></h2>
			<p class="mt-1 text-sm font-semibold"><?php echo date('d M Y', strtotime($date)); ?></p>
			<p class="text-xs text-gray-600"><?php echo $outlet_label; ?></p>
			<?php if ($prepared_by !== '') { ?><p class="mt-1 text-xs text-gray-600"><?php echo $this->lang->line('prepared_by'); ?>: <?php echo $prepared_by; ?></p><?php } ?>
		</div>
	</div>

	<div class="mt-6 grid grid-cols-2 gap-3 text-sm">
		<div class="rounded border border-gray-300 bg-gray-50 p-3"><span class="text-gray-600"><?php echo $this->lang->line('today_sales'); ?>:</span> <strong><?php echo $currency; ?> <?php echo number_format($r->total_sales, 2); ?></strong></div>
		<div class="rounded border border-gray-300 bg-gray-50 p-3"><span class="text-gray-600"><?php echo $this->lang->line('cash'); ?>:</span> <strong><?php echo $currency; ?> <?php echo number_format($r->cash_total, 2); ?></strong></div>
		<div class="rounded border border-gray-300 bg-gray-50 p-3"><span class="text-gray-600"><?php echo $this->lang->line('transfer_bank'); ?>:</span> <strong><?php echo $currency; ?> <?php echo number_format($r->transfer_total, 2); ?></strong></div>
		<div class="rounded border border-gray-300 bg-gray-50 p-3"><span class="text-gray-600"><?php echo $this->lang->line('pos'); ?>:</span> <strong><?php echo $currency; ?> <?php echo number_format($pos_total, 2); ?></strong></div>
		<?php if ($other_rest > 0.005) { ?>
		<div class="rounded border border-gray-300 bg-gray-50 p-3"><span class="text-gray-600"><?php echo $this->lang->line('others'); ?>:</span> <strong><?php echo $currency; ?> <?php echo number_format($other_rest, 2); ?></strong></div>
		<?php } ?>
		<?php if ((float) $r->total_debits != 0) { ?>
		<div class="rounded border border-gray-300 bg-gray-50 p-3"><span class="text-gray-600"><?php echo $this->lang->line('credit_sales_today'); ?>:</span> <strong><?php echo $currency; ?> <?php echo number_format($r->total_debits, 2); ?></strong></div>
		<?php } ?>
		<div class="rounded border border-gray-300 bg-gray-50 p-3"><span class="text-gray-600"><?php echo $this->lang->line('sold_items'); ?>:</span> <strong><?php echo number_format($units_sold); ?></strong></div>
		<div class="rounded border border-gray-300 bg-gray-50 p-3"><span class="text-gray-600"><?php echo $this->lang->line('orders'); ?>:</span> <strong><?php echo number_format($order_count); ?></strong></div>
	</div>

	<?php if (count($item_ledger) > 0) { ?>
	<div class="mt-4 grid grid-cols-3 gap-3 text-center text-sm">
		<div class="rounded border border-gray-300 bg-gray-50 p-3">
			<div class="text-[11px] font-semibold uppercase tracking-wide text-gray-600"><?php echo $this->lang->line('opening'); ?></div>
			<div class="mt-1 font-semibold"><?php echo number_format($tot_open_qty, 2); ?> <?php echo $this->lang->line('qty'); ?></div>
			<div class="text-xs text-gray-600"><?php echo $currency; ?> <?php echo number_format($tot_open_val, 2); ?></div>
		</div>
		<div class="rounded border border-gray-300 bg-gray-50 p-3">
			<div class="text-[11px] font-semibold uppercase tracking-wide text-gray-600"><?php echo $this->lang->line('sold'); ?></div>
			<div class="mt-1 font-semibold"><?php echo number_format($tot_sold_qty, 2); ?> <?php echo $this->lang->line('qty'); ?></div>
			<div class="text-xs text-gray-600"><?php echo $currency; ?> <?php echo number_format($tot_sold_val, 2); ?></div>
		</div>
		<div class="rounded border border-gray-300 bg-gray-50 p-3">
			<div class="text-[11px] font-semibold uppercase tracking-wide text-gray-600"><?php echo $this->lang->line('closing'); ?></div>
			<div class="mt-1 font-semibold"><?php echo number_format($tot_close_qty, 2); ?> <?php echo $this->lang->line('qty'); ?></div>
			<div class="text-xs text-gray-600"><?php echo $currency; ?> <?php echo number_format($tot_close_val, 2); ?></div>
		</div>
	</div>
	<?php } ?>

	<div class="mt-6">
		<h3 class="border-b-2 border-gray-900 pb-1 text-xs font-bold uppercase tracking-wider text-gray-700"><?php echo $this->lang->line('sold_items'); ?> — <?php echo $this->lang->line('opening'); ?> / <?php echo $this->lang->line('add'); ?> / <?php echo $this->lang->line('sold'); ?> / <?php echo $this->lang->line('closing'); ?></h3>
		<?php if (count($item_ledger) > 0) { ?>
		<!--
		  Eight numeric columns cannot fit a phone without shrinking the money to
		  nothing, so the table scrolls inside its own box instead of dragging the
		  whole slip sideways (AGENTS.md §3.1). `print:overflow-visible` keeps the
		  paper version whole — the printer has the full width.
		-->
		<div class="mt-2 overflow-x-auto print:overflow-visible">
		<table class="mt-2 w-full border-collapse text-sm">
			<thead>
				<tr>
					<th class="border border-gray-400 bg-gray-100 px-2 py-1.5 text-left font-semibold">#</th>
					<th class="border border-gray-400 bg-gray-100 px-2 py-1.5 text-left font-semibold"><?php echo $this->lang->line('name'); ?></th>
					<th class="border border-gray-400 bg-gray-100 px-2 py-1.5 text-right font-semibold"><?php echo $this->lang->line('opening'); ?></th>
					<th class="border border-gray-400 bg-gray-100 px-2 py-1.5 text-right font-semibold">+ <?php echo $this->lang->line('add'); ?></th>
					<th class="border border-gray-400 bg-gray-100 px-2 py-1.5 text-right font-semibold">− <?php echo $this->lang->line('sold'); ?></th>
					<th class="border border-gray-400 bg-gray-100 px-2 py-1.5 text-right font-semibold"><?php echo $this->lang->line('closing'); ?></th>
					<th class="border border-gray-400 bg-gray-100 px-2 py-1.5 text-right font-semibold"><?php echo $this->lang->line('days_left'); ?></th>
					<th class="border border-gray-400 bg-gray-100 px-2 py-1.5 text-right font-semibold"><?php echo $this->lang->line('value'); ?></th>
				</tr>
			</thead>
			<tbody>
			<?php $i = 1; foreach ($item_ledger as $it) { ?>
				<tr>
					<td class="border border-gray-300 px-2 py-1.5"><?php echo $i++; ?></td>
					<td class="border border-gray-300 px-2 py-1.5">
						<?php echo $it['name']; ?>
						<?php if ($it['variance'] !== null) { ?><span class="ml-1 text-red-600" title="<?php echo $this->lang->line('variance'); ?>">⚠</span><?php } ?>
					</td>
					<td class="border border-gray-300 px-2 py-1.5 text-right"><?php echo number_format($it['opening'], 2); ?></td>
					<td class="border border-gray-300 px-2 py-1.5 text-right"><?php echo number_format($it['add'], 2); ?></td>
					<td class="border border-gray-300 px-2 py-1.5 text-right"><?php echo number_format($it['sold'], 2); ?></td>
					<td class="border border-gray-300 px-2 py-1.5 text-right"><?php echo number_format($it['closing'], 2); ?></td>
					<td class="border border-gray-300 px-2 py-1.5 text-right"><?php echo ($it['days_left'] === null) ? '—' : number_format($it['days_left'], 0); ?></td>
					<td class="border border-gray-300 px-2 py-1.5 text-right"><?php echo $currency; ?> <?php echo number_format($it['value'], 2); ?></td>
				</tr>
			<?php } ?>
				<tr>
					<td colspan="7" class="border border-gray-400 bg-gray-50 px-2 py-1.5 text-right font-semibold"><?php echo $this->lang->line('total_value'); ?></td>
					<td class="border border-gray-400 bg-gray-50 px-2 py-1.5 text-right font-semibold"><?php echo $currency; ?> <?php echo number_format($total_value, 2); ?></td>
				</tr>
			</tbody>
		</table>
                </div>
		<p class="mt-2 text-[11px] text-gray-500"><?php echo $this->lang->line('includes_returns'); ?></p>
		<?php } else { ?>
		<p class="mt-2 rounded border border-gray-200 bg-gray-50 px-3 py-4 text-center text-sm text-gray-400"><?php echo $this->lang->line('no_records'); ?></p>
		<?php } ?>
	</div>

	<div class="mt-12 grid grid-cols-2 gap-10 text-sm">
		<div class="border-t border-gray-400 pt-2 text-center text-gray-600"><?php echo $this->lang->line('prepared_by'); ?><br /><span class="text-xs">(_________________________)</span></div>
		<div class="border-t border-gray-400 pt-2 text-center text-gray-600"><?php echo $this->lang->line('approved_by'); ?><br /><span class="text-xs">(_________________________)</span></div>
	</div>
<?php } ?>

	<p class="mt-8 text-center text-xs text-gray-400"><img src="<?php echo base_url(); ?>assets/img/logo/favicon.svg" width="11" height="11" alt="<?php echo APP_BRAND; ?>" style="display:inline-block;vertical-align:-1px;margin-right:3px;-webkit-print-color-adjust:exact;print-color-adjust:exact;" /><?php echo APP_BRAND; ?>.ng | 08066620283</p>
</div>
<script>
	window.onload = function () { window.print(); };
</script>
</body>
</html>
