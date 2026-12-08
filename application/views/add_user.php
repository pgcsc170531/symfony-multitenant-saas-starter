<?php
    require_once 'includes/tailwind_header.php';

    if ($user_role == 1) {
        $outletData = $this->Constant_model->getDataOneColumnSortColumn('outlets', 'status', '1', 'name', 'ASC');
    } else {
        $outletData = $this->Constant_model->getDataOneColumn('outlets', 'id', "$user_outlet");
    }
?>
<div class="w-full">
	<h1 class="mb-6 text-2xl font-semibold text-gray-900"><?php echo $lang_add_new_user; ?></h1>

	<?php require_once 'includes/alert.php'; ?>

	<div x-data="userForm()">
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
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_password; ?> <span class="text-red-500">*</span></label>
					<input type="password" x-model="password" required autocomplete="off"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_confirm_password; ?> <span class="text-red-500">*</span></label>
					<input type="password" x-model="conpassword" required autocomplete="off"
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
			</div>

			<div class="mt-6 flex items-center gap-3">
				<button type="submit" :disabled="loading"
					class="rounded-lg bg-accent px-5 py-2.5 text-sm font-medium text-white hover:bg-accent-dark disabled:opacity-60">
					<span x-show="!loading"><?php echo $lang_add; ?></span>
					<span x-show="loading"><?php echo $this->lang->line('please_wait'); ?></span>
				</button>
				<a href="<?=base_url()?>setting/users" class="rounded-lg border border-gray-300 px-5 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_back; ?></a>
			</div>
		</form>
	</div>
</div>

<script>
	function userForm() {
		return {
			fullname: '',
			email: '',
			password: '',
			conpassword: '',
			role: '',
			outlet: '',
			loading: false,
			get showOutlet() {
				return this.role !== '1';
			},
			async submit() {
				this.loading = true;
				try {
					const res = await Kyahi.postJSON('<?=base_url()?>setting/insertUser', {
						fullname: this.fullname,
						email: this.email,
						password: this.password,
						conpassword: this.conpassword,
						role: this.role,
						outlet: this.outlet
					});
					if (res.success) {
						Kyahi.alertAndGo('success', res.message, res.redirect || '<?=base_url()?>setting/users');
					} else {
						Kyahi.alert('error', res.message);
					}
				} catch (e) { Kyahi.netError(e); } finally {
					this.loading = false;
				}
			}
		};
	}
</script>

<?php
    require_once 'includes/tailwind_footer.php';
?>