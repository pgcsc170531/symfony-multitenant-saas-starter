<?php
/**
 * Device registry — pos/devices  (§4A.4)
 * ============================================================================
 * This screen is the honest answer to "how does the system know a till is
 * unsynced?".
 *
 * It does NOT know how many sales are missing — a truly offline machine cannot
 * phone home. What it knows is which tills exist and when each one last checked
 * in. A till that has gone quiet is the signal that the daily report may be
 * incomplete, and this is where a manager resolves it.
 * ============================================================================
 */
    require_once 'includes/tailwind_header.php';

    $lang_title     = $this->lang->line('offline_devices');
    $lang_hint      = $this->lang->line('offline_devices_hint');
    $lang_label     = $this->lang->line('offline_device');
    $lang_outlet    = $this->lang->line('outlet');
    $lang_last_seen = $this->lang->line('offline_last_seen');
    $lang_last_sync = $this->lang->line('offline_last_sync');
    $lang_pending   = $this->lang->line('offline_pending_count');
    $lang_rename    = $this->lang->line('offline_device_rename');
    $lang_retire    = $this->lang->line('offline_device_retire');
    $lang_revive    = $this->lang->line('offline_device_revive');
    $lang_version   = $this->lang->line('offline_app_version');
    $lang_never     = $this->lang->line('never');
    $lang_registered = $this->lang->line('offline_registered');
    $lang_stale     = $this->lang->line('offline_device_stale');
    $lang_retired   = $this->lang->line('offline_device_retired');
    $lang_save      = $this->lang->line('save');
    $lang_cancel    = $this->lang->line('cancel');
    $lang_back      = $this->lang->line('back');

    $outlet_names = array();
    foreach ($outlets as $o) {
        $outlet_names[$o->id] = $o->name;
    }
?>

