<?php
    require_once 'includes/tailwind_header.php';

    $supplierData = $this->Constant_model->getDataOneColumn('suppliers', 'id', $id);

    if (count($supplierData) == 0) {
        redirect(base_url());
    }

    $supplier_name = $supplierData[0]->name;
    $supplier_email = $supplierData[0]->email;
    $supplier_tel = $supplierData[0]->tel;
    $supplier_fax = $supplierData[0]->fax;
    $supplier_address = $supplierData[0]->address;
    $supplier_status = $supplierData[0]->status;
    $supplier_tax = $supplierData[0]->tax;
?>

<div class="w-full" x-data="supplierEdit()">
	<div class="mb-6">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $setting_site_name; ?></h1>
		<h2 class="mt-1 text-lg font-semibold uppercase text-gray-500"><?php echo $lang_edit_supplier; ?> : <?php echo $supplier_name; ?></h2>
	</div>

	<div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
		<?php if ($user_role == 1) { ?>
		<div class="mb-4 flex justify-end">
			<button type="button" @click="del()" class="rounded-md bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-500"><?php echo $this->lang->line('delete'); ?></button>
		</div>
		<?php } ?>

		<div class="space-y-4">
			<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_supplier_name; ?> <span class="text-red-500">*</span></label>
					<input type="text" x-model="name" maxlength="499" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_email; ?></label>
					<input type="email" x-model="email" maxlength="254" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
				</div>
			</div>
			<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_telephone; ?> <span class="text-red-500">*</span></label>
					<input type="text" x-model="tel" maxlength="499" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_fax; ?></label>
					<input type="text" x-model="fax" maxlength="254" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
				</div>
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_supplier_address; ?> <span class="text-red-500">*</span></label>
				<textarea x-model="address" rows="4" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none"></textarea>
			</div>
			<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_status; ?> <span class="text-red-500">*</span></label>
					<select x-model="status" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
						<option value="1"><?php echo $lang_active; ?></option>
						<option value="0"><?php echo $lang_inactive; ?></option>
					</select>
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_supplier_tax; ?></label>
					<input type="text" x-model="tax" maxlength="499" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
				</div>
			</div>
			<div class="flex items-center justify-between pt-2">
				<a href="<?=base_url()?>setting/suppliers" class="text-sm text-gray-500 hover:text-gray-700"><?php echo $lang_back; ?></a>
				<button type="button" @click="submit()" :disabled="saving" class="rounded-lg bg-accent px-5 py-2.5 text-sm font-medium text-white hover:bg-accent-dark disabled:opacity-50">
					<span x-show="!saving"><?php echo $lang_update; ?></span>
					<span x-show="saving">Saving…</span>
				</button>
			</div>
		</div>
	</div>
</div>

<script>
	function supplierEdit() {
		return {
			name: '<?php echo addslashes($supplier_name); ?>',
			email: '<?php echo addslashes($supplier_email); ?>',
			tel: '<?php echo addslashes($supplier_tel); ?>',
			fax: '<?php echo addslashes($supplier_fax); ?>',
			address: '<?php echo addslashes($supplier_address); ?>',
			status: '<?php echo $supplier_status; ?>',
			tax: '<?php echo addslashes($supplier_tax); ?>',
			saving: false,
			async submit() {
				if (!this.name.trim()) { Kyahi.alert('error', 'Please enter Supplier Name!'); return; }
				if (!this.tel.trim()) { Kyahi.alert('error', 'Please enter Supplier Telephone Number!'); return; }
				if (!this.address.trim()) { Kyahi.alert('error', 'Please enter Supplier Address!'); return; }
				this.saving = true;
				try {
					const res = await fetch('<?=base_url()?>setting/updateSupplier', {
						method: 'POST',
						body: new URLSearchParams({ id: '<?php echo $id; ?>', name: this.name, email: this.email, tel: this.tel, fax: this.fax, address: this.address, status: this.status, tax: this.tax }),
						headers: { 'X-Requested-With': 'XMLHttpRequest' }
					});
					const data = await res.json();
					if (data.success) {
						Kyahi.alert('success', data.message);
						setTimeout(function () { window.location.href = data.redirect || '<?=base_url()?>setting/suppliers'; }, 2000);
					} else {
						Kyahi.alert('error', data.message || Kyahi.msg('unknown'));
					}
				} catch (e) { Kyahi.netError(e); }
				this.saving = false;
			},
			async del() {
				if (!confirm('Delete this Supplier?')) return;
				try {
					const res = await fetch('<?=base_url()?>setting/deleteSupplier', {
						method: 'POST',
						body: new URLSearchParams({ supplier_id: '<?php echo $id; ?>', supplier_name: this.name }),
						headers: { 'X-Requested-With': 'XMLHttpRequest' }
					});
					const data = await res.json();
					if (data.success) {
						Kyahi.alert('success', data.message);
						setTimeout(function () { window.location.href = data.redirect || '<?=base_url()?>setting/suppliers'; }, 2000);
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
