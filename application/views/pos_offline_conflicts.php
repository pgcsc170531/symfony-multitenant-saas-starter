<?php
/**
 * Offline stock conflicts — pos/offline_conflicts  (§6.4)
 * ============================================================================
 * A product that an offline sale pushed below zero. This is not a bug: the
 * goods physically left the shop. Three tills selling the same product while
 * disconnected will legitimately produce a negative figure, and the manager
 * clears it during the next stock take.
 *
 * Each row keeps the contributing offline references so the figure can be
 * traced back to the exact tills and sales that produced it.
 * ============================================================================
 */
    require_once 'includes/tailwind_header.php';

    $lang_title   = $this->lang->line('offline_conflicts');
    $lang_hint    = $this->lang->line('offline_conflicts_hint');
    $lang_code    = $this->lang->line('code');
    $lang_name    = $this->lang->line('name');
    $lang_outlet  = $this->lang->line('outlet');
    $lang_qty_now = $this->lang->line('offline_qty_now');
    $lang_imports = $this->lang->line('offline_import_count');
    $lang_last    = $this->lang->line('offline_last_import');
    $lang_refs    = $this->lang->line('offline_reference');
    $lang_back    = $this->lang->line('back');

    $outlet_names = array();
    foreach ($outlets as $o) {
        $outlet_names[$o->id] = $o->name;
    }
?>

<div class="w-full">
	<div class="mb-6 flex flex-wrap items-start justify-between gap-3">
		<div>
			<h1 class="text-2xl font-semibold text-gray-900"><?php echo $lang_title; ?></h1>
			<p class="mt-1 max-w-2xl text-sm text-gray-500"><?php echo $lang_hint; ?></p>
		</div>
		<a href="<?=base_url()?>pos/offline_imports" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_back; ?></a>
	</div>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_code; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_name; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_outlet; ?></th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $lang_qty_now; ?></th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $lang_imports; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_last; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_refs; ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<?php if (empty($rows)) { ?>
					<tr><td colspan="7" class="px-4 py-8 text-center text-gray-400"><?php echo $this->lang->line('offline_conflicts_empty'); ?></td></tr>
					<?php } ?>
					<?php foreach ($rows as $r) { ?>
					<tr>
						<td class="px-4 py-3 font-mono text-xs text-gray-700"><?php echo htmlspecialchars($r->product_code); ?></td>
						<td class="px-4 py-3 font-medium text-gray-900"><?php echo htmlspecialchars((string) $r->product_name); ?></td>
						<td class="px-4 py-3 text-gray-700"><?php echo isset($outlet_names[$r->outlet_id]) ? htmlspecialchars($outlet_names[$r->outlet_id]) : '#' . (int) $r->outlet_id; ?></td>
						<td class="px-4 py-3 text-right font-bold <?php echo ($r->qty_now !== null && $r->qty_now < 0) ? 'text-red-600' : 'text-gray-700'; ?>">
							<?php echo $r->qty_now === null ? '—' : number_format($r->qty_now, 2); ?>
						</td>
						<td class="px-4 py-3 text-right text-gray-700"><?php echo (int) $r->import_count; ?></td>
						<td class="whitespace-nowrap px-4 py-3 text-gray-600"><?php echo htmlspecialchars($r->last_import); ?></td>
						<td class="px-4 py-3">
							<div class="flex max-w-xs flex-wrap gap-1">
								<?php foreach ($r->refs as $ref) { ?>
								<span class="break-all rounded bg-gray-100 px-1.5 py-0.5 font-mono text-[10px] text-gray-600"><?php echo htmlspecialchars($ref); ?></span>
								<?php } ?>
							</div>
						</td>
					</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
	</div>
</div>

<?php
    require_once 'includes/tailwind_footer.php';
?>
