<?php
    require_once 'includes/tailwind_header.php';

    $custDtaData = $this->Constant_model->getDataOneColumn('customers', 'id', $cust_id);

    if (count($custDtaData) == 0) {
        redirect(base_url());
    }

    $fullname = $custDtaData[0]->fullname;
    $email = $custDtaData[0]->email;
    $mobile = $custDtaData[0]->mobile;
?>
<div class="w-full">
	<h1 class="mb-6 text-2xl font-semibold text-gray-900"><?php echo $lang_edit_customer; ?> : <?php echo $fullname; ?></h1>

	<?php require_once 'includes/alert.php'; ?>

	<div x-data="customerEditForm()">
		<form @submit.prevent="submit()" class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
			<div class="grid grid-cols-1 gap-4 md:grid-cols-2">
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('full_name'); ?> <span class="text-red-500">*</span></label>
					<input type="text" x-model="fullname" required autofocus autocomplete="off"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('email'); ?></label>
					<input type="email" x-model="email" required autocomplete="off"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $this->lang->line('mobile'); ?></label>
					<input type="text" x-model="mobile" autocomplete="off"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
				</div>
			</div>

			<div class="mt-6 flex items-center gap-3">
				<button type="submit" :disabled="loading"
					class="rounded-lg bg-accent px-5 py-2.5 text-sm font-medium text-white hover:bg-accent-dark disabled:opacity-60">
					<span x-show="!loading"><?php echo $this->lang->line('update'); ?></span>
					<span x-show="loading"><?php echo $this->lang->line('please_wait'); ?></span>
				</button>
				<a href="<?=base_url()?>customers/view" class="rounded-lg border border-gray-300 px-5 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $this->lang->line('back'); ?></a>
			</div>
		</form>
	</div>
</div>

<script>
	window.__cust = <?php echo json_encode(array('fullname' => $fullname, 'email' => $email, 'mobile' => $mobile)); ?>;

	function customerEditForm() {
		return Object.assign({ loading: false }, window.__cust, {
			async submit() {
				this.loading = true;
				try {
					const res = await Kyahi.postJSON('<?=base_url()?>customers/updateCustomer', {
						cust_id: '<?php echo $cust_id; ?>',
						fullname: this.fullname,
						email: this.email,
						mobile: this.mobile
					});
					if (res.success) {
						Kyahi.alertAndGo('success', res.message, res.redirect || '<?=base_url()?>customers/view');
					} else {
						Kyahi.alert('error', res.message);
					}
				} catch (e) { Kyahi.netError(e); } finally {
					this.loading = false;
				}
			}
		});
	}
</script>

<?php
    require_once 'includes/tailwind_footer.php';
?>