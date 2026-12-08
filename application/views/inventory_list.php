<?php
    require_once 'includes/tailwind_header.php';

    // Summary totals with optional outlet filter.
    $invFilter = ($selected_outlet === 'all') ? '' : " AND outlet_id = '" . $this->db->escape_str($selected_outlet) . "'";

    $total_cost_amt  = 0; // retail value
    $total_stock_qty = 0;
    $total_pcost_amt = 0; // stock value (purchase)
    $total_wcost_amt = 0; // wholesale value

    $getAllInvResult = $this->db->query("SELECT * FROM inventory WHERE 1=1 $invFilter");
    $getAllInvData = $getAllInvResult->result();
    foreach ($getAllInvData as $invRow) {
        $each_row_code = $invRow->product_code;
        $each_row_qty  = $invRow->qty;

        $total_stock_qty += $each_row_qty;

        $getCostResult = $this->db->query("SELECT retail_price, purchase_price, wholesale_price FROM products WHERE code = '$each_row_code' ");
        $getCostData = $getCostResult->result();
        if (count($getCostData) > 0) {
            $total_cost_amt  += ($each_row_qty * $getCostData[0]->retail_price);
            $total_pcost_amt += ($each_row_qty * $getCostData[0]->purchase_price);
            $total_wcost_amt += ($each_row_qty * (isset($getCostData[0]->wholesale_price) ? $getCostData[0]->wholesale_price : 0));
        }
    }
    $profit = $total_cost_amt - $total_pcost_amt;

    $lang_stock_level             = $this->lang->line('stock_level');
    $lang_total_stock_qty         = $this->lang->line('total_stock_qty');
    $lang_total_stock_value       = $this->lang->line('total_stock_value');
    $lang_total_stock_sales_value = $this->lang->line('total_stock_sales_value');
    $lang_total_margin            = $this->lang->line('total_margin');
    $lang_price                   = $this->lang->line('price');
    $lang_total_sales_value       = $this->lang->line('total_sales_value');
    $lang_last_update             = $this->lang->line('last_update');
    $lang_cost_price              = $this->lang->line('cost_price');
    $lang_search_by_name          = $this->lang->line('search_by_name');
?>

