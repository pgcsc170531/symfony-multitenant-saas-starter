<?php
    require_once 'includes/tailwind_header.php';
    require_once 'includes/alert.php';
?>
<div class="w-full">
	<div class="mb-6">
		<h1 class="text-2xl font-semibold text-gray-900"><?php echo $this->lang->line('daily_report'); ?></h1>
	</div>

	<form action="<?=base_url()?>dailyreport/compile" method="get" class="mb-6 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
		<div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('date'); ?></label>
				<input type="date" name="date" value="<?php echo date('Y-m-d'); ?>" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('choose_outlet'); ?></label>
				<select name="outlet_id" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
					<option value="0"><?php echo $this->lang->line('all_outlets'); ?></option>
					<?php foreach ($this->Constant_model->getDataAll('outlets', 'id', 'ASC') as $o) { ?>
					<option value="<?php echo $o->id; ?>"><?php echo $o->name; ?></option>
					<?php } ?>
				</select>
			</div>
			<div class="flex items-end">
				<button type="submit" class="w-full rounded-lg bg-accent px-4 py-2.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $this->lang->line('compile'); ?></button>
			</div>
		</div>
	</form>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('date'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('outlets'); ?></th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $this->lang->line('total_amount'); ?></th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $this->lang->line('stock'); ?></th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $this->lang->line('expenses'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('action'); ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
				<?php if (count($reports) > 0) {
                    foreach ($reports as $r) { ?>
					<tr>
						<td class="px-4 py-3 font-medium text-gray-900"><?php echo date('d M Y', strtotime($r->report_date)); ?></td>
						<td class="px-4 py-3 text-gray-600"><?php echo ($r->outlet_id == 0) ? $this->lang->line('all_outlets') : $r->outlet_id; ?></td>
						<td class="px-4 py-3 text-right text-gray-900"><?php echo number_format($r->total_sales, 2); ?></td>
						<td class="px-4 py-3 text-right text-gray-900"><?php echo number_format($r->total_stock_in, 2); ?></td>
						<td class="px-4 py-3 text-right text-gray-900"><?php echo number_format($r->total_expenses, 2); ?></td>
						<td class="px-4 py-3 whitespace-nowrap">
							<a href="<?=base_url()?>dailyreport/view?date=<?php echo $r->report_date; ?>&outlet_id=<?php echo $r->outlet_id; ?>" class="font-medium text-accent hover:text-accent-dark"><?php echo $this->lang->line('view'); ?></a>
							<a href="<?=base_url()?>dailyreport/pdf?date=<?php echo $r->report_date; ?>&outlet_id=<?php echo $r->outlet_id; ?>" target="_blank" class="ml-3 font-medium text-gray-700 hover:text-gray-900">PDF</a>
						</td>
					</tr>
				<?php }
                    } else { ?>
					<tr><td colspan="6" class="px-4 py-8 text-center text-gray-400"><?php echo $this->lang->line('no_records'); ?></td></tr>
				<?php } ?>
				</tbody>
			</table>
		</div>
	</div>
</div>

<?php
    require_once 'includes/tailwind_footer.php';
?>
