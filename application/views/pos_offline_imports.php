<?php
/**
 * Admin audit — pos/offline_imports  (§4.3)
 * ============================================================================
 * "What arrived, when, from which till, and what did it complain about?"
 *
 * This is also where an offline CREDIT sale would show up. The till refuses
 * credit while disconnected (§7.1), but if one ever arrives it is imported and
 * flagged rather than discarded — so this page is the review queue for it.
 * ============================================================================
 */
    require_once 'includes/tailwind_header.php';

    $lang_title     = $this->lang->line('offline_imports');
    $lang_hint      = $this->lang->line('offline_imports_hint');
    $lang_ref       = $this->lang->line('offline_reference');
    $lang_device    = $this->lang->line('offline_device');
    $lang_status    = $this->lang->line('status');
    $lang_flags     = $this->lang->line('offline_flags');
    $lang_date      = $this->lang->line('date');
    $lang_sale      = $this->lang->line('sale_id');
    $lang_outlet    = $this->lang->line('outlet');
    $lang_imported  = $this->lang->line('offline_status_imported');
    $lang_duplicate = $this->lang->line('offline_status_duplicate');
    $lang_error     = $this->lang->line('offline_status_error');
    $lang_details   = $this->lang->line('offline_details');
    $lang_search    = $this->lang->line('search');
    $lang_reset     = $this->lang->line('reset');
    $lang_all       = $this->lang->line('all');
    $lang_filter    = $this->lang->line('filter');
    $lang_devices   = $this->lang->line('offline_devices');
    $lang_conflicts = $this->lang->line('offline_conflicts');

    $flag_labels = array(
        'negative_stock'  => $this->lang->line('offline_flag_negative_stock'),
        'clock_skew'      => $this->lang->line('offline_flag_clock_skew'),
        'offline_credit'  => $this->lang->line('offline_flag_offline_credit'),
        'offline_deposit' => $this->lang->line('offline_flag_offline_deposit'),
    );

    $outlet_names = array();
    foreach ($outlets as $o) {
        $outlet_names[$o->id] = $o->name;
    }

    $pages = (int) ceil($total / max(1, $per_page));
    $qs = $_GET;
    unset($qs['page']);
    $base_qs = http_build_query($qs);
    $page_url = function ($p) use ($base_qs) {
        return base_url() . 'pos/offline_imports?' . ($base_qs ? $base_qs . '&' : '') . 'page=' . $p;
    };
?>

