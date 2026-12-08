<?php
    require_once 'includes/tailwind_header.php';
    require_once 'includes/alert.php';

    $lang_qty         = $this->lang->line('qty');
    $lang_wholesale   = $this->lang->line('wholesale_price');
    $lang_exp_date    = $this->lang->line('exp_date');
    $lang_percentage  = $this->lang->line('percentage');
    $lang_quantity_per_outlet = $this->lang->line('quantity');
?>
<div class="w-full" x-data="{ purchase: '', percentage: '', retail: '', loading: false, showPercentage: <?php echo ($show_percentage) ? 'true' : 'false'; ?>, roundToTen: <?php echo ($price_model === 'purchase_retail') ? 'true' : 'false'; ?>, calcRetail() { if (!this.showPercentage) { return; } const p = parseFloat(this.purchase); const pct = parseFloat(this.percentage) || 0; if (!isNaN(p)) { const raw = p * (1 + pct / 100); this.retail = this.roundToTen ? (Math.round(raw / 10) * 10).toFixed(2) : raw.toFixed(2); } }, async submit() { this.loading = true; const form = this.$refs.productForm; const fd = new URLSearchParams(new FormData(form)); try { const res = await fetch(form.action, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } }); const data = await res.json(); if (data.success) { Kyahi.alertAndGo('success', data.message, data.redirect || '<?=base_url()?>products/addproduct'); } else { Kyahi.alert('error', data.message); } } catch (e) { Kyahi.netError(e); } this.loading = false; } }">
	<div class="mb-6">
		<h1 class="text-2xl font-semibold text-gray-900"><?php echo $lang_add_product; ?></h1>
	</div>

	<form x-ref="productForm" action="<?=base_url()?>products/insertProduct" method="post" @submit.prevent="submit()" class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
		<div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_product_name; ?> <span class="text-red-600">*</span></label>
				<input type="text" name="name" required maxlength="250" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" autofocus />
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_product_category; ?> <span class="text-red-600">*</span></label>
				<select name="category" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
					<option value=""><?php echo $lang_select_product_category; ?></option>
					<?php
						$catData = $this->Constant_model->getDataOneColumn('category', 'status', '1');
						foreach ($catData as $cd) {
					?>
					<option value="<?php echo $cd->id; ?>"><?php echo $cd->name; ?></option>
					<?php } ?>
				</select>
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_purchase_price; ?> (<?php echo $lang_cost; ?>) <span class="text-red-600">*</span></label>
				<input type="text" name="purchase" x-model="purchase" @input="calcRetail()" required maxlength="250" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<?php if ($show_percentage) { ?>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_percentage; ?> (%)</label>
				<input type="text" name="percentage" x-model="percentage" @input="calcRetail()" maxlength="10" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<?php } ?>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_retail_price; ?> (<?php echo $lang_price; ?>) <span class="text-red-600">*</span></label>
				<input type="text" name="retail" x-model="retail" required maxlength="250" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<?php if ($show_wholesale) { ?>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_wholesale; ?></label>
				<input type="text" name="wholesale" maxlength="250" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<?php } ?>
			<?php if ($show_expiry) { ?>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_exp_date; ?></label>
				<input type="date" name="exp_date" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<?php } ?>
			<?php if ($auto_product_code) { ?>
			<input type="hidden" name="code" value="" />
			<div class="sm:col-span-2">
				<p class="rounded-lg border border-gray-200 bg-gray-50 px-3 py-2 text-xs text-gray-600"><?php echo $this->lang->line('auto_code_hint'); ?></p>
			</div>
			<?php } else { ?>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_product_code; ?> *</label>
				<input type="text" name="code" maxlength="250" required autocomplete="off" inputmode="text"
					class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent-soft" />
				<p class="mt-1 text-xs text-gray-500"><?php echo $this->lang->line('product_code_hint'); ?></p>
			</div>
			<?php } ?>
		</div>

		<div>
			<label class="mb-2 block text-sm font-semibold text-gray-700"><?php echo $lang_quantity_per_outlet; ?></label>
			<div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
				<?php foreach ($outlets as $outlet) { ?>
				<div>
					<label class="mb-1 block text-xs text-gray-500"><?php echo $outlet->name; ?></label>
					<input type="number" step="0.01" min="0" name="qty[<?php echo $outlet->id; ?>]" value="0" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
				</div>
				<?php } ?>
			</div>
		</div>

		<div class="flex justify-end gap-2">
			<a href="<?=base_url()?>products/list_products" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_back; ?></a>
			<button type="submit" :disabled="loading" class="rounded-lg bg-accent px-5 py-2.5 text-sm font-medium text-white hover:bg-accent-dark disabled:opacity-60">
				<span x-show="!loading"><?php echo $lang_add; ?></span>
				<span x-show="loading"><?php echo $this->lang->line('please_wait'); ?></span>
			</button>
		</div>
	</form>
</div>

<?php
    require_once 'includes/tailwind_footer.php';
?>
