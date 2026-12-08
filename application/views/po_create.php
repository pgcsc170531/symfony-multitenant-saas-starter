<?php
    require_once 'includes/tailwind_header.php';
    require_once 'includes/alert.php';

    $lang_qty = $this->lang->line('quantity');
?>
<div class="w-full" x-data="{
		term: '',
		resultsTerm: '',
		results: [],
		open: false,
		items: [],
		loading: false,
		async search() {
			const t = (this.term || '').trim();
			this.resultsTerm = t;
			if (!t) { this.results = []; this.open = false; return; }
			try {
				const res = await Kyahi.postJSON('<?=base_url()?>purchase_order/search_products_ajax', { term: t });
				this.results = (res.success && res.data.products) ? res.data.products : [];
				this.open = this.results.length > 0;
			} catch (e) { this.results = []; this.open = false; }
		},
		// Enter (or a barcode scanner's suffix) adds the top match straight to the list.
		async addTopResult() {
			const t = (this.term || '').trim();
			if (!t) { return; }
			if (this.resultsTerm !== t || this.results.length === 0) { await this.search(); }
			if (this.results.length > 0) { this.selectProduct(this.results[0]); }
		},
		selectProduct(p) {
			this.items.push({ pcode: p.code, name: p.name, qty: 0 });
			this.term = '';
			this.results = [];
			this.open = false;
		},
		removeItem(index) { this.items.splice(index, 1); },
		async submit() {
			this.loading = true;
			const form = this.$refs.poForm;
			const fd = new URLSearchParams(new FormData(form));
			try {
				const res = await fetch(form.action, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
				const data = await res.json();
				if (data.success) { Kyahi.alert('success', data.message); setTimeout(function () { window.location.href = '<?=base_url()?>purchase_order/po_view'; }, 2000); }
				else { Kyahi.alert('error', data.message); }
			} catch (e) { Kyahi.netError(e); }
			this.loading = false;
		}
	}">
	<div class="mb-6">
		<h1 class="text-2xl font-semibold text-gray-900"><?php echo $lang_create_purchase_order; ?></h1>
	</div>

	<form x-ref="poForm" action="<?=base_url()?>purchase_order/insertNewPO" method="post" @submit.prevent="submit()" class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
		<input type="hidden" name="row_count" :value="items.length + 1" />
		<div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_purchase_order_number; ?></label>
				<input type="text" name="po_number" readonly value="<?php echo rand(1, 999999999); ?>" class="w-full rounded-lg border border-gray-300 bg-gray-100 px-3 py-2 text-sm focus:outline-none" />
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_choose_outlet; ?> <span class="text-red-600">*</span></label>
				<select name="outlet" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
					<option value=""><?php echo $lang_choose_outlet; ?></option>
					<?php foreach ($this->Constant_model->getDataOneColumn('outlets', 'status', '1') as $o) { ?>
					<option value="<?php echo $o->id; ?>"><?php echo $o->name; ?></option>
					<?php } ?>
				</select>
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_choose_supplier; ?> <span class="text-red-600">*</span></label>
				<select name="supplier" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
					<option value=""><?php echo $lang_choose_supplier; ?></option>
					<?php foreach ($this->Constant_model->getDataOneColumn('suppliers', 'status', '1') as $s) { ?>
					<option value="<?php echo $s->id; ?>"><?php echo $s->name; ?></option>
					<?php } ?>
				</select>
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_created_date; ?></label>
				<input type="date" name="po_date" value="<?php echo date('Y-m-d'); ?>" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<div class="sm:col-span-2">
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_note; ?></label>
				<input type="text" name="note" maxlength="250" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
		</div>

		<div class="border-t border-gray-100 pt-4">
			<div class="relative mb-3 w-full max-w-md">
				<input type="text" x-model="term" @input.debounce.300ms="search()" @focus="if(term) search()" @keydown.enter.prevent="addTopResult()" @keydown.escape="open = false" placeholder="<?php echo $lang_search_product_by_namecode; ?>" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
				<ul x-show="open && results.length" x-cloak class="absolute z-50 mt-1 max-h-56 w-full overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-lg">
					<template x-for="p in results" :key="p.code">
						<li @click="selectProduct(p)" class="cursor-pointer px-3 py-2 text-sm hover:bg-gray-100">
							<span class="font-medium text-gray-900" x-text="p.name"></span>
							<span class="ml-2 text-xs text-gray-500" x-text="'(' + p.code + ')'"></span>
						</li>
					</template>
				</ul>
			</div>

			<div class="overflow-hidden rounded-lg border border-gray-200">
				<table class="min-w-full divide-y divide-gray-200 text-sm">
					<thead class="bg-gray-50 text-left">
						<tr>
							<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_product_code; ?></th>
							<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_product_name; ?></th>
							<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_order_qty; ?></th>
							<th class="px-4 py-3"></th>
						</tr>
					</thead>
					<tbody class="divide-y divide-gray-100">
						<template x-for="(item, i) in items" :key="i">
							<tr>
								<td class="px-4 py-3 text-gray-900">
									<span x-text="item.pcode"></span>
									<input type="hidden" :name="'pcode_' + (i + 1)" :value="item.pcode" />
								</td>
								<td class="px-4 py-3 text-gray-600" x-text="item.name"></td>
								<td class="px-4 py-3">
									<input type="number" step="0.01" min="0" :name="'qty_' + (i + 1)" x-model="item.qty" class="w-28 rounded-lg border border-gray-300 px-3 py-1.5 text-sm focus:border-gray-500 focus:outline-none" />
								</td>
								<td class="px-4 py-3">
									<button type="button" @click="removeItem(i)" class="cursor-pointer font-medium text-red-600 hover:text-red-800">×</button>
								</td>
							</tr>
						</template>
						<tr x-show="items.length === 0">
							<td colspan="4" class="px-4 py-6 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
						</tr>
					</tbody>
				</table>
			</div>
		</div>

		<div class="flex justify-end gap-2">
			<a href="<?=base_url()?>purchase_order/po_view" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_back; ?></a>
			<button type="submit" :disabled="loading" class="rounded-lg bg-accent px-5 py-2.5 text-sm font-medium text-white hover:bg-accent-dark disabled:opacity-60">
				<span x-show="!loading"><?php echo $lang_submit; ?></span>
				<span x-show="loading"><?php echo $this->lang->line('please_wait'); ?></span>
			</button>
		</div>
	</form>
</div>

<?php
    require_once 'includes/tailwind_footer.php';
?>
