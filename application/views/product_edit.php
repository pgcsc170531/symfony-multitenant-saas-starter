<?php
    require_once 'includes/tailwind_header.php';
    require_once 'includes/alert.php';

    $prodData = $this->Constant_model->getDataOneColumn('products', 'id', $id);

    if (count($prodData) == 0) {
        redirect(base_url());
    }

    $code = $prodData[0]->code;
    $name = $prodData[0]->name;
    $category = $prodData[0]->category;
    $cost = $prodData[0]->purchase_price;
    $price = $prodData[0]->retail_price;
    $wholesale = isset($prodData[0]->wholesale_price) ? $prodData[0]->wholesale_price : '';
    $percentage = isset($prodData[0]->percentage) ? $prodData[0]->percentage : '';
    $thumbnail = $prodData[0]->thumbnail;
    $status = $prodData[0]->status;
    $exp_date = $prodData[0]->exp_date;

    $lang_wholesale = $this->lang->line('wholesale_price');
    $lang_percentage = $this->lang->line('percentage');
    $lang_exp_date  = $this->lang->line('exp_date');
    $lang_quantity  = $this->lang->line('quantity');
    $lang_adjust_qty = $this->lang->line('adjust_qty');
    $lang_current    = $this->lang->line('current');
?>
<div class="w-full" x-data="{ purchase: '<?php echo $cost; ?>', percentage: '<?php echo $percentage; ?>', retail: '<?php echo $price; ?>', loading: false, showPercentage: <?php echo ($show_percentage) ? 'true' : 'false'; ?>, roundToTen: <?php echo ($price_model === 'purchase_retail') ? 'true' : 'false'; ?>, calcRetail() { if (!this.showPercentage) { return; } const p = parseFloat(this.purchase); const pct = parseFloat(this.percentage) || 0; if (!isNaN(p)) { const raw = p * (1 + pct / 100); this.retail = this.roundToTen ? (Math.round(raw / 10) * 10).toFixed(2) : raw.toFixed(2); } }, async submit() { this.loading = true; const form = this.$refs.productForm; const fd = new URLSearchParams(new FormData(form)); try { const res = await fetch(form.action, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } }); const data = await res.json(); if (data.success) { Kyahi.alert('success', data.message); setTimeout(function () { window.location.href = '<?=base_url()?>products/list_products'; }, 2000); } else { Kyahi.alert('error', data.message); } } catch (e) { Kyahi.netError(e); } this.loading = false; } }">
	<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
		<h1 class="text-2xl font-semibold text-gray-900"><?php echo $lang_edit_product; ?> : <?php echo $code; ?></h1>
		<a href="<?=base_url()?>products/list_products" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_back; ?></a>
	</div>

	<form x-ref="productForm" action="<?=base_url()?>products/updateProduct" method="post" enctype="multipart/form-data" @submit.prevent="submit()" class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
		<input type="hidden" name="id" value="<?php echo $id; ?>" />
		<div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_product_code; ?> <span class="text-red-600">*</span></label>
				<input type="text" name="code" readonly required maxlength="250" value="<?php echo $code; ?>" class="w-full rounded-lg border border-gray-300 bg-gray-100 px-3 py-2 text-sm focus:outline-none" />
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_product_name; ?> <span class="text-red-600">*</span></label>
				<input type="text" name="name" required maxlength="250" value="<?php echo $name; ?>" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_product_category; ?> <span class="text-red-600">*</span></label>
				<select name="category" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
					<option value=""><?php echo $lang_select_product_category; ?></option>
					<?php
						$catData = $this->Constant_model->getDataOneColumn('category', 'status', '1');
						foreach ($catData as $cd) {
					?>
					<option value="<?php echo $cd->id; ?>" <?php if ($category == $cd->id) { echo 'selected="selected"'; } ?>><?php echo $cd->name; ?></option>
					<?php } ?>
				</select>
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_purchase_price; ?> (<?php echo $lang_cost; ?>) <span class="text-red-600">*</span></label>
				<input type="text" name="purchase" x-model="purchase" required maxlength="250" value="<?php echo $cost; ?>" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<?php if ($show_percentage) { ?>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_percentage; ?> (%)</label>
				<input type="text" name="percentage" x-model="percentage" @input="calcRetail()" maxlength="10" value="<?php echo $percentage; ?>" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<?php } ?>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_retail_price; ?> (<?php echo $lang_price; ?>) <span class="text-red-600">*</span></label>
				<input type="text" name="retail" x-model="retail" required maxlength="250" value="<?php echo $price; ?>" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<?php if ($show_wholesale) { ?>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_wholesale; ?></label>
				<input type="text" name="wholesale" maxlength="250" value="<?php echo $wholesale; ?>" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<?php } ?>
			<?php if ($show_expiry) { ?>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_exp_date; ?></label>
				<input type="date" name="exp_date" value="<?php echo $exp_date; ?>" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<?php } ?>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_status; ?> <span class="text-red-600">*</span></label>
				<select name="status" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
					<option value="1" <?php if ($status == '1') { echo 'selected="selected"'; } ?>><?php echo $lang_active; ?></option>
					<option value="0" <?php if ($status == '0') { echo 'selected="selected"'; } ?>><?php echo $lang_inactive; ?></option>
				</select>
			</div>
		</div>

		<div>
			<label class="mb-2 block text-sm font-semibold text-gray-700"><?php echo $lang_adjust_qty; ?></label>
			<div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
				<?php foreach ($outlets as $outlet) {
					$outlet_id = $outlet->id;
					$outlet_qty = 0;
					$invQtyData = $this->Constant_model->getDataTwoColumn('inventory', 'product_code', $code, 'outlet_id', $outlet_id);
					// Sum of the rows: duplicates are legal, so never show row [0].
					foreach ($invQtyData as $invRow) { $outlet_qty += (float) $invRow->qty; }
				?>
				<div>
					<label class="mb-1 block text-xs text-gray-500"><?php echo $outlet->name; ?> (<?php echo $lang_current; ?>: <?php echo $outlet_qty; ?>)</label>
					<input type="number" step="0.01" name="qty[<?php echo $outlet_id; ?>]" value="0" placeholder="0" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
				</div>
				<?php } ?>
			</div>
		</div>

		<?php if ($thumbnail != 'no_image.jpg') { ?>
		<div class="flex items-center gap-3">
			<span class="text-sm text-gray-500"><?php echo $lang_image; ?></span>
			<img src="<?=base_url()?>assets/upload/products/xsmall/<?php echo $code; ?>/<?php echo $thumbnail; ?>" class="h-16 w-16 rounded-lg border border-gray-200 object-cover" />
		</div>
		<?php } ?>

		<div class="flex justify-end gap-2">
			<?php if ($user_role < 3) { ?>
			<button type="submit" form="delete-product-form" class="rounded-lg bg-red-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-red-500"><?php echo $lang_delete_product; ?></button>
			<?php } ?>
			<button type="submit" :disabled="loading" class="rounded-lg bg-accent px-5 py-2.5 text-sm font-medium text-white hover:bg-accent-dark disabled:opacity-60">
				<span x-show="!loading"><?php echo $lang_update; ?></span>
				<span x-show="loading"><?php echo $this->lang->line('please_wait'); ?></span>
			</button>
		</div>
	</form>

	<?php if ($user_role < 3) { ?>
	<form id="delete-product-form" action="<?=base_url()?>products/deleteProduct" method="post" onsubmit="return confirm('<?php echo $lang_delete_product; ?>?')" class="hidden">
		<input type="hidden" name="prod_id" value="<?php echo $id; ?>" />
		<input type="hidden" name="prod_name" value="<?php echo $name; ?>" />
	</form>
	<?php } ?>

	<div class="mt-5 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
		<h2 class="mb-4 text-base font-semibold text-gray-900"><?php echo $lang_inventory_by_outlet; ?></h2>
		<div class="overflow-hidden rounded-lg border border-gray-200">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_outlets; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_inventory_count; ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<?php
						if ($user_role < 5) {
							$outletData = $this->Constant_model->getDataOneColumnSortColumn('outlets', 'status', '1', 'name', 'ASC');
						} else {
							$outletData = $this->Constant_model->getDataOneColumn('outlets', 'id', "$user_outlet");
						}
						foreach ($outletData as $outlet) {
							$outlet_id = $outlet->id;
							$outlet_name = $outlet->name;
							$invQty = 0;
							$invQtyData = $this->Constant_model->getDataTwoColumn('inventory', 'product_code', $code, 'outlet_id', $outlet_id);
							if (count($invQtyData) > 0) {
								$invQty = $invQtyData[0]->qty;
							}
					?>
					<tr>
						<td class="px-4 py-3 text-gray-900"><?php echo $outlet_name; ?></td>
						<td class="px-4 py-3 text-gray-600"><?php echo $invQty; ?></td>
					</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
	</div>
</div>

<?php
    require_once 'includes/tailwind_footer.php';
?>
