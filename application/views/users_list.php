<?php
    require_once 'includes/tailwind_header.php';
?>
<style>
	.pagination { display: inline-flex; gap: 4px; list-style: none; padding: 0; margin: 0; flex-wrap: wrap; }
	.pagination li a { display: inline-block; padding: 6px 12px; border: 1px solid #d1d5db; border-radius: 6px; background: #fff; color: #374151; text-decoration: none; font-size: 13px; }
	.pagination li.active a { background: #111827; border-color: #111827; color: #fff; }
	.pagination li.disabled a { color: #9ca3af; }
</style>

<div class="w-full">
	<div class="mb-6 text-center">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $setting_site_name; ?></h1>
		<h2 class="mt-1 text-lg font-semibold uppercase text-gray-500"><?php echo $lang_users; ?></h2>
	</div>

	<div class="mb-6 flex justify-end">
		<?php if ($user_role < 3) { ?>
		<a href="<?=base_url()?>setting/adduser" class="rounded-lg bg-accent px-4 py-2.5 text-sm font-medium text-white hover:bg-accent-dark">+ <?php echo $lang_add_new_user; ?></a>
		<?php } ?>
	</div>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_full_name; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_email; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_role; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_outlets; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_status; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_action; ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<?php if (count($results) > 0) {
                        foreach ($results as $data) {
                            $id = $data->id;
                            $fullname = $data->fullname;
                            $email = $data->email;
                            $role_id = $data->role_id;
                            $outlet_id = $data->outlet_id;
                            $status = $data->status;

                            $outlet_name = '-';
                            if ($outlet_id > 0) {
                                $outletNameData = $this->Constant_model->getDataOneColumn('outlets', 'id', "$outlet_id");
                                if (count($outletNameData) > 0) {
                                    $outlet_name = $outletNameData[0]->name;
                                }
                            }

                            // Role names come from the Roles module (passed in by the
                            // controller). The legacy `user_roles` table this used to
                            // read showed 2016 names — or nothing for a role added
                            // since.
                            $has_role = isset($role_names[$role_id]);
                            $role_name = $has_role ? $role_names[$role_id] : $lang_role_unknown . ' (#' . (int) $role_id . ')'; ?>
					<tr>
						<td class="px-4 py-3 font-medium text-gray-900"><?php echo $fullname; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo $email; ?></td>
						<td class="px-4 py-3 <?php echo $has_role ? 'text-gray-900' : 'text-gray-400 italic'; ?>"><?php echo htmlspecialchars($role_name); ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo $outlet_name; ?></td>
						<td class="px-4 py-3">
							<?php if ($status == '1') { ?>
							<span class="rounded bg-green-100 px-2 py-0.5 text-xs font-semibold text-green-700"><?php echo $lang_active; ?></span>
							<?php } else { ?>
							<span class="rounded bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-700"><?php echo $lang_inactive; ?></span>
							<?php } ?>
						</td>
						<td class="px-4 py-3">
							<div class="flex items-center gap-2">
								<a href="<?=base_url()?>setting/changePassword?id=<?php echo $id; ?>" class="rounded-md bg-gray-100 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-200"><?php echo $lang_change_password; ?></a>
								<a href="<?=base_url()?>setting/edituser?id=<?php echo $id; ?>" class="rounded-md bg-accent px-3 py-1.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_edit; ?></a>
							</div>
						</td>
					</tr>
					<?php }
                    } else { ?>
					<tr>
						<td colspan="6" class="px-4 py-8 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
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

<?php
    require_once 'includes/alert.php';
    require_once 'includes/tailwind_footer.php';
?>
