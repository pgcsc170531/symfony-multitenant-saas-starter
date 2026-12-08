<?php
    require_once 'includes/tailwind_header.php';
    require_once 'includes/alert.php';
?>

<div class="w-full" x-data="invProduct()">
	<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
		<h1 class="text-2xl font-semibold text-gray-900"><?php echo $lang_inventory_for_product; ?> : <?php echo $pcode; ?></h1>
		<a href="<?=base_url()?>inventory/view" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_back; ?></a>
	</div>

	<div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
		<h2 class="mb-4 text-lg font-semibold text-gray-900"><?php echo $lang_inventory_by_outlet; ?></h2>
		<div class="overflow-hidden rounded-lg border border-gray-200">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_outlets; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_current_inventory_qty; ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<?php
                        $outletData = $this->Constant_model->getDataOneColumnSortColumn('outlets', 'status', '1', 'name', 'ASC');
                        foreach ($outletData as $o) {
                            $invQty = 0;
                            // Sum of this outlet's rows — `inventory` is not unique
                            // on (product_code, outlet_id).
                            $invQtyData = $this->Constant_model->getDataTwoColumn('inventory', 'product_code', $pcode, 'outlet_id', $o->id);
                            foreach ($invQtyData as $invRow) {
                                $invQty += (float) $invRow->qty;
                            } ?>
					<tr>
						<td class="px-4 py-3 text-gray-900"><?php echo $o->name; ?></td>
						<td class="px-4 py-3 text-gray-600"><?php echo $invQty; ?></td>
					</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
	</div>

	<?php if ($user_role < 3) { ?>
	<form x-ref="invForm" action="<?=base_url()?>inventory/updateInventoryQty" method="post" @submit.prevent="submit()" class="space-y-4">
		<input type="hidden" name="pcode" value="<?php echo $pcode; ?>" />
		<div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
			<h2 class="mb-4 text-lg font-semibold text-gray-900"><?php echo $lang_update_inventory_by_outlet; ?></h2>
			<div class="space-y-3">
				<?php
                    if ($user_role == 1) {
                        $outletData = $this->Constant_model->getDataOneColumnSortColumn('outlets', 'status', '1', 'name', 'ASC');
                    } else {
                        $outletData = $this->Constant_model->getDataOneColumn('outlets', 'id', "$user_outlet");
                    }
                    foreach ($outletData as $o) { ?>
				<div class="flex items-center gap-4">
					<div class="w-64 text-sm font-medium text-gray-700"><?php echo $o->name; ?></div>
					<input type="number" step="0.01" name="qty_<?php echo $o->id; ?>" value="0"
						class="w-40 rounded-lg border border-gray-300 px-3 py-1.5 text-sm focus:border-gray-500 focus:outline-none" />
				</div>
				<?php } ?>
			</div>

			<div class="mt-5 flex justify-end">
				<button type="submit" :disabled="loading" class="rounded-lg bg-accent px-5 py-2.5 text-sm font-medium text-white hover:bg-accent-dark disabled:opacity-60">
					<span x-show="!loading"><?php echo $lang_update; ?></span>
					<span x-show="loading"><?php echo $this->lang->line('please_wait'); ?></span>
				</button>
			</div>
		</div>
	</form>
	<?php } ?>
</div>

<script>
	function invProduct() {
		return {
			loading: false,
			async submit() {
				if (!confirm('Do you want to update Inventory?')) { return; }
				this.loading = true;
				const form = this.$refs.invForm;
				const fd = new URLSearchParams(new FormData(form));
				try {
					const res = await fetch(form.action, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
					const data = await res.json();
					if (data.success) {
						Kyahi.alert('success', data.message);
						setTimeout(function () { window.location.href = data.redirect || '<?=base_url()?>inventory/view'; }, 2000);
					} else {
						Kyahi.alert('error', data.message);
					}
				} catch (e) { Kyahi.netError(e); }
				this.loading = false;
			}
		};
	}
</script>

<?php
    require_once 'includes/tailwind_footer.php';
?>
