<?php
    require_once 'includes/tailwind_header.php';
    require_once 'includes/alert.php';
?>
<div class="w-full">
	<div class="mb-6">
		<h1 class="text-2xl font-semibold text-gray-900"><?php echo $lang_add_product_category; ?></h1>
	</div>

	<form action="<?=base_url()?>products/insertProductCategory" method="post" class="space-y-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
		<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_name; ?> <span class="text-red-600">*</span></label>
				<input type="text" name="category" required maxlength="490" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
		</div>

		<div class="flex justify-end gap-2">
			<a href="<?=base_url()?>products/product_category" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_back; ?></a>
			<button type="submit" class="rounded-lg bg-accent px-5 py-2.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_add; ?></button>
		</div>
	</form>
</div>

<?php
    require_once 'includes/tailwind_footer.php';
?>
