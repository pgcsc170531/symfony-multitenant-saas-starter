<?php
/**
 * KYA-HI POS — shared "Edit product" modal.
 * -----------------------------------------------------------------------
 * Include ONCE on any page that lists products, then call
 * `openProductEdit(code)` (or trigger it from Alpine: `openProductEdit(code)`).
 *
 *   <?php require_once 'includes/product_edit_modal.php'; ?>
 *
 * It is self-contained: it renders the modal AND defines the Alpine component
 * `productEditor()`. Only the product CODE is needed to open it — everything
 * else (fields, categories, per-outlet stock) is fetched from
 * `products/product_json` so the host page never has to embed product data.
 *
 * The host page should listen for the `product-saved` window event to refresh
 * itself, e.g.:
 *
 *   <div x-data="myPage()" @product-saved.window="onProductSaved()">
 *
 * `Kyahi.alert()` is fired inside saveEdit(); the host decides what to do next
 * (refresh a list / navigate) so the toast stays readable — see
 * `Kyahi.alertThen()` in assets/js/kyahi.js.
 */

    $lang_pe_edit_product = $this->lang->line('edit_product');
    $lang_pe_product_code = $this->lang->line('product_code');
    $lang_pe_product_name = $this->lang->line('product_name');
    $lang_pe_category     = $this->lang->line('category');
    $lang_pe_select_cat   = $this->lang->line('select_product_category');
    $lang_pe_purchase     = $this->lang->line('purchase_price');
    $lang_pe_percentage   = $this->lang->line('percentage');
    $lang_pe_retail       = $this->lang->line('retail_price');
    $lang_pe_wholesale    = $this->lang->line('wholesale_price');
    $lang_pe_exp_date     = $this->lang->line('exp_date');
    $lang_pe_status       = $this->lang->line('status');
    $lang_pe_active       = $this->lang->line('active');
    $lang_pe_inactive     = $this->lang->line('inactive');
    $lang_pe_adjust_qty   = $this->lang->line('adjust_qty');
    $lang_pe_current      = $this->lang->line('current');
    $lang_pe_update       = $this->lang->line('update');
    $lang_pe_please_wait  = $this->lang->line('please_wait');
    $lang_pe_cancel       = $this->lang->line('cancel');
    $lang_pe_image        = $this->lang->line('product_image');
    $lang_pe_loading      = $this->lang->line('loading');
