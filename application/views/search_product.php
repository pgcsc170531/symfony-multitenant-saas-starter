<?php
    require_once 'includes/tailwind_header.php';
?>
<div class="w-full">
	<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
		<h1 class="text-2xl font-semibold text-gray-900"><?php echo $lang_search_product; ?></h1>
		<?php if ($user_role < 2) { ?>
		<a href="<?=base_url()?>products/addproduct" class="rounded-lg bg-accent px-4 py-2 text-sm font-medium text-white hover:bg-accent-dark">
			+ <?php echo $lang_add_product; ?>
		</a>
		<?php } ?>
	</div>

	<form action="<?=base_url()?>products/searchProduct" method="get"
		class="mb-4 grid grid-cols-1 gap-3 rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-4">
		<div>
			<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_product_code; ?></label>
			<input type="text" name="code" value="<?php echo htmlspecialchars($search_code); ?>" autocomplete="off"
				class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
		</div>
		<div>
			<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_product_name; ?></label>
			<input type="text" name="name" value="<?php echo htmlspecialchars($search_name); ?>" autocomplete="off"
				class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
		</div>
		<div>
			<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_product_category; ?></label>
			<select name="category" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
				<option value="-" <?php if ($search_category == '-') { echo 'selected="selected"'; } ?>><?php echo $this->lang->line('all'); ?></option>
				<?php
                    $catData = $this->Constant_model->getDataOneColumn('category', 'status', '1');
                    for ($ct = 0; $ct < count($catData); ++$ct) {
                        $catDta_id = $catData[$ct]->id;
                        $catDta_name = $catData[$ct]->name; ?>
				<option value="<?php echo $catDta_id; ?>" <?php if ($catDta_id == $search_category) { echo 'selected="selected"'; } ?>><?php echo $catDta_name; ?></option>
				<?php } ?>
			</select>
		</div>
		<div class="flex items-end">
			<button type="submit" class="w-full rounded-lg bg-accent px-4 py-2 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_search_product; ?></button>
		</div>
	</form>

	<?php
        $sort = '';
        if (!empty($search_code)) {
            $sort .= " AND code LIKE '$search_code%' ";
        }
        if (!empty($search_name)) {
            $sort .= " AND name LIKE '%$search_name%' ";
        }
        if (!empty($search_category)) {
            if ($search_category == '-') {
                $sort .= ' AND category > 0 ';
            } else {
                $sort .= " AND category = '$search_category' ";
            }
        }

        $prodResult = $this->db->query("SELECT * FROM products WHERE created_datetime >= '0000-00-00 00:00:00' $sort ");
        $prodRows = $prodResult->num_rows();
        $result_count = $prodRows;
        $prodData = ($prodRows > 0) ? $prodResult->result() : array();
    ?>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_code; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_name; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_image; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_category; ?></th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $lang_cost; ?></th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $lang_price; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_status; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_action; ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<?php if ($prodRows > 0) { ?>
					<?php for ($p = 0; $p < count($prodData); ++$p) {
                        $id = $prodData[$p]->id;
                        $code = $prodData[$p]->code;
                        $name = $prodData[$p]->name;
                        $cat_id = $prodData[$p]->category;
                        $cost = $prodData[$p]->purchase_price;
                        $price = $prodData[$p]->retail_price;
                        $thumbnail = $prodData[$p]->thumbnail;
                        $status = $prodData[$p]->status;

                        $category_name = '-';
                        $categoryData = $this->Constant_model->getDataOneColumn('category', 'id', $cat_id);
                        if (count($categoryData) > 0) {
                            $category_name = $categoryData[0]->name;
                        }

                        if ($thumbnail == 'no_image.jpg') {
                            $large_file_path = base_url().'assets/upload/products/small/no_image.jpg';
                            $thumb_path = base_url().'assets/upload/products/xsmall/no_image.jpg';
                        } else {
                            $large_file_path = base_url().'assets/upload/products/small/'.$code.'/'.$thumbnail;
                            $thumb_path = base_url().'assets/upload/products/xsmall/'.$code.'/'.$thumbnail;
                        } ?>
					<tr>
						<td class="whitespace-nowrap px-4 py-3 font-medium text-gray-900"><?php echo $code; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo $name; ?></td>
						<td class="px-4 py-3">
							<img src="<?php echo $thumb_path; ?>" alt="<?php echo $code; ?>" class="h-12 w-12 rounded border border-gray-200 object-cover" />
						</td>
						<td class="px-4 py-3 text-gray-700"><?php echo $category_name; ?></td>
						<td class="whitespace-nowrap px-4 py-3 text-right text-gray-700"><?php echo number_format($cost, 2); ?></td>
						<td class="whitespace-nowrap px-4 py-3 text-right text-gray-700"><?php echo number_format($price, 2); ?></td>
						<td class="px-4 py-3">
							<?php if ($status == '1') { ?>
							<span class="rounded bg-green-50 px-2 py-0.5 text-xs font-medium text-green-700"><?php echo $lang_active; ?></span>
							<?php } else { ?>
							<span class="rounded bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700"><?php echo $lang_inactive; ?></span>
							<?php } ?>
						</td>
						<td class="whitespace-nowrap px-4 py-3">
							<div class="flex items-center gap-2">
								<a href="<?php echo $large_file_path; ?>" target="_blank" rel="noopener" title="<?php echo $code; ?>"
									class="rounded-md bg-gray-100 px-2.5 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-200"><?php echo $lang_view; ?></a>
								<a href="<?=base_url()?>products/editproduct?id=<?php echo $id; ?>"
									class="rounded-md bg-gray-100 px-2.5 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-200"><?php echo $lang_edit; ?></a>
								<button type="button" onclick="window.open('<?=base_url()?>products/printBarcode?pcode=<?php echo $code; ?>','','width=380,height=550')"
									class="rounded-md bg-gray-100 px-2.5 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-200"><?php echo $this->lang->line('print_product_label'); ?></button>
							</div>
						</td>
					</tr>
					<?php unset($id, $code, $name, $cat_id, $cost, $price, $thumbnail, $status); } ?>
					<?php } else { ?>
					<tr>
						<td colspan="8" class="px-4 py-8 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
					</tr>
					<?php } ?>
				</tbody>
			</table>
		</div>
	</div>

	<?php if ($result_count > 0) { ?>
	<p class="mt-3 text-sm text-gray-500"><?php echo $result_count; ?> <?php echo $this->lang->line('products'); ?></p>
	<?php } ?>
</div>

<?php
    require_once 'includes/tailwind_footer.php';
?>
