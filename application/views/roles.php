<?php
    require_once 'includes/tailwind_header.php';

    // Grouped operation matrix: one row per module, one column per action type,
    // plus the "special" operations (Receive Payment, Apply Discount, ...).
    $display_matrix = array();
    foreach ($permission_catalogue as $mkey => $mod) {
        $row = array(
            'key'     => $mkey,
            'label'   => $mod['label'],
            'view'    => array(),
            'add'     => array(),
            'edit'    => array(),
            'delete'  => array(),
            'special' => array(),
        );

        foreach ($mod['actions'] as $key => $meta) {
            $column = isset($row[$meta['action']]) ? $meta['action'] : 'special';

            // Generic column labels are translated; specials keep their own name.
            $label = in_array($column, array('view', 'add', 'edit', 'delete'), true)
                ? $this->lang->line('perm_' . $column)
                : $meta['label'];

            $row[$column][] = array('key' => $key, 'label' => $label);
        }

        $display_matrix[] = $row;
    }
?>
<div class="w-full" x-data="rolesPage()">
	<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
		<h1 class="text-2xl font-semibold text-gray-900"><?php echo $lang_roles; ?></h1>
		<button type="button" @click="openCreate()" class="rounded-lg bg-accent px-4 py-2 text-sm font-medium text-white hover:bg-accent-dark">+ <?php echo $lang_add_role; ?></button>
	</div>

	<?php require_once 'includes/alert.php'; ?>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_name; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_description; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_permissions; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_users_using_role; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_action; ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<template x-for="r in roles" :key="r.id">
						<tr>
							<td class="px-4 py-3 font-medium text-gray-900" x-text="r.name"></td>
							<td class="px-4 py-3 text-gray-600" x-text="r.description || '—'"></td>
							<td class="px-4 py-3 text-gray-600" x-text="r.permissions.length"></td>
							<td class="px-4 py-3 text-gray-600" x-text="r.user_count"></td>
							<td class="px-4 py-3">
								<div class="flex flex-wrap gap-2">
									<button type="button" @click="openEdit(r)" class="rounded bg-gray-100 px-3 py-1 text-xs text-gray-800 hover:bg-gray-200"><?php echo $lang_edit_role; ?></button>
									<button type="button" x-show="!r.is_system" @click="remove(r)" class="rounded bg-red-50 px-3 py-1 text-xs text-red-700 hover:bg-red-100"><?php echo $lang_delete_role; ?></button>
								</div>
							</td>
						</tr>
					</template>
				</tbody>
			</table>
		</div>
	</div>

	<!-- Role editor modal -->
	<div x-show="show" x-cloak class="fixed inset-0 z-[9999] flex items-center justify-center p-4">
		<div class="absolute inset-0 bg-black/40" @click="show = false"></div>
		<div class="relative max-h-[85vh] w-full max-w-2xl overflow-y-auto rounded-xl bg-white p-6 shadow-xl">
			<h2 class="mb-4 text-lg font-semibold text-gray-900" x-text="editingId ? '<?php echo $lang_edit_role; ?>' : '<?php echo $lang_add_role; ?>'"></h2>

			<div class="space-y-4">
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_name; ?> <span class="text-red-500">*</span></label>
					<input type="text" x-model="form.name"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_description; ?></label>
					<input type="text" x-model="form.description"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_permission_matrix; ?></label>
					<p class="mb-2 text-xs text-gray-500"><?php echo $lang_permission_matrix_hint; ?></p>
					<div class="overflow-x-auto rounded-lg border border-gray-200">
						<table class="min-w-full divide-y divide-gray-200 text-sm">
							<thead class="sticky top-0 bg-gray-50 text-left">
								<tr>
									<th class="px-3 py-2 font-medium text-gray-600"><?php echo $lang_name; ?></th>
									<th class="px-3 py-2 text-center font-medium text-gray-600"><?php echo $lang_perm_view; ?></th>
									<th class="px-3 py-2 text-center font-medium text-gray-600"><?php echo $lang_perm_add; ?></th>
									<th class="px-3 py-2 text-center font-medium text-gray-600"><?php echo $lang_perm_edit; ?></th>
									<th class="px-3 py-2 text-center font-medium text-gray-600"><?php echo $lang_perm_delete; ?></th>
									<th class="px-3 py-2 font-medium text-gray-600"><?php echo $lang_perm_special; ?></th>
								</tr>
							</thead>
							<tbody class="divide-y divide-gray-100">
								<template x-for="row in matrix" :key="row.key">
									<tr>
										<td class="px-3 py-2 align-top font-medium text-gray-800" x-text="row.label"></td>
										<template x-for="col in ['view','add','edit','delete']" :key="row.key + '-' + col">
											<td class="px-3 py-2 align-top text-center">
												<template x-for="a in row[col]" :key="a.key">
													<label class="inline-flex items-center" :title="a.label">
														<input type="checkbox" :value="a.key" x-model="form.permissions" class="rounded border-gray-300 text-gray-900 focus:ring-gray-400" />
													</label>
												</template>
												<span x-show="row[col].length === 0" class="text-gray-300">&mdash;</span>
											</td>
										</template>
										<td class="px-3 py-2 align-top">
											<template x-for="a in row.special" :key="a.key">
												<label class="me-3 inline-flex items-center gap-1 text-xs text-gray-700">
													<input type="checkbox" :value="a.key" x-model="form.permissions" class="rounded border-gray-300 text-gray-900 focus:ring-gray-400" />
													<span x-text="a.label"></span>
												</label>
											</template>
											<span x-show="row.special.length === 0" class="text-gray-300">&mdash;</span>
										</td>
									</tr>
								</template>
							</tbody>
						</table>
					</div>
				</div>
				<div class="flex justify-end gap-3">
					<button type="button" @click="show = false" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_cancel; ?></button>
					<button type="button" @click="save()" :disabled="saving" class="rounded-lg bg-accent px-4 py-2 text-sm font-medium text-white hover:bg-accent-dark disabled:opacity-60">
						<span x-show="!saving"><?php echo $lang_save; ?></span>
						<span x-show="saving"><?php echo $this->lang->line('please_wait'); ?></span>
					</button>
				</div>
			</div>
		</div>
	</div>
