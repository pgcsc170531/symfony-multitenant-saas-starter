<?php
    require_once 'includes/tailwind_header.php';
    require_once 'includes/alert.php';
?>
<div class="w-full">
	<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
		<h1 class="text-2xl font-semibold text-gray-900"><?php echo $lang_product_category; ?></h1>
		<?php if ($user_role == 1) { ?>
		<a href="<?=base_url()?>products/addproductcategory" class="rounded-lg bg-accent px-4 py-2 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_add_product_category; ?></a>
		<?php } ?>
	</div>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_name; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_status; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_action; ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
				<?php if (count($results) > 0) { foreach ($results as $data) { $id = $data->id; $name = $data->name; $status = $data->status; ?>
					<tr>
						<td class="px-4 py-3 text-gray-900"><?php echo $name; ?></td>
						<td class="px-4 py-3">
							<?php if ($status == '1') { ?>
							<span class="font-medium text-green-700"><?php echo $lang_active; ?></span>
							<?php } elseif ($status == '0') { ?>
							<span class="font-medium text-red-600"><?php echo $lang_inactive; ?></span>
							<?php } ?>
						</td>
						<td class="px-4 py-3">
							<a href="<?=base_url()?>products/editproductcategory?id=<?php echo $id; ?>" class="cursor-pointer font-medium text-accent hover:text-accent-dark"><?php echo $lang_edit; ?></a>
						</td>
					</tr>
				<?php } } else { ?>
					<tr><td colspan="3" class="px-4 py-6 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td></tr>
				<?php } ?>
				</tbody>
			</table>
		</div>
	</div>

	<?php if (!empty($links)) { ?>
	<div class="mt-2 flex flex-wrap items-center justify-between gap-3">
		<div class="text-sm text-gray-500"><?php echo $displayshowingentries; ?></div>
		<?php echo $links; ?>
	</div>
	<?php } ?>
</div>

<?php
    require_once 'includes/tailwind_footer.php';
?>
