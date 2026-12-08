<?php
    require_once 'includes/tailwind_header.php';
?>

<div class="w-full">
	<div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $this->lang->line('stock_take_management'); ?></h1>
		<a href="<?=base_url()?>stock_take/start_new" class="rounded-lg bg-accent px-4 py-2.5 text-sm font-medium text-white hover:bg-accent-dark">+ <?php echo $this->lang->line('start_new_stock_take'); ?></a>
	</div>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('date_started'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('reference_no'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('status'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('date_closed'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('action'); ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<?php if (count($stock_takes) > 0) {
                        foreach ($stock_takes as $st) { ?>
					<tr>
						<td class="whitespace-nowrap px-4 py-3 text-gray-900"><?php echo date('d-m-Y H:i A', strtotime($st->created_datetime)); ?></td>
						<td class="px-4 py-3 font-medium text-gray-900"><?php echo $st->reference_no; ?></td>
						<td class="px-4 py-3">
							<?php if ($st->status == 0) { ?>
							<span class="rounded bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-700"><?php echo $this->lang->line('in_progress'); ?></span>
							<?php } else { ?>
							<span class="rounded bg-green-100 px-2 py-0.5 text-xs font-semibold text-green-700"><?php echo $this->lang->line('completed'); ?></span>
							<?php } ?>
						</td>
						<td class="whitespace-nowrap px-4 py-3 text-gray-900"><?php echo ($st->closed_datetime != null) ? date('d-m-Y H:i A', strtotime($st->closed_datetime)) : '-'; ?></td>
						<td class="px-4 py-3">
							<?php if ($st->status == 0) { ?>
							<a href="<?=base_url()?>stock_take/count_interface?id=<?php echo $st->id; ?>" class="rounded-md bg-accent px-3 py-1.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $this->lang->line('resume_count'); ?></a>
							<?php } else { ?>
							<a href="<?=base_url()?>stock_take/view_report?id=<?php echo $st->id; ?>" class="rounded-md bg-gray-100 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-200"><?php echo $this->lang->line('view_report'); ?></a>
							<?php } ?>
						</td>
					</tr>
					<?php }
                    } else { ?>
					<tr>
						<td colspan="5" class="px-4 py-8 text-center text-gray-400"><?php echo $this->lang->line('no_stock_takes'); ?></td>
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