<div class="w-full" x-data="invList()">
	<div class="mb-6 text-center">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $setting_site_name; ?></h1>
		<h2 class="mt-1 text-lg font-semibold uppercase text-gray-500"><?php echo $lang_stock_level; ?></h2>
	</div>

	<!-- Outlet filter -->
	<form method="get" action="<?=base_url()?>inventory/view" class="mb-6 flex flex-wrap items-center gap-2">
		<?php if (!empty($search)) { ?><input type="hidden" name="q" value="<?php echo htmlspecialchars($search); ?>" /><?php } ?>
		<label class="text-sm font-medium text-gray-700"><?php echo $lang_choose_outlet; ?>:</label>
		<select name="outlet" onchange="this.form.submit()" class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
			<option value="all" <?php if ($selected_outlet === 'all') { echo 'selected'; } ?>><?php echo $lang_all_outlets; ?></option>
			<?php foreach ($outlets as $o) { ?>
			<option value="<?php echo $o->id; ?>" <?php if ((string) $selected_outlet === (string) $o->id) { echo 'selected'; } ?>><?php echo htmlspecialchars($o->name); ?></option>
			<?php } ?>
		</select>
	</form>

	<?php if ($user_role == '1') { ?>
	<div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2 <?php echo $show_wholesale ? 'xl:grid-cols-5' : 'xl:grid-cols-4'; ?>">
		<div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
			<div class="text-sm text-gray-500"><?php echo $lang_total_stock_qty; ?></div>
			<div class="mt-1 text-2xl font-semibold text-gray-900"><?php echo $total_stock_qty; ?></div>
		</div>
		<div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
			<div class="text-sm text-gray-500"><?php echo $lang_total_stock_value; ?> (<?php echo $site_currency; ?>)</div>
			<div class="mt-1 text-2xl font-semibold text-gray-900"><?php echo number_format($total_pcost_amt, 2); ?></div>
		</div>
		<div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
			<div class="text-sm text-gray-500"><?php echo $lang_retail_value; ?> (<?php echo $site_currency; ?>)</div>
			<div class="mt-1 text-2xl font-semibold text-gray-900"><?php echo number_format($total_cost_amt, 2); ?></div>
		</div>
		<?php if ($show_wholesale) { ?>
		<div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
			<div class="text-sm text-gray-500"><?php echo $lang_wholesale_value; ?> (<?php echo $site_currency; ?>)</div>
			<div class="mt-1 text-2xl font-semibold text-gray-900"><?php echo number_format($total_wcost_amt, 2); ?></div>
		</div>
		<?php } ?>
		<div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
			<div class="text-sm text-gray-500"><?php echo $lang_total_margin; ?> (<?php echo $site_currency; ?>)</div>
			<div class="mt-1 text-2xl font-semibold <?php echo $profit >= 0 ? 'text-green-700' : 'text-red-600'; ?>"><?php echo number_format($profit, 2); ?></div>
		</div>
	</div>
	<?php } ?>

	<div class="mb-6">
		<input type="text" x-model="term" @input.debounce.300ms="search()" placeholder="<?php echo $lang_search_by_name; ?>"
			class="w-full max-w-md rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
	</div>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_name; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_total_quantity; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_cost_price; ?> (<?php echo $site_currency; ?>)</th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_retail_price; ?> (<?php echo $site_currency; ?>)</th>
						<?php if ($show_wholesale) { ?>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_wholesale_price; ?> (<?php echo $site_currency; ?>)</th>
						<?php } ?>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_retail_value; ?></th>
						<?php if ($show_wholesale) { ?>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_wholesale_value; ?></th>
						<?php } ?>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_last_update; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_action; ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100" x-show="!searched">
					<?php if (count($results) > 0) {
                        foreach ($results as $data) {
                            $code = $data->code;
                            $name = $data->name;

                            $inv_qty = 0;
                            $ckInvResult = $this->db->query("SELECT qty, outlet_id FROM inventory WHERE product_code = '$code' $invFilter");
                            $ckInvData = $ckInvResult->result();
                            foreach ($ckInvData as $ckInv) {
                                if ($selected_outlet !== 'all') {
                                    $inv_qty += $ckInv->qty;
                                } else {
                                    $ckOutletRows = $this->db->query("SELECT id FROM outlets WHERE id = '{$ckInv->outlet_id}' ")->num_rows();
                                    if ($ckOutletRows == 1) {
                                        $inv_qty += $ckInv->qty;
                                    }
                                }
                            }

                            $each_cost = 0;
                            $purchase_price = 0;
                            $wholesale_price = 0;
                            $getCostData = $this->db->query("SELECT retail_price, purchase_price, wholesale_price FROM products WHERE code = '$code' ")->result();
                            if (count($getCostData) > 0) {
                                $each_cost = $getCostData[0]->retail_price;
                                $purchase_price = $getCostData[0]->purchase_price;
                                $wholesale_price = isset($getCostData[0]->wholesale_price) ? $getCostData[0]->wholesale_price : 0;
                            }

                            $update = '-';
                            $lastInv = $this->db->query("SELECT new_qty_date FROM inventory WHERE product_code = '$code' $invFilter LIMIT 1")->row();
                            if ($lastInv && !empty($lastInv->new_qty_date)) {
                                $update = $lastInv->new_qty_date;
                            }

                            $retail_row_value = $inv_qty * $each_cost;
                            $wholesale_row_value = $inv_qty * $wholesale_price; ?>
					<tr>
						<td class="px-4 py-3 font-medium text-gray-900"><?php echo $name; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo $inv_qty; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo number_format($purchase_price, 2); ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo number_format($each_cost, 2); ?></td>
						<?php if ($show_wholesale) { ?>
						<td class="px-4 py-3 text-gray-900"><?php echo number_format($wholesale_price, 2); ?></td>
						<?php } ?>
						<td class="px-4 py-3 text-gray-900"><?php echo number_format($retail_row_value, 2); ?></td>
						<?php if ($show_wholesale) { ?>
						<td class="px-4 py-3 text-gray-900"><?php echo number_format($wholesale_row_value, 2); ?></td>
						<?php } ?>
						<td class="px-4 py-3 text-gray-600"><?php echo $update; ?></td>
						<td class="px-4 py-3">
							<?php if ($user_role < 2) { ?>
							<a href="<?=base_url()?>inventory/view_detail?pcode=<?php echo $code; ?>" class="rounded-md bg-accent px-3 py-1.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_view; ?></a>
							<?php } ?>
						</td>
					</tr>
					<?php }
                    } else { ?>
					<tr>
						<td colspan="<?php echo $show_wholesale ? 9 : 7; ?>" class="px-4 py-6 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
					</tr>
					<?php } ?>
				</tbody>
				<tbody class="divide-y divide-gray-100" x-show="searched" x-cloak>
					<template x-for="p in results" :key="p.code">
						<tr>
							<td class="px-4 py-3 font-medium text-gray-900" x-text="p.name"></td>
							<td class="px-4 py-3 text-gray-900" x-text="p.qty"></td>
							<td class="px-4 py-3 text-gray-900" x-text="fmt(p.purchase_price)"></td>
							<td class="px-4 py-3 text-gray-900" x-text="fmt(p.retail_price)"></td>
							<?php if ($show_wholesale) { ?>
							<td class="px-4 py-3 text-gray-900" x-text="fmt(p.wholesale_price)"></td>
							<?php } ?>
							<td class="px-4 py-3 text-gray-900" x-text="retailValue(p)"></td>
							<?php if ($show_wholesale) { ?>
							<td class="px-4 py-3 text-gray-900" x-text="wholesaleValue(p)"></td>
							<?php } ?>
							<td class="px-4 py-3 text-gray-600" x-text="p.last_update"></td>
							<td class="px-4 py-3">
								<a x-show="canView" :href="'<?=base_url()?>inventory/view_detail?pcode=' + p.code" class="rounded-md bg-accent px-3 py-1.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_view; ?></a>
							</td>
						</tr>
					</template>
					<tr x-show="results.length === 0">
						<td colspan="<?php echo $show_wholesale ? 9 : 7; ?>" class="px-4 py-6 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
					</tr>
				</tbody>
			</table>
		</div>
	</div>

	<div x-show="!searched"><?php echo $links; ?></div>
</div>

<script>
	function invList() {
		return {
			term: '',
			results: [],
			searching: false,
			searched: false,
			canView: <?php echo ($user_role < 2) ? 'true' : 'false'; ?>,
			outlet: '<?php echo $selected_outlet; ?>',
			async search() {
				if (!this.term || this.term.length < 1) { this.results = []; this.searched = false; return; }
				this.searching = true;
				this.searched = true;
				try {
					const res = await Kyahi.postJSON('<?=base_url()?>inventory/ajax_search', { term: this.term, outlet: this.outlet });
					this.results = (res.success && res.data && res.data.products) ? res.data.products : [];
				} catch (e) {
					this.results = [];
				}
				this.searching = false;
			},
			fmt(n) {
				return (parseFloat(n) || 0).toFixed(2);
			},
			retailValue(p) {
				return ((parseFloat(p.qty) || 0) * (parseFloat(p.retail_price) || 0)).toFixed(2);
			},
			wholesaleValue(p) {
				return ((parseFloat(p.qty) || 0) * (parseFloat(p.wholesale_price) || 0)).toFixed(2);
			}
		};
	}
</script>

<?php
    require_once 'includes/tailwind_footer.php';
?>
