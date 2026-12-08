<?php
    require_once 'includes/tailwind_header.php';
?>
<div class="w-full" x-data="customersPage()">
	<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
		<h1 class="text-2xl font-semibold text-gray-900"><?php echo $lang_customers; ?></h1>
		<?php if ($this->Constant_model->can('customers.add')) { ?>
		<a href="<?=base_url()?>customers/addCustomer" class="rounded-lg bg-accent px-4 py-2 text-sm font-medium text-white hover:bg-accent-dark">+ <?php echo $lang_add_customer; ?></a>
		<?php } ?>
	</div>

	<?php require_once 'includes/alert.php'; ?>

	<form method="get" action="<?=base_url()?>customers/view" class="mb-4 flex flex-wrap items-center gap-2">
		<input type="text" name="q" value="<?php echo htmlspecialchars(isset($search) ? $search : '', ENT_QUOTES); ?>"
			placeholder="<?php echo $lang_search; ?>..." autocomplete="off" x-model="q" @input="applyFilter()"
			class="w-full max-w-xs rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
		<button type="submit" class="rounded-lg bg-accent px-4 py-2 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_search; ?></button>
		<?php if (isset($search) && $search !== '') { ?>
		<a href="<?=base_url()?>customers/view" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $this->lang->line('reset'); ?></a>
		<?php } ?>
	</form>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
							<table class="min-w-full divide-y divide-gray-200 text-sm">
								<thead class="bg-gray-50 text-left">
									<tr>
										<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_customer_name; ?></th>
										<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_email; ?></th>
										<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_mobile; ?></th>
										<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_action; ?></th>
									</tr>
								</thead>
								<tbody class="divide-y divide-gray-100">
								<?php
                                    if (count($results) > 0) {
                                        foreach ($results as $data) {
                                            $cust_id = $data->id;
                                            $cust_fn = $data->fullname;
                                            $cust_em = $data->email;
                                            $cust_mb = $data->mobile; ?>
									<tr>
										<td class="px-4 py-3 font-medium text-gray-900">
											<?php echo $cust_fn; ?>
											<?php if (!empty($data->is_walk_in)) { ?>
											<!--
											  The account every anonymous counter sale is filed on. It is a real
											  customer account with a real history, but it is not a person — the
											  label stops an operator editing it (or chasing it for money).
											-->
												<span class="ms-2 rounded bg-accent-soft px-2 py-0.5 align-middle text-[11px] font-medium text-accent-dark" title="<?php echo htmlspecialchars($this->lang->line('walk_in_account_hint'), ENT_QUOTES, 'UTF-8'); ?>"><?php echo $this->lang->line('walk_in_account'); ?></span>
											<?php } ?>
										</td>
										<td class="px-4 py-3 text-gray-600"><?php echo empty($cust_em) ? '-' : $cust_em; ?></td>
										<td class="px-4 py-3 text-gray-600"><?php echo empty($cust_mb) ? '-' : $cust_mb; ?></td>
										<td class="px-4 py-3">
											<div class="flex flex-wrap gap-2">
												<?php if ($this->Constant_model->can('customers.edit')) { ?>
												<a href="<?=base_url()?>customers/edit_customer?cust_id=<?php echo $cust_id; ?>" class="rounded bg-gray-100 px-3 py-1 text-xs text-gray-800 hover:bg-gray-200"><?php echo $lang_edit; ?></a>
												<?php } ?>
												<?php if ($this->Constant_model->can('customers.history')) { ?>
												<a href="<?=base_url()?>customers/customer_history?cust_id=<?php echo $cust_id; ?>" class="rounded bg-gray-100 px-3 py-1 text-xs text-gray-800 hover:bg-gray-200"><?php echo $this->lang->line('history'); ?></a>
												<?php } ?>
												<?php if ($user_role == '1') { ?>
												<a href="<?=base_url()?>customers/debit_history?cust_id=<?php echo $cust_id; ?>" class="rounded bg-gray-100 px-3 py-1 text-xs text-gray-800 hover:bg-gray-200"><?php echo $lang_debit; ?></a>
												<?php } ?>
												<?php if ($this->Constant_model->can('customers.delete')) { ?>
												<?php if (empty($data->delete_blocked)) { ?>
												<button type="button" @click="remove('<?php echo $cust_id; ?>', '<?php echo addslashes($cust_fn); ?>')" class="rounded bg-red-50 px-3 py-1 text-xs text-red-700 hover:bg-red-100"><?php echo $this->lang->line('delete_customer'); ?></button>
												<?php } else { ?>
												<!--
													Locked, not hidden: the operator must be able to see WHY.
													It stays clickable so the full explanation is reachable on a
													phone, where a hover tooltip does not exist.
												-->
												<button type="button" @click="blocked('<?php echo addslashes($data->delete_blocked); ?>')"
													title="<?php echo htmlspecialchars($data->delete_blocked, ENT_QUOTES); ?>"
													class="cursor-not-allowed rounded border border-gray-200 bg-gray-50 px-3 py-1 text-xs text-gray-400 hover:bg-gray-100">
													<?php echo $this->lang->line('delete_customer'); ?> 🔒
												</button>
												<?php } ?>
												<?php } ?>
											</div>
										</td>
									</tr>
								<?php
                                        }
                                    } else {
                                        ?>
									<tr>
										<td colspan="4" class="px-4 py-6 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
									</tr>
								<?php
                                    }
                                ?>
								</tbody>
							</table>
						</div>
						<?php if (!empty($links)) { ?>
						<div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 px-4 py-3 text-sm">
							<span class="text-gray-500"><?php echo $displayshowingentries; ?></span>
							<div class="pagination-links"><?php echo $links; ?></div>
						</div>
						<?php } ?>
					</div>
</div>

<script>
	function customersPage() {
		return {
			// Instant filter over the rows already on the page: typing no longer
			// reloads the list. The GET form stays for a full-database search and
			// for anyone without JavaScript.
			q: '',
			applyFilter() {
				const needle = this.q.trim().toLowerCase();
				this.$root.querySelectorAll('tbody tr').forEach(function (row) {
					const hit = needle === '' || row.innerText.toLowerCase().indexOf(needle) !== -1;
					row.style.display = hit ? '' : 'none';
				});
			},

			// The customer is protected (unsettled balance, financial history, or
			// the POS default customer). Say exactly why instead of doing nothing.
			blocked(reason) {
				Kyahi.alert('error', reason);
			},

			async remove(id, name) {
				if (!confirm('<?php echo $this->lang->line('delete_customer'); ?>: ' + name + '?')) {
					return;
				}
				try {
					const res = await Kyahi.postJSON('<?=base_url()?>customers/deleteCustomer', { cust_id: id, cust_fn: name });
					if (res.success) {
						window.location.href = res.redirect || '<?=base_url()?>customers/view';
					} else {
						Kyahi.alert('error', res.message);
					}
				} catch (e) { Kyahi.netError(e); }
			}
		};
	}
</script>

<style>
	.pagination-links ul { display: flex; flex-wrap: wrap; gap: 0.25rem; list-style: none; margin: 0; padding: 0; }
	.pagination-links li a { display: inline-block; padding: 0.25rem 0.6rem; border-radius: 0.375rem; color: #374151; background: #f3f4f6; text-decoration: none; }
	.pagination-links li.active a { background: #111827; color: #fff; }
	.pagination-links li.disabled a { color: #9ca3af; pointer-events: none; }
</style>

<?php
    require_once 'includes/tailwind_footer.php';
?>