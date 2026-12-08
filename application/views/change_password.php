<?php
    require_once 'includes/tailwind_header.php';

    $userDtaData = $this->Constant_model->getDataOneColumn('users', 'id', $id);
    $fullname = (count($userDtaData) > 0) ? $userDtaData[0]->fullname : '';
?>

<div class="mx-auto w-full max-w-xl" x-data="cpForm()">
	<div class="mb-6 text-center">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $setting_site_name; ?></h1>
		<h2 class="mt-1 text-lg font-semibold uppercase text-gray-500"><?php echo $lang_change_password; ?> : <?php echo $fullname; ?></h2>
	</div>

	<div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
		<div class="space-y-4">
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_new_password; ?> <span class="text-red-500">*</span></label>
				<input type="password" x-model="pass" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_confirm_password; ?> <span class="text-red-500">*</span></label>
				<input type="password" x-model="conpass" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<div class="flex items-center justify-between pt-2">
				<a href="<?=base_url()?>setting/users" class="text-sm text-gray-500 hover:text-gray-700"><?php echo $lang_back; ?></a>
				<button type="button" @click="submit()" :disabled="saving" class="rounded-lg bg-accent px-5 py-2.5 text-sm font-medium text-white hover:bg-accent-dark disabled:opacity-50">
					<span x-show="!saving"><?php echo $lang_update; ?></span>
					<span x-show="saving">Saving…</span>
				</button>
			</div>
		</div>
	</div>
</div>

<script>
	function cpForm() {
		return {
			pass: '',
			conpass: '',
			saving: false,
			async submit() {
				this.saving = true;
				try {
					const res = await fetch('<?=base_url()?>setting/updatePassword', {
						method: 'POST',
						body: new URLSearchParams({ id: '<?php echo $id; ?>', pass: this.pass, conpass: this.conpass }),
						headers: { 'X-Requested-With': 'XMLHttpRequest' }
					});
					const data = await res.json();
					if (data.success) {
						Kyahi.alert('success', data.message);
						setTimeout(function () { window.location.href = data.redirect || '<?=base_url()?>setting/users'; }, 2000);
					} else {
						Kyahi.alert('error', data.message || Kyahi.msg('unknown'));
					}
				} catch (e) { Kyahi.netError(e); }
				this.saving = false;
			}
		};
	}
</script>

<?php
    require_once 'includes/alert.php';
    require_once 'includes/tailwind_footer.php';
?>