<div class="w-full">
	<div class="mb-6 flex flex-wrap items-start justify-between gap-3">
		<div>
			<h1 class="text-2xl font-semibold text-gray-900"><?php echo $lang_title; ?></h1>
			<p class="mt-1 max-w-2xl text-sm text-gray-500"><?php echo $lang_hint; ?></p>
		</div>
		<div class="flex flex-wrap gap-2">
			<a href="<?=base_url()?>pos/devices" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_devices; ?></a>
			<a href="<?=base_url()?>pos/offline_conflicts" class="rounded-lg border <?php echo $conflicts > 0 ? 'border-amber-400 bg-amber-50 text-amber-900' : 'border-gray-300 bg-white text-gray-700'; ?> px-4 py-2 text-sm font-medium hover:bg-gray-50">
				<?php echo $lang_conflicts; ?><?php if ($conflicts > 0) { echo ' (' . (int) $conflicts . ')'; } ?>
			</a>
		</div>
	</div>

	<!-- Filters -->
	<form method="get" action="<?=base_url()?>pos/offline_imports" class="mb-4 flex flex-wrap items-end gap-2">
		<div>
			<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $lang_search; ?></label>
			<input type="text" name="q" value="<?php echo htmlspecialchars($filters['q']); ?>" placeholder="<?php echo $lang_ref; ?> / <?php echo $lang_device; ?>"
				class="w-56 rounded-lg border border-gray-300 px-3 py-2 text-sm" />
		</div>
		<div>
			<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $lang_status; ?></label>
			<select name="status" class="rounded-lg border border-gray-300 px-3 py-2 text-sm">
				<option value=""><?php echo $lang_all; ?></option>
				<option value="imported" <?php echo $filters['status'] === 'imported' ? 'selected' : ''; ?>><?php echo $lang_imported; ?></option>
				<option value="duplicate" <?php echo $filters['status'] === 'duplicate' ? 'selected' : ''; ?>><?php echo $lang_duplicate; ?></option>
				<option value="error" <?php echo $filters['status'] === 'error' ? 'selected' : ''; ?>><?php echo $lang_error; ?></option>
			</select>
		</div>
		<div>
			<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $lang_flags; ?></label>
			<select name="flag" class="rounded-lg border border-gray-300 px-3 py-2 text-sm">
				<option value=""><?php echo $lang_all; ?></option>
				<option value="offline_credit" <?php echo $filters['flag'] === 'offline_credit' ? 'selected' : ''; ?>><?php echo $this->lang->line('offline_flag_offline_credit'); ?></option>
				<option value="negative_stock" <?php echo $filters['flag'] === 'negative_stock' ? 'selected' : ''; ?>><?php echo $this->lang->line('offline_flag_negative_stock'); ?></option>
				<option value="clock_skew" <?php echo $filters['flag'] === 'clock_skew' ? 'selected' : ''; ?>><?php echo $this->lang->line('offline_flag_clock_skew'); ?></option>
			</select>
		</div>
		<?php if (count($outlets) > 1) { ?>
		<div>
			<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $lang_outlet; ?></label>
			<select name="outlet_id" class="rounded-lg border border-gray-300 px-3 py-2 text-sm">
				<option value="0"><?php echo $lang_all; ?></option>
				<?php foreach ($outlets as $o) { ?>
				<option value="<?php echo $o->id; ?>" <?php echo (int) $filters['outlet_id'] === (int) $o->id ? 'selected' : ''; ?>><?php echo htmlspecialchars($o->name); ?></option>
				<?php } ?>
			</select>
		</div>
		<?php } ?>
		<div>
			<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $lang_date; ?></label>
			<div class="flex items-center gap-1">
				<input type="date" name="from" value="<?php echo htmlspecialchars($filters['from']); ?>" class="rounded-lg border border-gray-300 px-2 py-2 text-sm" />
				<span class="text-gray-400">–</span>
				<input type="date" name="to" value="<?php echo htmlspecialchars($filters['to']); ?>" class="rounded-lg border border-gray-300 px-2 py-2 text-sm" />
			</div>
		</div>
		<button type="submit" class="rounded-lg bg-accent px-4 py-2 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_filter; ?></button>
		<a href="<?=base_url()?>pos/offline_imports" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_reset; ?></a>
	</form>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('offline_imported_at'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_ref; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_sale; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_device; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_outlet; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_status; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_flags; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<?php if (empty($logs)) { ?>
					<tr>
						<td colspan="8" class="px-4 py-8 text-center text-gray-400"><?php echo $this->lang->line('offline_imports_empty'); ?></td>
					</tr>
					<?php } ?>
					<?php foreach ($logs as $row) {
						$flags = array_filter(array_map('trim', explode(',', (string) $row->conflict_flags)));
					?>
					<tr>
						<td class="whitespace-nowrap px-4 py-3 text-gray-600"><?php echo htmlspecialchars($row->created_datetime); ?></td>
						<td class="px-4 py-3">
							<span class="break-all font-mono text-xs text-gray-700"><?php echo htmlspecialchars($row->offline_ref); ?></span>
						</td>
						<td class="px-4 py-3">
							<?php if (!empty($row->order_id)) { ?>
							<a href="<?=base_url()?>pos/view_invoice?id=<?php echo (int) $row->order_id; ?>" target="_blank" class="font-medium text-blue-700 hover:underline">#<?php echo (int) $row->order_id; ?></a>
							<?php } else { ?>
							<span class="text-gray-400">—</span>
							<?php } ?>
						</td>
						<td class="px-4 py-3 text-gray-700">
							<?php echo htmlspecialchars((string) $row->device_label); ?>
							<?php if (!empty($row->device_uuid)) { ?>
							<div class="font-mono text-[11px] text-gray-400"><?php echo htmlspecialchars(substr($row->device_uuid, 0, 8)); ?></div>
							<?php } ?>
						</td>
						<td class="px-4 py-3 text-gray-700">
							<?php echo isset($outlet_names[$row->outlet_id]) ? htmlspecialchars($outlet_names[$row->outlet_id]) : '#' . (int) $row->outlet_id; ?>
						</td>
						<td class="px-4 py-3">
							<?php
                                $cls = 'bg-gray-100 text-gray-700';
                                $label = $lang_error;
                                if ($row->status === 'imported') { $cls = 'bg-green-100 text-green-800'; $label = $lang_imported; }
                                elseif ($row->status === 'duplicate') { $cls = 'bg-sky-100 text-sky-800'; $label = $lang_duplicate; }
                                else { $cls = 'bg-red-100 text-red-700'; }
                            ?>
							<span class="rounded-full px-2 py-0.5 text-xs font-semibold <?php echo $cls; ?>"><?php echo $label; ?></span>
							<?php if (!empty($row->message)) { ?>
							<div class="mt-1 max-w-xs text-xs text-gray-500"><?php echo htmlspecialchars($row->message); ?></div>
							<?php } ?>
						</td>
						<td class="px-4 py-3">
							<?php if (empty($flags)) { ?>
							<span class="text-gray-400">—</span>
							<?php } ?>
							<?php foreach ($flags as $f) { ?>
							<span class="mb-0.5 inline-block rounded bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-800">
								<?php echo isset($flag_labels[$f]) ? $flag_labels[$f] : htmlspecialchars($f); ?>
							</span>
							<?php } ?>
						</td>
						<td class="px-4 py-3">
							<?php if (!empty($row->payload_json)) { ?>
							<details>
								<summary class="cursor-pointer text-xs text-gray-600 hover:text-gray-900"><?php echo $lang_details; ?></summary>
								<pre class="mt-1 max-h-56 w-72 overflow-auto rounded bg-gray-50 p-2 text-[10px] leading-snug text-gray-700"><?php echo htmlspecialchars(json_encode(json_decode($row->payload_json), JSON_PRETTY_PRINT)); ?></pre>
							</details>
							<?php } ?>
						</td>
					</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
	</div>

	<?php if ($pages > 1) { ?>
	<div class="mt-4 flex items-center justify-between text-sm">
		<span class="text-gray-500">
			<?php echo $this->lang->line('showing'); ?> <?php echo (($page - 1) * $per_page) + 1; ?>–<?php echo min($page * $per_page, $total); ?>
			<?php echo $this->lang->line('of'); ?> <?php echo (int) $total; ?>
		</span>
		<div class="flex gap-2">
			<?php if ($page > 1) { ?>
			<a href="<?php echo $page_url($page - 1); ?>" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 font-medium text-gray-700 hover:bg-gray-50"><?php echo $this->lang->line('previous'); ?></a>
			<?php } ?>
			<?php if ($page < $pages) { ?>
			<a href="<?php echo $page_url($page + 1); ?>" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 font-medium text-gray-700 hover:bg-gray-50"><?php echo $this->lang->line('next'); ?></a>
			<?php } ?>
		</div>
	</div>
	<?php } ?>
</div>

<?php
    require_once 'includes/tailwind_footer.php';
?>
