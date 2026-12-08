<?php
    require_once 'includes/tailwind_header.php';

    $outletData = $this->Constant_model->getDataOneColumn('outlets', 'id', "$id");

    if (count($outletData) == 0) {
        redirect(base_url());
    }

    $outlet_name = $outletData[0]->name;
    $outlet_address = $outletData[0]->address;
    $outlet_contact = $outletData[0]->contact_number;
    $outlet_footer = $outletData[0]->receipt_footer;
?>

<div class="w-full" x-data="outletEdit()">
	<div class="mb-6">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $setting_site_name; ?></h1>
		<h2 class="mt-1 text-lg font-semibold uppercase text-gray-500"><?php echo $lang_edit_outlet; ?> : <?php echo $outlet_name; ?></h2>
	</div>

	<div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
		<?php if ($user_role == 1) { ?>
		<div class="mb-4 flex justify-end">
			<button type="button" @click="del()" class="rounded-md bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-500"><?php echo $lang_delete_outlet; ?></button>
		</div>
		<?php } ?>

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
					<span x-show="!saving"><?php echo $lang_update; ?></span>
					<span x-show="saving">Saving…</span>
				</button>
			</div>
		</div>
	</div>
</div>

<script>
	function outletEdit() {
		return {
			name: '<?php echo addslashes($outlet_name); ?>',
			contact: '<?php echo addslashes($outlet_contact); ?>',
			address: '<?php echo addslashes($outlet_address); ?>',
			footer: '<?php echo addslashes($outlet_footer); ?>',
			saving: false,
			async submit() {
				if (!this.name.trim()) { Kyahi.alert('error', 'Please enter your Outlet Name!'); return; }
				if (!this.address.trim()) { Kyahi.alert('error', 'Please enter your Outlet Address!'); return; }
				if (!this.contact.trim()) { Kyahi.alert('error', 'Please enter your Outlet Contact!'); return; }
				this.saving = true;
				try {
					const res = await fetch('<?=base_url()?>setting/updateOutlet', {
						method: 'POST',
						body: new URLSearchParams({ id: '<?php echo $id; ?>', outlet_name: this.name, outlet_address: this.address, outlet_contact: this.contact, receipt_footer: this.footer }),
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
			},
			async del() {
				if (!confirm('Delete this Outlet?')) return;
				try {
					const res = await fetch('<?=base_url()?>setting/deleteOutlet', {
						method: 'POST',
						body: new URLSearchParams({ outlet_id: '<?php echo $id; ?>', outlet_name: this.name }),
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