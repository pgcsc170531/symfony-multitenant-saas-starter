<?php
    require_once 'includes/tailwind_header.php';

    $sort = '';

    if (!empty($search_code)) {
        $sort .= " AND code LIKE '$search_code%' ";
    }
    if (!empty($search_name)) {
        $sort .= " AND name LIKE '%$search_name%' ";
    }

    $prodResult = $this->db->query("SELECT * FROM products WHERE created_datetime >= '0000-00-00 00:00:00' $sort ");
    $prodData = $prodResult->result();
?>

<div class="w-full">
	<div class="mb-6">
		<h1 class="text-2xl font-semibold text-gray-900"><?php echo $lang_search_product; ?></h1>
	</div>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_code; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_name; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_total_quantity; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_action; ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<?php if (count($prodData) > 0) {
                        foreach ($prodData as $p) {
                            $code = $p->code;
                            $name = $p->name;

                            $inv_qty = 0;
                            $ckInvResult = $this->db->query("SELECT qty FROM inventory WHERE product_code = '$code' ");
                            foreach ($ckInvResult->result() as $ckInv) {
                                $inv_qty += $ckInv->qty;
                            } ?>
					<tr>
						<td class="px-4 py-3 text-gray-900"><?php echo $code; ?></td>
						<td class="px-4 py-3 text-gray-600"><?php echo $name; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo $inv_qty; ?></td>
						<td class="px-4 py-3">
							<?php if ($user_role == '1') { ?>
							<a href="<?=base_url()?>inventory/view_detail?pcode=<?php echo $code; ?>" class="rounded-md bg-accent px-3 py-1.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_view; ?></a>
							<?php } ?>
						</td>
					</tr>
					<?php }
                    } else { ?>
					<tr>
						<td colspan="4" class="px-4 py-6 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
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