<div class="w-full" x-data="deviceList()">
	<div class="mb-6 flex flex-wrap items-start justify-between gap-3">
		<div>
			<h1 class="text-2xl font-semibold text-gray-900"><?php echo $lang_title; ?></h1>
			<p class="mt-1 max-w-2xl text-sm text-gray-500"><?php echo $lang_hint; ?></p>
		</div>
		<div class="flex gap-2">
			<a href="<?=base_url()?>pos/offline_imports" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $this->lang->line('offline_imports'); ?></a>
			<a href="<?=base_url()?>dashboard" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_back; ?></a>
		</div>
	</div>

	<div class="mb-4 rounded-lg border border-sky-200 bg-sky-50 px-3 py-2 text-xs leading-relaxed text-sky-900">
		<?php echo $this->lang->line('offline_devices_note'); ?>
		<strong><?php echo (int) $stale_minutes; ?> <?php echo $this->lang->line('offline_minutes'); ?></strong>
	</div>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_label; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_outlet; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_last_seen; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_last_sync; ?></th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $lang_pending; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_version; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<?php if (empty($devices)) { ?>
					<tr><td colspan="7" class="px-4 py-8 text-center text-gray-400"><?php echo $this->lang->line('offline_devices_empty'); ?></td></tr>
					<?php } ?>
					<?php foreach ($devices as $d) {
						$is_retired = ((int) $d->status === 0);
						$last_seen  = $d->last_seen_datetime ? strtotime($d->last_seen_datetime) : null;
						$is_stale   = (!$is_retired && ($last_seen === null || $last_seen < $stale_cutoff));
					?>
					<tr class="<?php echo $is_retired ? 'bg-gray-50 text-gray-400' : ''; ?>">
						<td class="px-4 py-3">
							<div class="font-medium <?php echo $is_retired ? 'text-gray-400' : 'text-gray-900'; ?>">
								<?php echo htmlspecialchars($d->device_label); ?>
							</div>
							<div class="font-mono text-[11px] text-gray-400"><?php echo htmlspecialchars(substr($d->device_uuid, 0, 8)); ?></div>
							<?php if ($is_retired) { ?>
							<span class="mt-1 inline-block rounded bg-gray-200 px-2 py-0.5 text-[11px] font-semibold text-gray-600"><?php echo $lang_retired; ?></span>
							<?php if (!empty($d->retired_note)) { ?>
							<div class="mt-1 text-[11px] text-gray-500"><?php echo htmlspecialchars($d->retired_note); ?></div>
							<?php } ?>
							<?php } elseif ($is_stale) { ?>
							<span class="mt-1 inline-block rounded bg-amber-100 px-2 py-0.5 text-[11px] font-semibold text-amber-800"><?php echo $lang_stale; ?></span>
							<?php } ?>
						</td>
						<td class="px-4 py-3 text-gray-700">
							<?php echo isset($outlet_names[$d->outlet_id]) ? htmlspecialchars($outlet_names[$d->outlet_id]) : '#' . (int) $d->outlet_id; ?>
						</td>
						<td class="whitespace-nowrap px-4 py-3 <?php echo $is_stale && !$is_retired ? 'font-semibold text-amber-700' : 'text-gray-600'; ?>">
							<?php echo $d->last_seen_datetime ? htmlspecialchars($d->last_seen_datetime) : $lang_never; ?>
						</td>
						<td class="whitespace-nowrap px-4 py-3 text-gray-600">
							<?php echo $d->last_sync_datetime ? htmlspecialchars($d->last_sync_datetime) : $lang_never; ?>
						</td>
						<td class="px-4 py-3 text-right">
							<?php if ((int) $d->pending_count > 0) { ?>
							<span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-bold text-amber-800"><?php echo (int) $d->pending_count; ?></span>
							<?php if (isset($d->pending_total) && (float) $d->pending_total > 0) { ?>
							<div class="mt-1 whitespace-nowrap text-[11px] font-semibold text-amber-700">
								<?php echo htmlspecialchars(isset($currency) ? $currency : ''); ?> <?php echo number_format((float) $d->pending_total, 2); ?>
							</div>
							<?php } ?>
							<?php if (!empty($d->pending_oldest_datetime)) { ?>
							<div class="mt-0.5 whitespace-nowrap text-[11px] text-gray-500"><?php echo htmlspecialchars($d->pending_oldest_datetime); ?></div>
							<?php } ?>
							<?php } else { ?>
							<span class="text-gray-400">0</span>
							<?php } ?>
						</td>
						<td class="px-4 py-3 font-mono text-[11px] text-gray-500"><?php echo htmlspecialchars((string) $d->app_version); ?></td>
						<td class="whitespace-nowrap px-4 py-3 text-right">
							<button type="button" @click="rename(<?php echo (int) $d->id; ?>, '<?php echo htmlspecialchars(addslashes($d->device_label), ENT_QUOTES); ?>')"
								class="rounded border border-gray-300 px-2 py-1 text-xs text-gray-700 hover:bg-gray-50"><?php echo $lang_rename; ?></button>
							<?php if ($is_retired) { ?>
							<button type="button" @click="act(<?php echo (int) $d->id; ?>, 'revive', '')"
								class="rounded border border-gray-300 px-2 py-1 text-xs text-gray-700 hover:bg-gray-50"><?php echo $lang_revive; ?></button>
							<?php } else { ?>
							<button type="button" @click="retire(<?php echo (int) $d->id; ?>)"
								class="rounded border border-amber-300 bg-amber-50 px-2 py-1 text-xs font-medium text-amber-800 hover:bg-amber-100"><?php echo $lang_retire; ?></button>
							<?php } ?>
						</td>
					</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
	</div>
</div>

<script>
	function deviceList() {
		return {
			busy: false,

			async act(id, action, label) {
				if (this.busy) { return; }
				this.busy = true;
				try {
					const res = await Kyahi.postJSON('<?=base_url()?>pos/device_save', {
						id: id,
						action: action,
						label: label
					});
					if (res && res.success) {
						Kyahi.alertAndReload('success', res.message);
					} else {
						Kyahi.alert('error', (res && res.message) ? res.message : 'Could not save.');
					}
				} catch (e) { Kyahi.netError(e); }
				this.busy = false;
			},

			rename(id, current) {
				const label = window.prompt('<?php echo addslashes($lang_label); ?>', current);
				if (label === null) { return; }
				this.act(id, 'rename', label);
			},

			retire(id) {
				/* Retiring silences the report flag for this till, so ask why. */
				const note = window.prompt('<?php echo addslashes($this->lang->line('offline_device_retire_note')); ?>', '');
				if (note === null) { return; }
				this.act(id, 'retire', note);
			}
		};
	}
</script>

<?php
    require_once 'includes/tailwind_footer.php';
?>
