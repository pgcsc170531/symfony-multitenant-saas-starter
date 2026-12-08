<?php
    require_once 'includes/tailwind_header.php';
?>

<div class="w-full" x-data="expensesList()" x-init="load()">
	<div class="mb-6">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $lang_expenses; ?></h1>
	</div>

	<!-- Summary cards -->
	<div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
		<div class="rounded-xl bg-accent p-4 text-white shadow-sm" x-show="summary.today > 0">
			<div class="text-xs font-medium uppercase tracking-wide text-white/80"><?php echo $this->lang->line('today'); ?></div>
			<div class="mt-1 text-2xl font-bold">₦<span x-text="money(summary.today)"></span></div>
		</div>
		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm" x-show="summary.month > 0">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $this->lang->line('this_month'); ?></div>
			<div class="mt-1 text-2xl font-bold text-gray-900">₦<span x-text="money(summary.month)"></span></div>
		</div>
		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm" x-show="summary.total > 0">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_total; ?></div>
			<div class="mt-1 text-2xl font-bold text-gray-900">₦<span x-text="money(summary.total)"></span></div>
		</div>
	</div>

	<!-- Category cards -->
	<div class="mb-6">
		<h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-gray-500"><?php echo $lang_expenses_category; ?></h2>
		<div class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
			<template x-for="c in categories" :key="c.id">
				<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
					<div class="truncate text-sm font-medium text-gray-700" x-text="c.name"></div>
					<div class="mt-1 text-xl font-bold text-gray-900">₦<span x-text="money(c.total)"></span></div>
				</div>
			</template>
			<div x-show="!loading && categories.length === 0" class="col-span-full py-4 text-center text-sm text-gray-400"><?php echo $lang_no_match_found; ?></div>
		</div>
	</div>

	<div class="mb-6 flex flex-col gap-4">
		<div class="flex justify-end">
			<a href="<?=base_url()?>expenses/addNewExpenses" class="rounded-lg bg-accent px-4 py-2.5 text-sm font-medium text-white hover:bg-accent-dark">+ <?php echo $lang_add_new_expenses; ?></a>
		</div>

		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<div class="grid grid-cols-2 gap-4 md:grid-cols-6">
				<div>
					<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $lang_expenses_number; ?></label>
					<input type="text" x-model="number" @keydown.enter="search()" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
				</div>
				<div>
					<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $lang_expenses_category; ?></label>
					<select x-model="category" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
						<option value="-"><?php echo $lang_all_category; ?></option>
						<?php
                            $sExpData = $this->Constant_model->getDataAll('expense_categories', 'name', 'ASC');
                            for ($se = 0; $se < count($sExpData); ++$se) {
                                $se_id = $sExpData[$se]->id;
                                $se_name = $sExpData[$se]->name; ?>
						<option value="<?php echo $se_id; ?>"><?php echo $se_name; ?></option>
						<?php
                                unset($se_id);
                                unset($se_name);
                            }
                        ?>
					</select>
				</div>
				<div>
					<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $lang_outlets; ?></label>
					<select x-model="outlet" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
						<?php
                            if ($user_role == 1) {
                                $outletData = $this->Constant_model->getDataOneColumnSortColumn('outlets', 'status', '1', 'name', 'ASC'); ?>
						<option value="-"><?php echo $lang_all_outlets; ?></option>
						<?php
                            } else {
                                $outletData = $this->Constant_model->getDataOneColumn('outlets', 'id', "$user_outlet");
                            }
                            for ($ot = 0; $ot < count($outletData); ++$ot) {
                                $outlet_id = $outletData[$ot]->id;
                                $outlet_name = $outletData[$ot]->name; ?>
						<option value="<?php echo $outlet_id; ?>"><?php echo $outlet_name; ?></option>
						<?php
                                unset($outlet_id);
                                unset($outlet_name);
                            }
                        ?>
					</select>
				</div>
				<div>
					<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $lang_date_from; ?></label>
					<input type="date" x-model="start" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
				</div>
				<div>
					<label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $lang_date_to; ?></label>
					<input type="date" x-model="end" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
				</div>
				<div class="flex items-end gap-2">
					<button type="button" @click="search()" class="flex-1 rounded-lg bg-accent px-4 py-2.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_search; ?></button>
					<button type="button" @click="reset()" class="rounded-lg border border-gray-300 px-4 py-2.5 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $this->lang->line('reset'); ?></button>
				</div>
			</div>
		</div>
	</div>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div x-show="loading" class="px-4 py-10 text-center text-gray-400"><?php echo $this->lang->line('loading'); ?></div>

		<div x-show="!loading" x-cloak class="overflow-x-auto">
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
					<template x-for="r in rows" :key="r.id">
						<tr>
							<td class="px-4 py-3 font-medium text-gray-900" x-text="r.number"></td>
							<td class="px-4 py-3 text-gray-900" x-text="r.category"></td>
							<td class="px-4 py-3 text-gray-900" x-text="r.outlet"></td>
							<td class="px-4 py-3 text-gray-900" x-text="r.date"></td>
							<td class="px-4 py-3 font-semibold text-gray-900">₦<span x-text="money(r.amount)"></span></td>
							<td class="px-4 py-3">
								<div class="flex items-center gap-2">
									<a :href="'<?=base_url()?>expenses/editExpenses?id=' + r.id" class="rounded-md bg-accent px-3 py-1.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_edit; ?></a>
									<?php if ($user_role < 2) { ?>
									<button type="button" @click="del(r.id)" class="rounded-md bg-red-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-red-500"><?php echo $this->lang->line('delete'); ?></button>
									<?php } ?>
								</div>
							</td>
						</tr>
					</template>
					<tr x-show="!loading && rows.length === 0">
						<td colspan="6" class="px-4 py-8 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
					</tr>
				</tbody>
			</table>
		</div>
	</div>
