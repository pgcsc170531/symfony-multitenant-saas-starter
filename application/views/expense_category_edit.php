<?php
    require_once 'includes/tailwind_header.php';

    $expData = $this->Constant_model->getDataOneColumn('expense_categories', 'id', $id);

    if (count($expData) == 0) {
        redirect(base_url());
    }

    $exp_name = $expData[0]->name;
    $status = $expData[0]->status;
    $exp_kind = isset($expData[0]->kind) ? $expData[0]->kind : 'overhead';
    if ($exp_kind === '' || $exp_kind === null) { $exp_kind = 'overhead'; }
?>

<div class="w-full" x-data="expCatEdit()">
	<div class="mb-6">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $lang_edit_expenses_category; ?> : <?php echo $exp_name; ?></h1>
	</div>

	<div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
		<div class="space-y-4">
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_expenses_category_name; ?> <span class="text-red-500">*</span></label>
				<input type="text" x-model="name" maxlength="499" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_status; ?> <span class="text-red-500">*</span></label>
				<select x-model="status" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
					<option value="1"><?php echo $lang_active; ?></option>
					<option value="0"><?php echo $lang_inactive; ?></option>
				</select>
			</div>
			<?php if ($restaurant_on && $can_kind) { ?>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_kind; ?></label>
				<select x-model="kind" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
					<option value="overhead"><?php echo $lang_kind_overhead; ?></option>
					<option value="running"><?php echo $lang_kind_running; ?></option>
				</select>
				<p class="mt-1 text-xs text-gray-500"><?php echo $lang_kind_hint; ?></p>
			</div>
			<?php } ?>
			<div class="flex items-center justify-between pt-2">
				<a href="<?=base_url()?>expenses/expense_category" class="text-sm text-gray-500 hover:text-gray-700"><?php echo $lang_back; ?></a>
				<button type="button" @click="submit()" :disabled="saving" class="rounded-lg bg-accent px-5 py-2.5 text-sm font-medium text-white hover:bg-accent-dark disabled:opacity-50">
					<span x-show="!saving"><?php echo $lang_update; ?></span>
					<span x-show="saving">Saving…</span>
				</button>
			</div>
		</div>
	</div>
</div>

<script>
	function expCatEdit() {
		return {
			name: '<?php echo addslashes($exp_name); ?>',
			status: '<?php echo $status; ?>',
			kind: '<?php echo $exp_kind; ?>',
			saving: false,
			async submit() {
				if (!this.name.trim()) { Kyahi.alert('error', 'Please enter Expense Category Name!'); return; }
				this.saving = true;
				try {
					const res = await fetch('<?=base_url()?>expenses/updateExpenseCategory', {
						method: 'POST',
						body: new URLSearchParams({ id: '<?php echo $id; ?>', name: this.name, status: this.status, kind: this.kind }),
						headers: { 'X-Requested-With': 'XMLHttpRequest' }
					});
					const data = await res.json();
					if (data.success) {
						Kyahi.alert('success', data.message);
						setTimeout(function () { window.location.href = data.redirect || '<?=base_url()?>expenses/expense_category'; }, 2000);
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