<?php
    require_once 'includes/tailwind_header.php';
    require_once 'includes/alert.php';

    $categoryData = $this->Constant_model->getDataOneColumn('category', 'id', $id);

    if (count($categoryData) == 0) {
        redirect(base_url(), 'refresh');
    }

    $category_name = $categoryData[0]->name;
    $status = $categoryData[0]->status;
?>
<div class="w-full">
	<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
		<h1 class="text-2xl font-semibold text-gray-900"><?php echo $lang_edit_product_category; ?> : <?php echo $category_name; ?></h1>
		<a href="<?=base_url()?>products/product_category" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_back; ?></a>
	</div>

	<form action="<?=base_url()?>products/updateProductCategory" method="post" class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
		<input type="hidden" name="id" value="<?php echo $id; ?>" />
		<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_name; ?> <span class="text-red-600">*</span></label>
				<input type="text" name="category" required maxlength="490" value="<?php echo $category_name; ?>" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_status; ?> <span class="text-red-600">*</span></label>
				<select name="status" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
					<option value="0" <?php if ($status == '0') { echo 'selected="selected"'; } ?>><?php echo $lang_inactive; ?></option>
					<option value="1" <?php if ($status == '1') { echo 'selected="selected"'; } ?>><?php echo $lang_active; ?></option>
				</select>
			</div>
		</div>

		<div class="flex justify-end gap-2">
			<?php if ($user_role == 1) { ?>
			<button type="submit" form="delete-category-form" class="rounded-lg bg-red-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-red-500"><?php echo $lang_delete_product_category; ?></button>
			<?php } ?>
			<button type="submit" class="rounded-lg bg-accent px-5 py-2.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_update; ?></button>
		</div>
	</form>

	<?php if ($user_role == 1) { ?>
	<form id="delete-category-form" action="<?=base_url()?>products/deleteproductcategory" method="post" onsubmit="return confirm('<?php echo $lang_delete_product_category; ?>?')" class="hidden">
		<input type="hidden" name="cat_id" value="<?php echo $id; ?>" />
		<input type="hidden" name="cat_name" value="<?php echo $category_name; ?>" />
	</form>
	<?php } ?>
</div>

<?php
    require_once 'includes/tailwind_footer.php';
?>