</div>

<script>
	window.__rolesData = {
		roles: <?php echo json_encode(array_map(function ($r) use ($user_counts) {
            return array(
                'id'          => (int) $r->id,
                'name'        => $r->name,
                'description' => $r->description,
                'is_system'   => (int) $r->is_system,
                'permissions' => $r->permissions,
                'user_count'  => isset($user_counts[(string) $r->id]) ? (int) $user_counts[(string) $r->id] : 0,
            );
        }, $roles)); ?>,
		permissionList: <?php echo json_encode($permission_list); ?>,
		matrix: <?php echo json_encode($display_matrix); ?>
	};

	function rolesPage() {
		return {
			roles: window.__rolesData.roles,
			permissionList: window.__rolesData.permissionList,
			matrix: window.__rolesData.matrix,
			show: false,
			editingId: null,
			saving: false,
			form: { name: '', description: '', permissions: [] },

			openCreate() {
				this.editingId = null;
				this.form = { name: '', description: '', permissions: [] };
				this.show = true;
			},
			openEdit(r) {
				this.editingId = r.id;
				this.form = { name: r.name, description: r.description || '', permissions: (r.permissions || []).slice() };
				this.show = true;
			},
			async save() {
				this.saving = true;
				try {
					const res = await Kyahi.postJSON('<?=base_url()?>setting/save_role', {
						id: this.editingId,
						name: this.form.name,
						description: this.form.description,
						permissions: this.form.permissions
					});
					if (res.success) {
						window.location.href = res.redirect || '<?=base_url()?>setting/roles';
					} else {
						Kyahi.alert('error', res.message);
					}
				} catch (e) { Kyahi.netError(e); } finally {
					this.saving = false;
				}
			},
			async remove(r) {
				if (!confirm('<?php echo $this->lang->line('delete_role'); ?> "' + r.name + '"?')) {
					return;
				}
				try {
					const res = await Kyahi.postJSON('<?=base_url()?>setting/delete_role', { id: r.id });
					if (res.success) {
						window.location.href = res.redirect || '<?=base_url()?>setting/roles';
					} else {
						Kyahi.alert('error', res.message);
					}
				} catch (e) { Kyahi.netError(e); }
			}
		};
	}
</script>

<?php
    require_once 'includes/tailwind_footer.php';
?>
