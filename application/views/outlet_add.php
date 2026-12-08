<?php
    require_once 'includes/tailwind_header.php';
?>

<div class="w-full" x-data="outletAdd()">
	<div class="mb-6">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $setting_site_name; ?></h1>
		<h2 class="mt-1 text-lg font-semibold uppercase text-gray-500"><?php echo $lang_add_new_outlet; ?></h2>
	</div>

	<div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
		<div class="space-y-4">
			<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_outlet_name; ?> <span class="text-red-500">*</span></label>
					<input type="text" x-model="name" maxlength="499" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_contact_number; ?> <span class="text-red-500">*</span></label>
					<input type="text" x-model="contact" maxlength="30" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
				</div>
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_address; ?> <span class="text-red-500">*</span></label>
				<textarea x-model="address" rows="4" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none"></textarea>
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_receipt_footer; ?></label>
				<textarea x-model="footer" rows="3" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none"></textarea>
			</div>
			<div class="flex items-center justify-between pt-2">
				<a href="<?=base_url()?>setting/outlets" class="text-sm text-gray-500 hover:text-gray-700"><?php echo $lang_back; ?></a>
				<button type="button" @click="submit()" :disabled="saving" class="rounded-lg bg-accent px-5 py-2.5 text-sm font-medium text-white hover:bg-accent-dark disabled:opacity-50">
					<span x-show="!saving"><?php echo $lang_add; ?></span>
					<span x-show="saving">Saving…</span>
				</button>
			</div>
		</div>
	</div>
</div>

<script>
	function outletAdd() {
		return {
			name: '',
			contact: '',
			address: '',
			footer: '',
			saving: false,
			async submit() {
				if (!this.name.trim()) { Kyahi.alert('error', 'Please enter your Outlet Name!'); return; }
				if (!this.address.trim()) { Kyahi.alert('error', 'Please enter your Outlet Address!'); return; }
				if (!this.contact.trim()) { Kyahi.alert('error', 'Please enter your Outlet Contact!'); return; }
				this.saving = true;
				try {
					const res = await fetch('<?=base_url()?>setting/insertOutlet', {
						method: 'POST',
						body: new URLSearchParams({ outlet_name: this.name, outlet_address: this.address, outlet_contact: this.contact, receipt_footer: this.footer }),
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
				this.saving = false;
			}
		};
	}
</script>

<?php
    require_once 'includes/alert.php';
    require_once 'includes/tailwind_footer.php';
?>