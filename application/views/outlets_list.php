<?php
    require_once 'includes/tailwind_header.php';
?>
<style>
	.pagination { display: inline-flex; gap: 4px; list-style: none; padding: 0; margin: 0; flex-wrap: wrap; }
	.pagination li a { display: inline-block; padding: 6px 12px; border: 1px solid #d1d5db; border-radius: 6px; background: #fff; color: #374151; text-decoration: none; font-size: 13px; }
	.pagination li.active a { background: #111827; border-color: #111827; color: #fff; }
	.pagination li.disabled a { color: #9ca3af; }
</style>

<div class="w-full" x-data="outletsList()">
	<div class="mb-6 text-center">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $setting_site_name; ?></h1>
		<h2 class="mt-1 text-lg font-semibold uppercase text-gray-500"><?php echo $lang_outlets; ?></h2>
	</div>

	<div class="mb-6 flex justify-end">
		<?php if ($user_role == 1) { ?>
		<a href="<?=base_url()?>setting/addoutlet" class="rounded-lg bg-accent px-4 py-2.5 text-sm font-medium text-white hover:bg-accent-dark">+ <?php echo $lang_add_new_outlet; ?></a>
		<?php } ?>
	</div>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_outlet_name; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_address; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_contact_number; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_status; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_action; ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<?php if (count($results) > 0) {
                        foreach ($results as $data) {
                            $id = $data->id;
                            $name = $data->name;
                            $address = $data->address;
                            $contact = $data->contact_number;
                            $status = $data->status; ?>
					<tr>
						<td class="px-4 py-3 font-medium text-gray-900"><?php echo $name; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo $address; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo $contact; ?></td>
						<td class="px-4 py-3">
							<?php if ($status == '1') { ?>
							<span class="rounded bg-green-100 px-2 py-0.5 text-xs font-semibold text-green-700"><?php echo $lang_active; ?></span>
							<?php } else { ?>
							<span class="rounded bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-700"><?php echo $lang_inactive; ?></span>
							<?php } ?>
						</td>
						<td class="px-4 py-3">
							<div class="flex items-center gap-2">
								<a href="<?=base_url()?>setting/editoutlet?id=<?php echo $id; ?>" class="rounded-md bg-accent px-3 py-1.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_edit; ?></a>
								<?php if ($user_role == 1) { ?>
								<button type="button" @click="del(<?php echo $id; ?>, '<?php echo addslashes($name); ?>')" class="rounded-md bg-red-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-red-500"><?php echo $this->lang->line('delete'); ?></button>
								<?php } ?>
							</div>
						</td>
					</tr>
					<?php }
                    } else { ?>
					<tr>
						<td colspan="5" class="px-4 py-8 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
					</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
		<?php if (!empty($links)) { ?>
		<div class="flex flex-col items-center justify-between gap-2 border-t border-gray-200 px-4 py-3 text-sm text-gray-600 sm:flex-row">
			<span><?php echo $displayshowingentries; ?></span>
			<span><?php echo $links; ?></span>
		</div>
		<?php } ?>
	</div>
</div>

<script>
	function outletsList() {
		return {
			async del(id, name) {
				if (!confirm('Delete ' + name + '?')) return;
				try {
					const res = await fetch('<?=base_url()?>setting/deleteOutlet', {
						method: 'POST',
						body: new URLSearchParams({ outlet_id: id, outlet_name: name }),
						headers: { 'X-Requested-With': 'XMLHttpRequest' }
					});
					const data = await res.json();
					if (data.success) {
						Kyahi.alert('success', data.message);
						setTimeout(function () { window.location.href = data.redirect || '<?=base_url()?>setting/outlets'; }, 2000);
					} else {
						Kyahi.alert('error', data.message || Kyahi.msg('unknown'));
					}
				} catch (e) { Kyahi.netError(e); }
			}
		};
	}
</script>

<?php
    require_once 'includes/alert.php';
    require_once 'includes/tailwind_footer.php';
?>