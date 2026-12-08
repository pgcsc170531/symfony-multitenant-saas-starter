<?php
    require_once 'includes/tailwind_header.php';
    require_once 'includes/alert.php';

    $lang_add_product = $this->lang->line('add_product');
    $lang_qty         = $this->lang->line('qty');
    $lang_last_update = $this->lang->line('last_update');
    $lang_wholesale   = $this->lang->line('wholesale_price');
    $lang_exp_date    = $this->lang->line('exp_date');
    $lang_print_tag   = $this->lang->line('print_price_tag');
    $lang_search      = $this->lang->line('search');
    $lang_reset       = $this->lang->line('reset');
    $colspan          = 7 + ($show_purchase ? 1 : 0) + ($show_wholesale ? 1 : 0) + ($show_expiry ? 1 : 0);
?>

<div class="w-full" x-data="prodList()" @product-saved.window="onProductSaved()">
	<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
		<h1 class="text-2xl font-semibold text-gray-900"><?php echo $lang_list_products; ?></h1>
		<div class="flex items-center gap-2">
			<a href="<?=base_url()?>products/print_price_list" target="_blank" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_print_price_list; ?></a>
			<?php if ($user_role < 3) { ?>
			<a href="<?=base_url()?>products/addproduct" class="rounded-lg bg-accent px-4 py-2 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_add_product; ?></a>
			<?php } ?>
		</div>
	</div>

	<div class="mb-4 flex flex-wrap items-center gap-2">
		<input type="text" x-model="term" @focus="clearSearch()" @input.debounce.300ms="search()" @keydown.enter="search()" placeholder="<?php echo $lang_search; ?>..."
			class="w-full max-w-xs rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
		<button type="button" @click="reset()" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_reset; ?></button>
		<?php if ($show_expiry) { ?>
		<form method="get" action="<?=base_url()?>products/list_products" class="flex items-center gap-2">
			<label class="text-sm font-medium text-gray-700"><?php echo $this->lang->line('expiry_filter'); ?>:</label>
			<select name="expiry" onchange="this.form.submit()" class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm">
				<option value="0" <?php if ($expiry_months == 0) { echo 'selected'; } ?>><?php echo $this->lang->line('all'); ?></option>
				<option value="1" <?php if ($expiry_months == 1) { echo 'selected'; } ?>><?php echo $this->lang->line('within_1_month'); ?></option>
				<option value="2" <?php if ($expiry_months == 2) { echo 'selected'; } ?>><?php echo $this->lang->line('within_2_months'); ?></option>
				<option value="3" <?php if ($expiry_months == 3) { echo 'selected'; } ?>><?php echo $this->lang->line('within_3_months'); ?></option>
				<option value="4" <?php if ($expiry_months == 4) { echo 'selected'; } ?>><?php echo $this->lang->line('within_4_months'); ?></option>
			</select>
		</form>
		<?php if ($expiry_months > 0) { ?>
		<a href="<?=base_url()?>products/list_products" class="text-sm text-accent hover:text-accent-dark"><?php echo $this->lang->line('clear'); ?></a>
		<?php } ?>
		<?php } ?>
	</div>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600 hidden md:table-cell"><?php echo $lang_code; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_name; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600 hidden md:table-cell"><?php echo $lang_category; ?></th>
						<?php if ($show_purchase) { ?>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $lang_cost; ?></th>
						<?php } ?>
						<?php if ($show_wholesale) { ?>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $lang_wholesale; ?></th>
						<?php } ?>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $this->lang->line('retail_price'); ?></th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $lang_qty; ?></th>
						<?php if ($show_expiry) { ?>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_exp_date; ?></th>
						<?php } ?>
						<th class="px-4 py-3 font-medium text-gray-600 hidden md:table-cell"><?php echo $lang_last_update; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_action; ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100" x-show="!searched">
				<?php if (count($results) > 0) { ?>
					<?php foreach ($results as $data) { ?>
					<?php
						$id = $data->id;
						$code = $data->code;
						$name = $data->name;
						$cat_id = $data->category;
						$cost = $data->purchase_price;
						$price = $data->retail_price;
						$wholesale = isset($data->wholesale_price) ? $data->wholesale_price : 0;
						$exp_date = $data->exp_date;

						$category_name = '-';
						$categoryData = $this->Constant_model->getDataOneColumn('category', 'id', $cat_id);
						if (count($categoryData) > 0) {
							$category_name = $categoryData[0]->name;
						}

						$update = '-';
						$qty = 0;
						// `inventory` may hold several rows per product: show the SUM,
						// never one arbitrary row's quantity.
						$invRow = $this->db->query("SELECT COALESCE(SUM(qty), 0) AS qty, MAX(new_qty_date) AS upd FROM inventory WHERE product_code = '$code'")->row();
						if ($invRow) {
							$update = !empty($invRow->upd) ? $invRow->upd : '-';
							$qty = (float) $invRow->qty;
						}
					?>
					<tr>
						<td class="px-4 py-3 text-gray-600 hidden md:table-cell"><?php echo $code; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo $name; ?></td>
						<td class="px-4 py-3 text-gray-600 hidden md:table-cell"><?php echo $category_name; ?></td>
						<?php if ($show_purchase) { ?>
						<td class="px-4 py-3 text-right text-gray-900"><?php echo number_format($cost, 2); ?></td>
						<?php } ?>
						<?php if ($show_wholesale) { ?>
						<td class="px-4 py-3 text-right text-gray-900"><?php echo number_format($wholesale, 2); ?></td>
						<?php } ?>
						<td class="px-4 py-3 text-right text-gray-900"><?php echo number_format($price, 2); ?></td>
						<td class="px-4 py-3 text-right text-gray-600"><?php echo number_format($qty, 2); ?></td>
						<?php if ($show_expiry) { ?>
						<td class="px-4 py-3 text-gray-600"><?php echo $exp_date ? $exp_date : '—'; ?></td>
						<?php } ?>
						<td class="px-4 py-3 text-gray-600 hidden md:table-cell"><?php echo $update; ?></td>
						<td class="px-4 py-3 whitespace-nowrap">
							<button type="button" @click="openProductEdit('<?php echo $code; ?>')" class="cursor-pointer font-medium text-accent hover:text-accent-dark"><?php echo $lang_edit; ?></button>
							<a href="<?=base_url()?>products/printBarcode?pcode=<?php echo $code; ?>" target="_blank" class="ml-3 cursor-pointer font-medium text-gray-700 hover:text-gray-900"><?php echo $lang_print_tag; ?></a>
						</td>
					</tr>
					<?php } ?>
				<?php } else { ?>
					<tr><td colspan="<?php echo $colspan; ?>" class="px-4 py-6 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td></tr>
				<?php } ?>
				</tbody>
				<tbody class="divide-y divide-gray-100" x-show="searched" x-cloak>
					<template x-for="p in results" :key="p.id">
						<tr>
							<td class="px-4 py-3 text-gray-600 hidden md:table-cell" x-text="p.code"></td>
							<td class="px-4 py-3 text-gray-900" x-text="p.name"></td>
							<td class="px-4 py-3 text-gray-600 hidden md:table-cell" x-text="p.category"></td>
							<?php if ($show_purchase) { ?>
							<td class="px-4 py-3 text-right text-gray-900" x-text="money(p.purchase_price)"></td>
							<?php } ?>
							<?php if ($show_wholesale) { ?>
							<td class="px-4 py-3 text-right text-gray-900" x-text="money(p.wholesale_price)"></td>
							<?php } ?>
							<td class="px-4 py-3 text-right text-gray-900" x-text="money(p.retail_price)"></td>
							<td class="px-4 py-3 text-right text-gray-600" x-text="money(p.qty)"></td>
							<?php if ($show_expiry) { ?>
							<td class="px-4 py-3 text-gray-600" x-text="p.exp_date ? p.exp_date : '—'"></td>
							<?php } ?>
							<td class="px-4 py-3 text-gray-600 hidden md:table-cell" x-text="p.last_update ? p.last_update : '-'"></td>
							<td class="px-4 py-3 whitespace-nowrap">
								<button type="button" @click="openProductEdit(p.code)" class="cursor-pointer font-medium text-accent hover:text-accent-dark"><?php echo $lang_edit; ?></button>
								<a :href="'<?=base_url()?>products/printBarcode?pcode=' + p.code" target="_blank" class="ml-3 cursor-pointer font-medium text-gray-700 hover:text-gray-900"><?php echo $lang_print_tag; ?></a>
							</td>
						</tr>
					</template>
					<tr x-show="searched && results.length === 0">
						<td colspan="<?php echo $colspan; ?>" class="px-4 py-6 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
					</tr>
				</tbody>
			</table>
		</div>
	</div>

	<div x-show="!searched">
	<?php if (!empty($links)) { ?>
	<div class="mt-2 flex flex-wrap items-center justify-between gap-3">
		<div class="text-sm text-gray-500"><?php echo $displayshowingentries; ?></div>
		<?php echo $links; ?>
	</div>
	<?php } ?>
	</div>

	<!-- Edit modal lives in a shared partial so Dashboard lists can reuse it. -->
	<?php require_once 'includes/product_edit_modal.php'; ?>
