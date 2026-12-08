<?php
    require_once 'includes/tailwind_header.php';
?>

<div class="w-full">
	<div class="mb-6">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $lang_expenses_category; ?></h1>
	</div>

	<div class="mb-6 flex justify-end">
		<a href="<?=base_url()?>expenses/expense_category_add" class="rounded-lg bg-accent px-4 py-2.5 text-sm font-medium text-white hover:bg-accent-dark">+ <?php echo $lang_add_expenses_category; ?></a>
	</div>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_expenses_category_name; ?></th>
						<?php if ($restaurant_on) { ?>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_kind; ?></th>
						<?php } ?>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_status; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_action; ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<?php
                        $expData = $this->Constant_model->getDataAll('expense_categories', 'id', 'DESC');
                        if (count($expData) > 0) {
                            for ($i = 0; $i < count($expData); ++$i) {
                                $exp_id = $expData[$i]->id;
                                $exp_name = $expData[$i]->name;
                                $exp_status = $expData[$i]->status; ?>
					<tr>
						<td class="px-4 py-3 font-medium text-gray-900"><?php echo $exp_name; ?></td>
						<?php if ($restaurant_on) {
                            $exp_kind = isset($expData[$i]->kind) ? $expData[$i]->kind : 'overhead';
                            if ($exp_kind === '' || $exp_kind === null) { $exp_kind = 'overhead'; }
                        ?>
						<td class="px-4 py-3">
							<?php if ($exp_kind === 'running') { ?>
							<span class="rounded bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800"><?php echo $lang_kind_running; ?></span>
							<?php } else { ?>
							<span class="rounded bg-gray-100 px-2 py-0.5 text-xs font-semibold text-gray-700"><?php echo $lang_kind_overhead; ?></span>
							<?php } ?>
						</td>
						<?php } ?>
						<td class="px-4 py-3">
							<?php if ($exp_status == '1') { ?>
							<span class="rounded bg-green-100 px-2 py-0.5 text-xs font-semibold text-green-700"><?php echo $lang_active; ?></span>
							<?php } else { ?>
							<span class="rounded bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-700"><?php echo $lang_inactive; ?></span>
							<?php } ?>
						</td>
						<td class="px-4 py-3">
							<a href="<?=base_url()?>expenses/expense_category_edit?id=<?php echo $exp_id; ?>" class="rounded-md bg-accent px-3 py-1.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_edit; ?></a>
						</td>
					</tr>
					<?php
                                unset($exp_id);
                                unset($exp_name);
                                unset($exp_status);
                            }
                        } else { ?>
					<tr>
						<td colspan="<?php echo $restaurant_on ? 4 : 3; ?>" class="px-4 py-8 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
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
