<?php
    require_once 'includes/tailwind_header.php';

    /*
     * SUPPLIERS — who the shop buys from, and what it still owes them.
     *
     * Every figure here comes from the supplier ledger (db_upgrade_035): a received
     * purchase order posts a debit, paying the supplier posts a credit, and the
     * balance is the difference. Where that migration has not been run yet the maps
     * stay empty and every supplier simply reads "0.00".
     */
    $balance_now = (float) $overview['total'];
    $advances    = (float) $overview['advances'];

    // Totals for the rows actually on screen — a search narrows these too, so the
    // footer figure can never disagree with the lines above it.
    $page_total = 0.0;
    $page_owing = 0;

    foreach ($results as $row) {
        $row_balance = isset($supplier_balances[$row->id]) ? (float) $supplier_balances[$row->id] : 0.00;
        $page_total += $row_balance;

        if ($row_balance > 0) {
            ++$page_owing;
        }
    }
?>
<style>
	.pagination { display: inline-flex; gap: 4px; list-style: none; padding: 0; margin: 0; flex-wrap: wrap; }
	.pagination li a { display: inline-block; padding: 6px 12px; border: 1px solid #d1d5db; border-radius: 6px; background: #fff; color: #374151; text-decoration: none; font-size: 13px; }
	.pagination li.active a { background: #111827; border-color: #111827; color: #fff; }
	.pagination li.disabled a { color: #9ca3af; }
</style>

<div class="w-full" x-data="suppliersList()">
	<div class="mb-6 flex flex-wrap items-end justify-between gap-3">
		<div>
			<p class="text-xs font-semibold uppercase tracking-widest text-gray-400"><?php echo $setting_site_name; ?></p>
			<h1 class="mt-1 text-2xl font-semibold text-gray-900"><?php echo $lang_suppliers; ?></h1>
			<p class="mt-1 text-sm text-gray-500"><?php echo $lang_suppliers_page_hint; ?></p>
		</div>
		<?php if ($user_role == 1) { ?>
		<a href="<?=base_url()?>setting/addsupplier" class="rounded-lg bg-accent px-4 py-2.5 text-sm font-medium text-white hover:bg-accent-dark">+ <?php echo $lang_add_supplier; ?></a>
		<?php } ?>
	</div>

	<!-- What the register is worth, at a glance -->
	<div class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_payable_total; ?></div>
			<div class="mt-2 text-2xl font-bold <?php echo $balance_now > 0 ? 'text-amber-700' : 'text-green-700'; ?>">
				<?php echo $currency; ?> <?php echo number_format($balance_now, 2); ?>
			</div>
			<div class="mt-1 text-xs text-gray-500">
				<?php if ((int) $overview['suppliers'] === 1) {
                    echo '1 ' . $lang_supplier;
                } elseif ((int) $overview['suppliers'] > 1) {
                    echo (int) $overview['suppliers'] . ' ' . $lang_suppliers;
                } else {
                    echo $lang_payable_settled;
                } ?>
			</div>
			<?php if ($advances > 0) { ?>
			<div class="mt-1 text-xs text-sky-700">
				<?php echo $lang_paid_ahead; ?>: <?php echo $currency; ?> <?php echo number_format($advances, 2); ?>
				(<?php echo (int) $overview['advanced_suppliers']; ?>)
			</div>
			<?php } ?>
		</div>

		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_suppliers; ?></div>
			<div class="mt-2 text-2xl font-bold text-gray-900"><?php echo (int) $overview['suppliers_total']; ?></div>
			<div class="mt-1 text-xs text-gray-500">
				<span class="font-medium text-green-700"><?php echo (int) $overview['suppliers_active']; ?></span> <?php echo $lang_active; ?>
				&middot;
				<span class="font-medium text-gray-500"><?php echo (int) $overview['suppliers_inactive']; ?></span> <?php echo $lang_inactive; ?>
			</div>
		</div>

		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_supplier_highest_balance; ?></div>
			<div class="mt-2 text-2xl font-bold <?php echo (float) $overview['highest_amount'] > 0 ? 'text-amber-700' : 'text-gray-400'; ?>">
				<?php echo $currency; ?> <?php echo number_format((float) $overview['highest_amount'], 2); ?>
			</div>
			<div class="mt-1 truncate text-xs text-gray-500" title="<?php echo htmlspecialchars($overview['highest_name'], ENT_QUOTES); ?>">
				<?php echo empty($overview['highest_name']) ? $lang_supplier_highest_none : htmlspecialchars($overview['highest_name']); ?>
			</div>
		</div>

		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_supplier_last_payment; ?></div>
			<?php if (!empty($overview['last_payment'])) {
                $last = $overview['last_payment']; ?>
			<div class="mt-2 text-2xl font-bold text-gray-900">
				<?php echo $currency; ?> <?php echo number_format((float) $last->amount, 2); ?>
			</div>
			<div class="mt-1 truncate text-xs text-gray-500" title="<?php echo htmlspecialchars((string) $last->supplier_name, ENT_QUOTES); ?>">
				<?php echo empty($last->supplier_name) ? $lang_supplier_last_payment_none : htmlspecialchars($last->supplier_name); ?>
				&middot; <?php echo date($dateformat, strtotime($last->created_datetime)); ?>
			</div>
			<?php } else { ?>
			<div class="mt-2 text-2xl font-bold text-gray-400">&mdash;</div>
			<div class="mt-1 text-xs text-gray-500"><?php echo $lang_supplier_last_payment_none; ?></div>
			<?php } ?>
		</div>
	</div>

	<form method="get" action="<?=base_url()?>setting/suppliers" class="mb-4 flex flex-wrap items-center gap-2">
		<input type="text" name="q" value="<?php echo htmlspecialchars($search, ENT_QUOTES); ?>"
			placeholder="<?php echo $lang_suppliers_search_placeholder; ?>" autocomplete="off"
			class="w-full max-w-sm rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
		<button type="submit" class="rounded-lg bg-accent px-4 py-2 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_search; ?></button>
		<?php if ($search !== '') { ?>
		<a href="<?=base_url()?>setting/suppliers" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_reset; ?></a>
		<?php } ?>
	</form>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_suppliers; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_telephone; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_status; ?></th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $lang_payable; ?></th>
						<th class="px-4 py-3 text-right font-medium text-gray-600"><?php echo $lang_action; ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<?php if (count($results) > 0) {
                        foreach ($results as $data) {
                            $id = $data->id;
                            $name = $data->name;
                            $email = $data->email;
                            $tel = $data->tel;
                            $fax = $data->fax;
                            $status = $data->status;

                            // What we still owe this supplier. Absent from the map means no
                            // ledger entry has ever been posted for them.
                            $has_account = isset($supplier_balances[$id]);
                            $owed = $has_account ? (float) $supplier_balances[$id] : 0.00;

                            if (!$has_account) {
                                $state_label = $lang_supplier_no_account;
                                $state_class = 'border-gray-200 bg-gray-50 text-gray-500';
                                $amount_class = 'text-gray-500';
                            } elseif ($owed > 0) {
                                $state_label = $lang_we_owe;
                                $state_class = 'border-amber-200 bg-amber-50 text-amber-700';
                                $amount_class = 'text-amber-700';
                            } elseif ($owed < 0) {
                                $state_label = $lang_paid_ahead;
                                $state_class = 'border-sky-200 bg-sky-50 text-sky-700';
                                $amount_class = 'text-sky-700';
                            } else {
                                $state_label = $lang_settled;
                                $state_class = 'border-green-200 bg-green-50 text-green-700';
                                $amount_class = 'text-green-700';
                            } ?>
					<tr class="hover:bg-gray-50">
						<td class="px-4 py-3">
							<div class="font-medium text-gray-900"><?php echo htmlspecialchars($name); ?></div>
							<?php if (!empty($email)) { ?>
							<div class="text-xs text-gray-500"><?php echo htmlspecialchars($email); ?></div>
							<?php } ?>
						</td>
						<td class="px-4 py-3 text-gray-600">
							<div><?php echo empty($tel) ? '-' : htmlspecialchars($tel); ?></div>
							<?php if (!empty($fax)) { ?>
							<div class="text-xs text-gray-400"><?php echo $lang_fax; ?>: <?php echo htmlspecialchars($fax); ?></div>
							<?php } ?>
						</td>
						<td class="px-4 py-3">
							<?php if ($status == '1') { ?>
							<span class="rounded bg-green-100 px-2 py-0.5 text-xs font-semibold text-green-700"><?php echo $lang_active; ?></span>
							<?php } else { ?>
							<span class="rounded bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-700"><?php echo $lang_inactive; ?></span>
							<?php } ?>
						</td>
						<td class="px-4 py-3 text-right">
							<a href="<?=base_url()?>setting/supplier_ledger?id=<?php echo $id; ?>" title="<?php echo $lang_outstanding_balance; ?>"
								class="font-semibold hover:underline <?php echo $amount_class; ?>">
								<?php echo $currency; ?> <?php echo number_format($owed, 2); ?>
							</a>
							<div class="mt-1">
								<span class="inline-block rounded-full border px-2 py-0.5 text-[11px] font-medium <?php echo $state_class; ?>"><?php echo $state_label; ?></span>
							</div>
						</td>
						<td class="px-4 py-3">
							<div class="flex flex-wrap items-center justify-end gap-2">
								<?php if ($owed > 0) { ?>
								<a href="<?=base_url()?>setting/supplier_ledger?id=<?php echo $id; ?>#pay" class="rounded-md bg-accent px-3 py-1.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_pay_supplier; ?></a>
								<?php } ?>
								<a href="<?=base_url()?>setting/supplier_ledger?id=<?php echo $id; ?>" class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_ledger; ?></a>
								<a href="<?=base_url()?>setting/editsupplier?id=<?php echo $id; ?>" class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_edit; ?></a>
								<?php if ($user_role == 1) { ?>
								<button type="button" @click="del(<?php echo $id; ?>, '<?php echo addslashes($name); ?>')" class="rounded-md bg-red-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-red-500"><?php echo $lang_delete; ?></button>
								<?php } ?>
							</div>
						</td>
					</tr>
					<?php }
                    } else { ?>
					<tr>
						<td colspan="5" class="px-4 py-8 text-center text-gray-400">
							<?php echo $search !== '' ? $lang_no_match_found : $lang_suppliers_page_hint; ?>
						</td>
					</tr>
					<?php } ?>
				</tbody>
				<?php if (count($results) > 0) { ?>
				<tfoot class="border-t border-gray-200 bg-gray-50 text-sm">
					<tr>
						<td colspan="3" class="px-4 py-3 text-right font-medium text-gray-600">
							<?php echo $lang_payable_this_page; ?>
							<span class="text-xs font-normal text-gray-400">(<?php echo count($results);
                                if ($page_owing > 0) { ?>, <?php echo $page_owing; ?> <?php echo $lang_we_owe; ?><?php } ?>)</span>
						</td>
						<td class="px-4 py-3 text-right font-semibold <?php echo $page_total > 0 ? 'text-amber-700' : 'text-gray-900'; ?>">
							<?php echo $currency; ?> <?php echo number_format($page_total, 2); ?>
						</td>
						<td></td>
					</tr>
				</tfoot>
				<?php } ?>
			</table>
		</div>
		<?php if (!empty($links)) { ?>
		<div class="flex flex-col items-center justify-between gap-2 border-t border-gray-200 px-4 py-3 text-sm text-gray-600 sm:flex-row">
			<span><?php echo $displayshowingentries; ?></span>
			<span><?php echo $links; ?></span>
		</div>
		<?php } ?>
	</div>
</div>

<script>
	function suppliersList() {
		return {
			async del(id, name) {
				if (!confirm('Delete ' + name + '?')) return;
				try {
					const res = await fetch('<?=base_url()?>setting/deleteSupplier', {
						method: 'POST',
						body: new URLSearchParams({ supplier_id: id, supplier_name: name }),
						headers: { 'X-Requested-With': 'XMLHttpRequest' }
					});
					const data = await res.json();
					if (data.success) {
						Kyahi.alert('success', data.message);
						setTimeout(function () { window.location.href = data.redirect || '<?=base_url()?>setting/suppliers'; }, 2000);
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
