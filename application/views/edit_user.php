<?php
    require_once 'includes/tailwind_header.php';

    $userDtaData = $this->Constant_model->getDataOneColumn('users', 'id', $id);

    if (count($userDtaData) == 0) {
        redirect(base_url());
    }

    $fullname = $userDtaData[0]->fullname;
    $email = $userDtaData[0]->email;
    $db_role_id = $userDtaData[0]->role_id;
    $db_outlet_id = $userDtaData[0]->outlet_id;
    $status = $userDtaData[0]->status;

    if ($user_role == 1) {
        $outletData = $this->Constant_model->getDataOneColumnSortColumn('outlets', 'status', '1', 'name', 'ASC');
    } else {
        $outletData = $this->Constant_model->getDataOneColumn('outlets', 'id', "$user_outlet");
    }
?>
<div class="w-full">
	<h1 class="mb-6 text-2xl font-semibold text-gray-900"><?php echo $lang_edit_user; ?> : <?php echo $fullname; ?></h1>

	<?php require_once 'includes/alert.php'; ?>

	<div x-data="userEditForm()">
		<form @submit.prevent="submit()" class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
			<div class="grid grid-cols-1 gap-4 md:grid-cols-2">
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_full_name; ?> <span class="text-red-500">*</span></label>
					<input type="text" x-model="fullname" autofocus required autocomplete="off"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_email; ?> <span class="text-red-500">*</span></label>
					<input type="email" x-model="email" required autocomplete="off"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_role; ?> <span class="text-red-500">*</span></label>
					<select x-model="role" required
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
						<option value=""><?php echo $lang_choose_role; ?></option>
						<?php foreach ($roles as $r) { ?>
						<option value="<?php echo $r->id; ?>"><?php echo $r->name; ?></option>
						<?php } ?>
					</select>
				</div>
				<div x-show="showOutlet">
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_outlets; ?> <span class="text-red-500">*</span></label>
					<select x-model="outlet" :required="showOutlet"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
						<option value=""><?php echo $lang_choose_outlet; ?></option>
						<?php foreach ($outletData as $o) { ?>
						<option value="<?php echo $o->id; ?>"><?php echo $o->name; ?></option>
						<?php } ?>
					</select>
				</div>
				<?php if ($user_role <= 2) { ?>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_status; ?> <span class="text-red-500">*</span></label>
					<select x-model="status" required
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
						<option value="1"><?php echo $lang_active; ?></option>
						<option value="0"><?php echo $lang_inactive; ?></option>
					</select>
				</div>
				<?php } ?>
			</div>

			<div class="mt-6 flex items-center gap-3">
				<button type="submit" :disabled="loading"
					class="rounded-lg bg-accent px-5 py-2.5 text-sm font-medium text-white hover:bg-accent-dark disabled:opacity-60">
					<span x-show="!loading"><?php echo $lang_update; ?></span>
					<span x-show="loading"><?php echo $this->lang->line('please_wait'); ?></span>
				</button>
				<a href="<?=base_url()?>setting/users" class="rounded-lg border border-gray-300 px-5 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_back; ?></a>
				<?php if ($user_role == 1) { ?>
				<button type="button" @click="remove()" class="ms-auto rounded-lg bg-red-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-red-700"><?php echo $lang_delete_user; ?></button>
				<?php } ?>
			</div>
		</form>
	</div>
</div>

<script>
	window.__u = <?php echo json_encode(array(
        'fullname' => $fullname,
        'email'    => $email,
        'role'     => (string) $db_role_id,
        'outlet'   => (string) $db_outlet_id,
        'status'   => (string) $status,
    )); ?>;

	function userEditForm() {
		return Object.assign({ loading: false }, window.__u, {
			get showOutlet() {
				return this.role !== '1';
			},
			async submit() {
				this.loading = true;
				try {
					const res = await Kyahi.postJSON('<?=base_url()?>setting/updateUser', {
						id: '<?php echo $id; ?>',
						fullname: this.fullname,
						email: this.email,
						role: this.role,
						outlet: this.outlet,
						status: this.status
					});
					if (res.success) {
						Kyahi.alertAndGo('success', res.message, res.redirect || '<?=base_url()?>setting/users');
					} else {
						Kyahi.alert('error', res.message);
					}
				} catch (e) { Kyahi.netError(e); } finally {
					this.loading = false;
				}
			},
			async remove() {
				if (!confirm('<?php echo $this->lang->line('delete_user'); ?> "' + this.fullname + '"?')) {
					return;
				}
				try {
					const res = await Kyahi.postJSON('<?=base_url()?>setting/deleteUser', { us_id: '<?php echo $id; ?>', us_name: this.fullname });
					if (res.success) {
						window.location.href = res.redirect || '<?=base_url()?>setting/users';
					} else {
						Kyahi.alert('error', res.message);
					}
				} catch (e) { Kyahi.netError(e); }
			}
		});
	}
</script>

<?php
    require_once 'includes/tailwind_footer.php';
?>