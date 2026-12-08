<?php
    require_once 'includes/tailwind_header.php';

    // The running-cost report: what the period cost to cook, what came back, and
    // what was left. Sales and cost are defined in Constant_model — the same
    // definition the daily report uses — so the two can never disagree.
    //
    // The one thing this screen refuses to do is pretend. When days in the period
    // have no cost entered, the margin is labelled as covering only the days that
    // were entered. A margin over half the month is not a month's margin.
    $m = function ($n) {
        return number_format((float) $n, 2);
    };

    $has_data = (count($by_category) > 0 || count($days) > 0);
?>
<div class="w-full">

	<div class="mb-4 flex flex-wrap items-start justify-between gap-3">
		<div class="min-w-0">
			<h1 class="text-2xl font-semibold text-gray-900"><?php echo $lang_running_cost_report; ?></h1>
			<p class="mt-1 text-sm text-gray-500"><?php echo $lang_restaurant; ?> &middot; <?php echo $lang_running_cost; ?></p>
		</div>
		<a href="<?=base_url()?>restaurant/running_cost?outlet=<?php echo (int) $outlet_id; ?>&date=<?php echo $to; ?>"
			class="w-full rounded-lg border border-gray-300 px-4 py-2 text-center text-sm font-medium text-gray-700 hover:bg-gray-50 sm:w-auto"><?php echo $lang_open_sheet; ?></a>
	</div>

	<!-- Range -->
	<form action="<?=base_url()?>restaurant/report" method="get"
		class="mb-4 flex flex-wrap items-end gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
		<div>
			<label class="block text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_from; ?></label>
			<input type="date" name="from" value="<?php echo htmlspecialchars($from); ?>"
				class="mt-1 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
		</div>
		<div>
			<label class="block text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_to; ?></label>
			<input type="date" name="to" value="<?php echo htmlspecialchars($to); ?>"
				class="mt-1 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
		</div>
		<?php if (count($outlets) > 1) { ?>
		<div class="w-full min-w-0 sm:w-auto">
			<label class="block text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_outlet; ?></label>
			<select name="outlet"
				class="mt-1 w-full min-w-0 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none sm:w-auto sm:max-w-xs">
				<?php foreach ($outlets as $o) { ?>
				<option value="<?php echo (int) $o->id; ?>" <?php if ((int) $o->id === (int) $outlet_id) { echo 'selected="selected"'; } ?>><?php echo htmlspecialchars($o->name); ?></option>
				<?php } ?>
			</select>
		</div>
		<?php } ?>
		<button type="submit"
			class="rounded-lg bg-accent px-5 py-2 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_apply; ?></button>
	</form>

	<?php if ($dupe_count > 0) { ?>
	<div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
		<?php echo $lang_expense_warning; ?>
		<span class="font-semibold"><?php echo $currency; ?> <?php echo $m($dupe_total); ?></span>
		<span class="text-amber-700">(<?php echo (int) $dupe_count; ?>)</span>
		<a href="<?=base_url()?>expenses/view" class="ms-2 font-medium underline"><?php echo $lang_expenses; ?></a>
	</div>
	<?php } ?>

	<!-- The period in one glance -->
	<div class="mb-3 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_net_sales; ?></div>
			<div class="mt-1 text-2xl font-bold text-gray-900"><?php echo $currency; ?> <?php echo $m($sales['net_sales']); ?></div>
			<div class="mt-0.5 text-xs text-gray-400"><?php echo $lang_sales; ?> <?php echo $m($sales['sales']); ?> &minus; <?php echo $lang_returns; ?> <?php echo $m($sales['returns']); ?></div>
		</div>

		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_running_cost; ?></div>
			<div class="mt-1 text-2xl font-bold text-gray-900"><?php echo $currency; ?> <?php echo $m($running_cost); ?></div>
			<div class="mt-0.5 text-xs text-gray-400"><?php echo (int) $days_entered; ?> <?php echo $lang_days_entered; ?></div>
		</div>

		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_margin; ?></div>
			<div class="mt-1 text-2xl font-bold <?php echo ($margin >= 0) ? 'text-green-700' : 'text-red-600'; ?>">
				<?php echo $currency; ?> <?php echo $m($margin); ?>
			</div>
			<div class="mt-0.5 text-xs text-gray-400"><?php echo $m($margin_pct); ?>% <?php echo $lang_margin_percent; ?></div>
		</div>

		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_net; ?></div>
			<div class="mt-1 text-2xl font-bold <?php echo ($net >= 0) ? 'text-green-700' : 'text-red-600'; ?>">
				<?php echo $currency; ?> <?php echo $m($net); ?>
			</div>
			<div class="mt-0.5 text-xs text-gray-400"><?php echo $lang_overheads; ?> <?php echo $m($overheads); ?> <?php echo $lang_expenses; ?></div>
		</div>
	</div>

	<!-- The honest caveat -->
	<?php if ($missing_days > 0 && $period_days > 1) { ?>
	<div class="mb-4 rounded-xl border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-600">
		<span class="font-semibold text-gray-800"><?php echo (int) $missing_days; ?></span>
		<?php echo $lang_days_missing; ?>
	</div>
	<?php } ?>

	<?php if (!$has_data) { ?>
	<div class="rounded-xl border border-gray-200 bg-white px-4 py-10 text-center text-sm text-gray-500">
		<?php echo $lang_no_data; ?>
	</div>
	<?php } else { ?>

	<div class="grid grid-cols-1 gap-4 lg:grid-cols-2">

		<!-- What the money was spent on -->
		<div class="rounded-xl border border-gray-200 bg-white shadow-sm">
			<div class="border-b border-gray-100 px-4 py-3 text-sm font-semibold text-gray-900"><?php echo $lang_by_category; ?></div>
			<div class="overflow-x-auto">
				<table class="w-full text-sm">
					<thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
						<tr>
							<th class="px-3 py-2 text-start font-medium"><?php echo $lang_category; ?></th>
							<th class="px-3 py-2 text-end font-medium"><?php echo $lang_amount; ?></th>
							<th class="w-28 px-3 py-2 text-end font-medium"><?php echo $lang_share; ?></th>
						</tr>
					</thead>
					<tbody class="divide-y divide-gray-100">
						<?php foreach ($by_category as $row) { ?>
						<tr>
							<td class="px-3 py-2">
								<div class="text-gray-800 <?php echo $row['unitemised'] ? 'italic text-gray-500' : ''; ?>">
									<?php echo htmlspecialchars($row['category_name'] === '' ? $lang_unitemised : $row['category_name']); ?>
								</div>
								<div class="mt-1 h-1.5 w-full rounded bg-gray-100">
									<div class="h-1.5 rounded bg-gray-800" style="width: <?php echo min(100, (float) $row['share']); ?>%"></div>
								</div>
							</td>
							<td class="px-3 py-2 text-end font-medium text-gray-900"><?php echo $m($row['amount']); ?></td>
							<td class="px-3 py-2 text-end text-gray-500"><?php echo $m($row['share']); ?>%</td>
						</tr>
						<?php } ?>
					</tbody>
					<tfoot class="border-t border-gray-200 bg-gray-50">
						<tr>
							<td class="px-3 py-3 text-sm font-medium text-gray-700"><?php echo $lang_total; ?></td>
							<td class="px-3 py-3 text-end text-base font-bold text-gray-900"><?php echo $m($running_cost); ?></td>
							<td class="px-3 py-3"></td>
						</tr>
					</tfoot>
				</table>
			</div>
		</div>

		<!-- Day by day: sold, cost, left -->
		<div class="rounded-xl border border-gray-200 bg-white shadow-sm">
			<div class="border-b border-gray-100 px-4 py-3 text-sm font-semibold text-gray-900"><?php echo $lang_by_day; ?></div>
			<div class="max-h-[32rem] overflow-auto">
				<table class="w-full text-sm">
					<thead class="sticky top-0 bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
						<tr>
							<th class="px-3 py-2 text-start font-medium"><?php echo $lang_date; ?></th>
							<th class="px-3 py-2 text-end font-medium"><?php echo $lang_sales; ?></th>
							<th class="px-3 py-2 text-end font-medium"><?php echo $lang_running_cost; ?></th>
							<th class="px-3 py-2 text-end font-medium"><?php echo $lang_margin; ?></th>
						</tr>
					</thead>
					<tbody class="divide-y divide-gray-100">
						<?php foreach ($days as $d) { ?>
						<tr>
							<td class="px-3 py-2 text-gray-700"><?php echo htmlspecialchars($d['date']); ?></td>
							<td class="px-3 py-2 text-end text-gray-700"><?php echo $m($d['sales']); ?></td>
							<td class="px-3 py-2 text-end">
								<?php if ($d['entered']) { ?>
								<span class="text-gray-900"><?php echo $m($d['cost']); ?></span>
								<?php } else { ?>
								<a href="<?=base_url()?>restaurant/running_cost?outlet=<?php echo (int) $outlet_id; ?>&date=<?php echo htmlspecialchars($d['date']); ?>"
									class="text-xs font-medium text-amber-700 underline"><?php echo $lang_running_cost_today; ?></a>
								<?php } ?>
							</td>
							<td class="px-3 py-2 text-end font-medium <?php echo ($d['margin'] >= 0) ? 'text-green-700' : 'text-red-600'; ?>">
								<?php echo $m($d['margin']); ?>
								<span class="ms-1 text-xs text-gray-400"><?php echo $m($d['margin_pct']); ?>%</span>
							</td>
						</tr>
						<?php } ?>
					</tbody>
				</table>
			</div>
		</div>
	</div>

	<?php } ?>
</div>

<?php
    require_once 'includes/tailwind_footer.php';
?>
