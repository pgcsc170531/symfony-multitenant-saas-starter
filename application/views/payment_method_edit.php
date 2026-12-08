<?php
    require_once 'includes/tailwind_header.php';

    $payDtaData = $this->Constant_model->getDataOneColumn('payment_method', 'id', $id);

    if (count($payDtaData) == 0) {
        redirect(base_url());
    }
    $payment_name = $payDtaData[0]->name;
    $payment_status = $payDtaData[0]->status;
?>

<div class="w-full" x-data="pmEdit()">
	<div class="mb-6">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $setting_site_name; ?></h1>
		<h2 class="mt-1 text-lg font-semibold uppercase text-gray-500"><?php echo $lang_edit_payment_method; ?> : <?php echo $payment_name; ?></h2>
	</div>

	<div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
		<?php if ($user_role == 1) { ?>
		<div class="mb-4 flex justify-end">
			<button type="button" @click="del()" class="rounded-md bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-500"><?php echo $lang_delete_payment_method; ?></button>
		</div>
		<?php } ?>

		<div class="space-y-4">
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_payment_method_name; ?> <span class="text-red-500">*</span></label>
				<input type="text" x-model="name" maxlength="99" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_status; ?> <span class="text-red-500">*</span></label>
				<select x-model="status" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
					<option value="0"><?php echo $lang_inactive; ?></option>
					<option value="1"><?php echo $lang_active; ?></option>
				</select>
			</div>
			<div class="flex items-center justify-between pt-2">
				<a href="<?=base_url()?>setting/payment_methods" class="text-sm text-gray-500 hover:text-gray-700"><?php echo $lang_back; ?></a>
				<button type="button" @click="submit()" :disabled="saving" class="rounded-lg bg-accent px-5 py-2.5 text-sm font-medium text-white hover:bg-accent-dark disabled:opacity-50">
					<span x-show="!saving"><?php echo $lang_update; ?></span>
					<span x-show="saving">Saving…</span>
				</button>
			</div>
		</div>
	</div>
</div>

<script>
	function pmEdit() {
		return {
			name: '<?php echo addslashes($payment_name); ?>',
			status: '<?php echo $payment_status; ?>',
			saving: false,
			async submit() {
				if (!this.name.trim()) { Kyahi.alert('error', 'Please enter Payment Method!'); return; }
				this.saving = true;
				try {
					const res = await fetch('<?=base_url()?>setting/updatePaymentMethod', {
						method: 'POST',
						body: new URLSearchParams({ id: '<?php echo $id; ?>', name: this.name, status: this.status }),
						headers: { 'X-Requested-With': 'XMLHttpRequest' }
					});
					const data = await res.json();
					if (data.success) {
						Kyahi.alert('success', data.message);
						setTimeout(function () { window.location.href = data.redirect || '<?=base_url()?>setting/payment_methods'; }, 2000);
					} else {
						Kyahi.alert('error', data.message || Kyahi.msg('unknown'));
					}
				} catch (e) { Kyahi.netError(e); }
				this.saving = false;
			},
			async del() {
				if (!confirm('Delete this Payment Method?')) return;
				try {
					const res = await fetch('<?=base_url()?>setting/deletePaymentMethod', {
						method: 'POST',
						body: new URLSearchParams({ pay_id: '<?php echo $id; ?>', pay_name: this.name }),
						headers: { 'X-Requested-With': 'XMLHttpRequest' }
					});
					const data = await res.json();
					if (data.success) {
						Kyahi.alert('success', data.message);
						setTimeout(function () { window.location.href = data.redirect || '<?=base_url()?>setting/payment_methods'; }, 2000);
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