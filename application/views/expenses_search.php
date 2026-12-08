<?php
    require_once 'includes/tailwind_header.php';
?>

<div class="w-full" x-data="expensesSearch()">
	<div class="mb-6">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $lang_search_expenses; ?></h1>
	</div>

	<div class="mb-6 flex justify-end">
		<a href="<?=base_url()?>expenses/addNewExpenses" class="rounded-lg bg-accent px-4 py-2.5 text-sm font-medium text-white hover:bg-accent-dark">+ <?php echo $lang_add_new_expenses; ?></a>
	</div>

	<form action="<?=base_url()?>expenses/searchExpenses" method="get" class="mb-6 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
		<div class="grid grid-cols-2 gap-4 md:grid-cols-6">
			<div>
				<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $lang_expenses_number; ?></label>
				<input type="text" name="expenses_numb" value="<?php echo $search_expenses_numb; ?>" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<div>
				<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $lang_expenses_category; ?></label>
				<select name="search_category" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
					<option value="-"><?php echo $lang_all_category; ?></option>
					<?php
                        $sExpData = $this->Constant_model->getDataAll('expense_categories', 'name', 'ASC');
                        for ($se = 0; $se < count($sExpData); ++$se) {
                            $se_id = $sExpData[$se]->id;
                            $se_name = $sExpData[$se]->name; ?>
					<option value="<?php echo $se_id; ?>" <?php if ($se_id == $search_category) {
                            echo 'selected="selected"';
                        } ?>><?php echo $se_name; ?></option>
					<?php
                            unset($se_id);
                            unset($se_name);
                        }
                    ?>
				</select>
			</div>
			<div>
				<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $lang_outlets; ?></label>
				<select name="outlet" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
					<?php
                        if ($user_role == 1) {
                            $outletData = $this->Constant_model->getDataOneColumnSortColumn('outlets', 'status', '1', 'name', 'ASC'); ?>
					<option value="-" <?php if ('-' == $search_outlet) {
                            echo 'selected="selected"';
                        } ?>><?php echo $lang_all_outlets; ?></option>
					<?php
                        } else {
                            $outletData = $this->Constant_model->getDataOneColumn('outlets', 'id', "$user_outlet");
                        }
                        for ($ot = 0; $ot < count($outletData); ++$ot) {
                            $outlet_id = $outletData[$ot]->id;
                            $outlet_name = $outletData[$ot]->name; ?>
					<option value="<?php echo $outlet_id; ?>" <?php if ($outlet_id == $search_outlet) {
                            echo 'selected="selected"';
                        } ?>><?php echo $outlet_name; ?></option>
					<?php
                            unset($outlet_id);
                            unset($outlet_name);
                        }
                    ?>
				</select>
			</div>
			<div>
				<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $lang_date_from; ?></label>
				<input type="date" name="start_date" value="<?php echo $search_start_date; ?>" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<div>
				<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $lang_date_to; ?></label>
				<input type="date" name="end_date" value="<?php echo $search_end_date; ?>" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<div class="flex items-end">
				<button type="submit" class="w-full rounded-lg bg-accent px-4 py-2.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_search; ?></button>
			</div>
		</div>
	</form>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_expenses_number; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_expenses_category; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_outlets; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_date; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_amount; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_action; ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
<?php
    $sort = '';
    $date_sort = '';

    if (!empty($search_expenses_numb)) {
        $sort .= " AND expenses_number LIKE '$search_expenses_numb%' ";
    }
    if (!empty($search_outlet)) {
        if ($search_outlet == '-') {
            $sort .= ' AND outlet_id > 0 ';
        } else {
            $sort .= " AND outlet_id = '$search_outlet' ";
        }
    }

    if (!empty($search_category)) {
        if ($search_category == '-') {
        } else {
            $sort .= " AND expense_category = '$search_category' ";
        }
    }

    if (!empty($search_start_date) && !empty($search_end_date)) {
        $date_sort = " AND date >= '$search_start_date' AND date <= '$search_end_date' ";
    }

    $expResult = $this->db->query("SELECT * FROM expenses WHERE status = '1' $sort $date_sort ORDER BY date DESC ");
    $expRows = $expResult->num_rows();

    if ($expRows > 0) {
        $expData = $expResult->result();

        for ($e = 0; $e < count($expData); ++$e) {
            $id = $expData[$e]->id;
            $number = $expData[$e]->expenses_number;
            $outlet_id = $expData[$e]->outlet_id;
            $amount = $expData[$e]->amount;
            $date = date("$setting_dateformat", strtotime($expData[$e]->date));

            $exp_cat_id = $expData[$e]->expense_category;

            $exp_cat_name = '';
            $expCatNameData = $this->Constant_model->getDataOneColumn('expense_categories', 'id', $exp_cat_id);
            if (count($expCatNameData) > 0) {
                $exp_cat_name = $expCatNameData[0]->name;
            }

            $outlet_name = '';
            $outletNameData = $this->Constant_model->getDataOneColumn('outlets', 'id', $outlet_id);
            if (count($outletNameData) > 0) {
                $outlet_name = $outletNameData[0]->name;
            } ?>
					<tr>
						<td class="px-4 py-3 font-medium text-gray-900"><?php echo $number; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo $exp_cat_name; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo $outlet_name; ?></td>
						<td class="px-4 py-3 text-gray-900"><?php echo $date; ?></td>
						<td class="px-4 py-3 font-semibold text-gray-900">₦<?php echo number_format($amount, 2); ?></td>
						<td class="px-4 py-3">
							<div class="flex items-center gap-2">
								<a href="<?=base_url()?>expenses/editExpenses?id=<?php echo $id; ?>" class="rounded-md bg-accent px-3 py-1.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_edit; ?></a>
								<?php if ($user_role < 2) { ?>
								<button type="button" @click="del(<?php echo $id; ?>)" class="rounded-md bg-red-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-red-500"><?php echo $this->lang->line('delete'); ?></button>
								<?php } ?>
							</div>
						</td>
					</tr>
<?php
            unset($id);
            unset($number);
            unset($outlet_id);
            unset($amount);
            unset($date);
        }

        unset($expData);
    } else {
        ?>
					<tr>
						<td colspan="6" class="px-4 py-8 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
					</tr>
<?php

    }
?>
				</tbody>
			</table>
		</div>
	</div>
</div>

<script>
	function expensesSearch() {
		return {
			async del(id) {
				if (!confirm('<?php echo $lang_expenses_delete_confirm; ?>')) return;
				try {
					const res = await fetch('<?=base_url()?>expenses/deleteExpenses?id=' + id, {
						headers: { 'X-Requested-With': 'XMLHttpRequest' }
					});
					const data = await res.json();
					if (data.success) {
						Kyahi.alert('success', data.message);
						setTimeout(function () { window.location.reload(); }, 2000);
					} else {
						Kyahi.alert('error', data.message || Kyahi.msg('unknown'));
					}
				} catch (e) { Kyahi.netError(e); }
			}
		};
	}
</script>

<?php
    require_once 'includes/alert.php';
    require_once 'includes/tailwind_footer.php';
?>