?>
<div x-data="productEditor()" data-product-editor="1">
	<div x-show="editOpen" x-cloak @keydown.escape.window="closeEdit()"
		class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/50 p-3 sm:items-center sm:p-4">
		<div @click.outside="closeEdit()" class="max-h-[92dvh] w-full max-w-3xl overflow-y-auto overscroll-contain rounded-xl bg-white p-4 shadow-xl sm:p-6">
			<div class="mb-4 flex flex-wrap items-center justify-between gap-2">
				<h3 class="text-lg font-semibold text-gray-900"><?php echo $lang_pe_edit_product; ?> : <span class="text-sky-700" x-text="edit.code"></span></h3>
				<button type="button" @click="closeEdit()" class="text-gray-400 hover:text-gray-600">✕</button>
			</div>

			<div x-show="editLoading" class="py-10 text-center text-sm text-gray-400"><?php echo $lang_pe_loading; ?></div>

			<div x-show="!editLoading" class="space-y-4">
				<div x-show="editError" class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700" x-text="editError"></div>

				<div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_pe_product_code; ?></label>
						<input type="text" :value="edit.code" readonly class="w-full rounded-lg border border-gray-300 bg-gray-100 px-3 py-2 text-sm focus:outline-none" />
					</div>
					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_pe_product_name; ?> <span class="text-red-600">*</span></label>
						<input type="text" x-model="edit.name" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
					</div>
					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_pe_category; ?> <span class="text-red-600">*</span></label>
						<select x-model="edit.category" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
							<option value=""><?php echo $lang_pe_select_cat; ?></option>
							<template x-for="c in cats" :key="c.id">
								<option :value="String(c.id)" x-text="c.name"></option>
							</template>
						</select>
					</div>
					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_pe_purchase; ?> <span class="text-red-600">*</span></label>
						<input type="text" x-model="edit.purchase" @input="calcRetailEdit()" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
					</div>
					<div x-show="showPercentageEdit" x-cloak>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_pe_percentage; ?> (%)</label>
						<input type="text" x-model="edit.percentage" @input="calcRetailEdit()" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
					</div>
					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_pe_retail; ?> <span class="text-red-600">*</span></label>
						<input type="text" x-model="edit.retail" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
					</div>
					<div x-show="showWholesaleEdit" x-cloak>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_pe_wholesale; ?></label>
						<input type="text" x-model="edit.wholesale" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
					</div>
					<div x-show="showExpiryEdit" x-cloak>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_pe_exp_date; ?></label>
						<input type="date" x-model="edit.exp_date" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
					</div>
					<div>
						<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_pe_status; ?></label>
						<select x-model="edit.status" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
							<option value="1"><?php echo $lang_pe_active; ?></option>
							<option value="0"><?php echo $lang_pe_inactive; ?></option>
						</select>
					</div>
				</div>

				<div x-show="outlets.length > 0" x-cloak>
					<label class="mb-2 block text-sm font-semibold text-gray-700"><?php echo $lang_pe_adjust_qty; ?></label>
					<div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
						<template x-for="o in outlets" :key="o.id">
							<div>
								<label class="mb-1 block text-xs text-gray-500"><span x-text="o.name"></span> (<?php echo $lang_pe_current; ?>: <span x-text="o.qty"></span>)</label>
								<input type="number" step="0.01" min="0" x-model="qty[o.id]" placeholder="0" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
							</div>
						</template>
					</div>
				</div>

				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_pe_image; ?> (JPG / PNG)</label>
					<input type="file" x-ref="editFile" accept="image/jpeg,image/png" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" />
					<template x-if="edit.thumbnail && edit.thumbnail !== 'no_image.jpg'">
						<img :src="'<?=base_url()?>assets/upload/products/xsmall/' + edit.code + '/' + edit.thumbnail" class="mt-2 h-16 w-16 rounded-lg border border-gray-200 object-cover" />
					</template>
				</div>

				<div class="flex flex-wrap items-center justify-end gap-2 border-t border-gray-100 pt-4">
					<a :href="'<?=base_url()?>products/editproduct?id=' + edit.id" class="me-auto text-sm font-medium text-accent hover:text-accent-dark"><?php echo $lang_pe_edit_product; ?> ↗</a>
					<button type="button" @click="closeEdit()" class="rounded-lg border border-gray-300 px-5 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_pe_cancel; ?></button>
					<button type="button" @click="saveEdit()" :disabled="editSaving" class="rounded-lg bg-gray-900 px-5 py-2.5 text-sm font-medium text-white hover:bg-gray-700 disabled:opacity-60">
						<span x-show="!editSaving"><?php echo $lang_pe_update; ?></span>
						<span x-show="editSaving"><?php echo $lang_pe_please_wait; ?></span>
					</button>
				</div>
			</div>
		</div>
	</div>
</div>