</div>

<script>
	function prodList() {
		return {
			term: '',
			searched: false,
			results: [],
			loading: false,

			money(n) {
				return Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
			},
			async search() {
				const t = (this.term || '').trim();
				if (!t) { this.searched = false; this.results = []; return; }
				this.loading = true;
				try {
					const res = await fetch('<?=base_url()?>products/ajax_search?term=' + encodeURIComponent(t), { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
					const data = await res.json();
					this.results = (data && data.data && data.data.products) ? data.data.products : [];
					this.searched = true;
				} catch (e) {
					this.results = [];
					this.searched = true;
				}
				this.loading = false;
			},
			reset() {
				this.term = '';
				this.searched = false;
				this.results = [];
			},
			// Clicking / tabbing into the search box clears it so a fresh search can
			// be typed straight away, and brings back the full paginated list.
			clearSearch() {
				if (this.term !== '' || this.searched) {
					this.term = '';
					this.searched = false;
					this.results = [];
				}
			},

			// ---- Edit modal ----
			// The modal itself lives in includes/product_edit_modal.php and fires
			// `product-saved` once the update succeeds.
			onProductSaved() {
				if (this.searched) {
					// Refresh the filtered results in place — term and list stay put.
					this.search();
				} else {
					// Let the toast be read before the page reloads.
					setTimeout(function () { window.location.reload(); }, 2000);
				}
			}
		};
	}
</script>


<?php
    require_once 'includes/tailwind_footer.php';
?>
