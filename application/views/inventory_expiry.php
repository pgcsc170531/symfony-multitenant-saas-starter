<?php
    require_once 'includes/tailwind_header.php';

    $lang_expired_drugs = $this->lang->line('expired_drugs');
    $lang_total_cost    = $this->lang->line('total_cost');

    $sort = '';
    $date = date('Y-m-d');
    $exp_date = date('Y-m-d', strtotime($date.' + 6 month'));

    if (!empty($search_code)) {
        $sort .= " AND code LIKE '$search_code%' ";
    }
    if (!empty($search_name)) {
        $sort .= " AND name LIKE '%$search_name%' ";
    }

    $prodResult = $this->db->query("SELECT * FROM products WHERE exp_date <= '$exp_date' $sort ");
    $prodData = $prodResult->result();
?>

<div class="w-full">
	<div class="mb-6">
		<h1 class="text-2xl font-semibold text-gray-900"><?php echo $lang_expired_drugs; ?></h1>
	</div>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_code; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_name; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_total_quantity; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_total_cost; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('exp_date'); ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<?php if (count($prodData) > 0) {
                        foreach ($prodData as $p) {
                            $code = $p->code;
                            $name = $p->name;
                            $exp_date_row = $p->exp_date;

                            $inv_qty = 0;
                            $ckInvResult = $this->db->query("SELECT qty FROM inventory WHERE product_code = '$code' ");
                            foreach ($ckInvResult->result() as $ckInv) {
                                $inv_qty += $ckInv->qty;
                            }

                            $each_cost = 0;
                            $getCostData = $this->db->query("SELECT purchase_price FROM products WHERE code = '$code' ")->result();
                            if (count($getCostData) > 0) {
                                $each_cost = $getCostData[0]->purchase_price;
                            }

                            $each_row_cost = $inv_qty * $each_cost; ?>
					<tr>
						<td class="px-4 py-3 text-gray-900"><?php echo $code; ?></td>
						<td class="px-4 py-3 text-gray-600"><?php echo $name; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo $inv_qty; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo number_format($each_row_cost, 2, '.', ''); ?></td>
						<td class="px-4 py-3 text-gray-600"><?php echo $exp_date_row; ?></td>
					</tr>
					<?php }
                    } else { ?>
					<tr>
						<td colspan="5" class="px-4 py-6 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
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