<script>
	// Opens the shared Edit-product modal by product CODE.
	// Safe to call before Alpine is ready — it waits for the component.
	function openProductEdit(code) {
		if (code === undefined || code === null || code === '') { return; }
		var el = document.querySelector('[data-product-editor]');
		if (!el || !window.Alpine) { return; }
		window.Alpine.$data(el).openEdit(code);
	}

	function productEditor() {
		return {
			base: '<?=base_url()?>',
			editOpen: false,
			editLoading: false,
			editSaving: false,
			editError: '',
			edit: { id: 0, code: '', name: '', category: '', purchase: '', percentage: '', retail: '', wholesale: '', exp_date: '', status: '1', thumbnail: '' },
			cats: [],
			outlets: [],
			qty: {},
			showWholesaleEdit: false,
			showExpiryEdit: false,
			showPercentageEdit: false,
			updateTen: false,

			async openEdit(code) {
				this.editError = '';
				this.editLoading = true;
				this.editOpen = true;
				if (this.$refs.editFile) { this.$refs.editFile.value = ''; }
				try {
					const res = await fetch(this.base + 'products/product_json?code=' + encodeURIComponent(code), { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
					const data = await res.json();
					if (!data.success) {
						this.editError = data.message || 'Could not load the product.';
						this.editLoading = false;
						return;
					}
					const d = data.data;
					const p = d.product;
					this.edit = {
						id: p.id,
						code: p.code,
						name: p.name,
						category: String(p.category || ''),
						purchase: p.purchase_price,
						percentage: p.percentage || '',
						retail: p.retail_price,
						wholesale: p.wholesale_price || '',
						exp_date: (p.exp_date && p.exp_date !== '0000-00-00') ? p.exp_date : '',
						status: String(p.status || '1'),
						thumbnail: p.thumbnail || ''
					};
					this.cats = d.categories || [];
					this.outlets = d.outlets || [];
					this.showWholesaleEdit = !!d.show_wholesale;
					this.showExpiryEdit = !!d.show_expiry;
					this.showPercentageEdit = !!d.show_percentage;
					this.updateTen = !!d.update_ten;
					const q = {};
					this.outlets.forEach(function (o) { q[o.id] = 0; });
					this.qty = q;
				} catch (e) {
					this.editError = Kyahi.netError(e, { silent: true });
				}
				this.editLoading = false;
			},
			closeEdit() {
				this.editOpen = false;
				this.editError = '';
			},
			calcRetailEdit() {
				if (!this.showPercentageEdit) { return; }
				const p = parseFloat(this.edit.purchase);
				const pct = parseFloat(this.edit.percentage) || 0;
				if (isNaN(p)) { return; }
				const raw = p * (1 + pct / 100);
				this.edit.retail = this.updateTen ? (Math.round(raw / 10) * 10).toFixed(2) : raw.toFixed(2);
			},
			async saveEdit() {
				if (!String(this.edit.name || '').trim() || !this.edit.category || !String(this.edit.purchase || '').trim() || !String(this.edit.retail || '').trim()) {
					this.editError = 'Please fill in the product name, category, purchase price and retail price.';
					return;
				}
				this.editSaving = true;
				this.editError = '';
				const fd = new FormData();
				fd.append('id', this.edit.id);
				fd.append('code', this.edit.code);
				fd.append('name', this.edit.name);
				fd.append('category', this.edit.category);
				fd.append('purchase', this.edit.purchase);
				fd.append('retail', this.edit.retail);
				fd.append('status', this.edit.status);
				if (this.showPercentageEdit) { fd.append('percentage', this.edit.percentage); }
				if (this.showWholesaleEdit) { fd.append('wholesale', this.edit.wholesale); }
				if (this.showExpiryEdit) { fd.append('exp_date', this.edit.exp_date); }
				Object.keys(this.qty).forEach((oid) => { fd.append('qty[' + oid + ']', this.qty[oid] || 0); });
				if (this.$refs.editFile && this.$refs.editFile.files && this.$refs.editFile.files.length > 0) {
					fd.append('uploadFile', this.$refs.editFile.files[0]);
				}
				try {
					const res = await fetch(this.base + 'products/updateProduct', {
						method: 'POST',
						body: fd,
						headers: { 'X-Requested-With': 'XMLHttpRequest' }
					});
					const data = await res.json();
					if (data.success) {
						const savedCode = this.edit.code;
						const savedId = this.edit.id;
						this.closeEdit();
						Kyahi.alert('success', data.message);
						// The host page decides what happens next (refresh / reload).
						window.dispatchEvent(new CustomEvent('product-saved', { detail: { id: savedId, code: savedCode } }));
					} else {
						this.editError = data.message || Kyahi.msg('unknown');
					}
				} catch (e) {
					this.editError = Kyahi.netError(e, { silent: true });
				}
				this.editSaving = false;
			}
		};
	}
</script>