</div>

<script>
	function expensesList() {
		return {
			base: '<?=base_url()?>',
			number: '',
			category: '-',
			outlet: '<?php echo ($user_role == 1) ? '-' : $user_outlet; ?>',
			start: '',
			end: '',
			rows: [],
			summary: { today: 0, month: 0, total: 0 },
			categories: [],
			loading: true,
			async load() {
				this.loading = true;
				const params = new URLSearchParams();
				if (this.number.trim()) params.set('expenses_numb', this.number.trim());
				if (this.category) params.set('search_category', this.category);
				if (this.outlet) params.set('outlet', this.outlet);
				if (this.start) params.set('start_date', this.start);
				if (this.end) params.set('end_date', this.end);
				try {
					const res = await fetch(this.base + 'expenses/view_json?' + params.toString(), {
						headers: { 'X-Requested-With': 'XMLHttpRequest' }
					});
					const data = await res.json();
					if (data.success) {
						this.summary = data.data.summary || { today: 0, month: 0, total: 0 };
						this.categories = data.data.categories || [];
						this.rows = data.data.rows || [];
					}
				} catch (e) { Kyahi.netError(e); }
				this.loading = false;
			},
			search() {
				this.load();
			},
			reset() {
				this.number = '';
				this.category = '-';
				this.outlet = '<?php echo ($user_role == 1) ? '-' : $user_outlet; ?>';
				this.start = '';
				this.end = '';
				this.load();
			},
			money(v) {
				return Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
			},
			async del(id) {
				if (!confirm('<?php echo $lang_expenses_delete_confirm; ?>')) return;
				try {
					const res = await fetch(this.base + 'expenses/deleteExpenses?id=' + id, {
						headers: { 'X-Requested-With': 'XMLHttpRequest' }
					});
					const data = await res.json();
					if (data.success) {
						Kyahi.alert('success', data.message);
						this.load();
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
