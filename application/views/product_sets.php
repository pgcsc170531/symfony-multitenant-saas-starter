<?php
    require_once 'includes/tailwind_header.php';
    require_once 'includes/alert.php';

    // A set owns no stock and no price — availability is derived on every read by
    // Constant_model::sets_for_outlet(), the same call the POS tiles use, so this
    // office view and the till can never disagree.
    $settingRow = $this->db->get_where('site_setting')->row();
    $cur = $this->Constant_model->currency_symbol(isset($settingRow->currency) ? $settingRow->currency : '');

    $n_sellable  = 0;
    $n_attention = 0;
    $n_disabled  = 0;

    foreach ($sets as $s) {
        if ((int) $s['status'] !== 1) {
            $n_disabled++;
        } elseif ($s['sellable']) {
            $n_sellable++;
        } else {
            $n_attention++;
        }
    }

    $money = function ($n) {
        return number_format((float) $n, 2);
    };
?>
<div class="w-full" x-data="setsApp()" x-cloak>

	<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
		<div>
			<h1 class="text-2xl font-semibold text-gray-900"><?php echo $lang_collection_sets; ?></h1>
			<p class="mt-1 text-sm text-gray-500"><?php echo $lang_set_not_a_product; ?></p>
		</div>
		<div class="flex flex-wrap items-center gap-2">
			<?php if (count($outlets) > 1) { ?>
			<form action="<?=base_url()?>products/sets" method="get" class="flex items-center gap-2">
				<label class="text-sm text-gray-600"><?php echo $lang_outlet; ?></label>
				<select name="outlet" onchange="this.form.submit()"
					class="rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
					<?php foreach ($outlets as $o) { ?>
					<option value="<?php echo (int) $o->id; ?>" <?php if ((int) $o->id === (int) $view_outlet) { echo 'selected="selected"'; } ?>><?php echo htmlspecialchars($o->name); ?></option>
					<?php } ?>
				</select>
			</form>
			<?php } ?>
			<?php if ($can_manage) { ?>
			<button type="button" @click="openEditor(0)"
				class="rounded-lg bg-accent px-4 py-2 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $lang_add_set; ?></button>
			<?php } ?>
		</div>
	</div>

	<!-- Health strip: how many sets we actually have, at a glance -->
	<div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_sets_sellable; ?></div>
			<div class="mt-1 text-2xl font-bold text-green-700"><?php echo $n_sellable; ?></div>
		</div>
		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_sets_attention; ?></div>
			<div class="mt-1 text-2xl font-bold <?php echo $n_attention > 0 ? 'text-amber-600' : 'text-gray-900'; ?>"><?php echo $n_attention; ?></div>
		</div>
		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_sets_disabled; ?></div>
			<div class="mt-1 text-2xl font-bold text-gray-500"><?php echo $n_disabled; ?></div>
		</div>
	</div>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_set_name; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_set_members; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_sets_available; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_status; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_why_not; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_action; ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
				<?php if (count($sets) > 0) { foreach ($sets as $s) {
					$disabled = ((int) $s['status'] !== 1);
				?>
					<tr class="<?php echo $disabled ? 'bg-gray-50' : ''; ?>">
						<td class="px-4 py-3 align-top">
							<div class="font-semibold text-gray-900"><?php echo htmlspecialchars($s['name']); ?></div>
							<div class="mt-0.5 text-xs text-gray-500">
								<?php echo htmlspecialchars($s['code']); ?>
								<?php if (!empty($s['category_name'])) { ?>· <?php echo htmlspecialchars($s['category_name']); ?><?php } ?>
							</div>
							<div class="mt-1 text-xs text-gray-500">
								<?php echo $cur; ?> <?php echo $money($s['retail_total']); ?> <?php echo $lang_total; ?>
							</div>

							<!-- Expand: which member is holding the set back, and by how much -->
							<details class="mt-2">
								<summary class="cursor-pointer text-xs font-medium text-blue-700 hover:text-blue-900">
									<?php echo $lang_set_members; ?> (<?php echo count($s['members']); ?>)
								</summary>
								<table class="mt-2 w-full text-xs">
									<thead>
										<tr class="text-left text-gray-500">
											<th class="py-1 pe-2 font-medium"><?php echo $lang_name; ?></th>
											<th class="py-1 pe-2 font-medium"><?php echo $lang_required_per_set; ?></th>
											<th class="py-1 pe-2 font-medium"><?php echo $lang_in_stock; ?></th>
											<th class="py-1 pe-2 font-medium"><?php echo $lang_sets_supported; ?></th>
											<th class="py-1 font-medium"><?php echo $lang_shortfall; ?></th>
										</tr>
									</thead>
									<tbody>
									<?php foreach ($s['members'] as $m) { ?>
										<tr class="border-t border-gray-100">
											<td class="py-1 pe-2 text-gray-800">
												<?php echo htmlspecialchars($m['name']); ?>
												<span class="text-gray-400">(<?php echo htmlspecialchars($m['pcode']); ?>)</span>
												<?php if (!$m['active']) { ?>
												<span class="ms-1 rounded bg-red-100 px-1 text-red-700"><?php echo $lang_inactive; ?></span>
												<?php } ?>
											</td>
											<td class="py-1 pe-2 text-gray-700"><?php echo (int) $m['required_qty']; ?></td>
											<td class="py-1 pe-2 <?php echo $m['short'] > 0 ? 'font-semibold text-red-600' : 'text-gray-700'; ?>"><?php echo (int) $m['in_stock']; ?></td>
											<td class="py-1 pe-2 text-gray-700"><?php echo (int) $m['sets_supported']; ?></td>
											<td class="py-1 <?php echo $m['short'] > 0 ? 'font-semibold text-red-600' : 'text-gray-400'; ?>">
												<?php echo $m['short'] > 0 ? (int) $m['short'] : '—'; ?>
											</td>
										</tr>
									<?php } ?>
									</tbody>
								</table>
							</details>
						</td>

						<td class="px-4 py-3 align-top text-gray-700"><?php echo count($s['members']); ?></td>

						<td class="px-4 py-3 align-top">
							<span class="text-lg font-bold <?php echo $s['sellable'] ? 'text-gray-900' : 'text-red-600'; ?>">
								<?php echo (int) $s['sets_available']; ?>
							</span>
						</td>

						<td class="px-4 py-3 align-top">
							<?php if ($disabled) { ?>
							<span class="rounded-md bg-gray-200 px-2 py-0.5 text-xs font-medium text-gray-700"><?php echo $lang_disabled; ?></span>
							<?php } elseif ($s['sellable']) { ?>
							<span class="rounded-md bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800"><?php echo $lang_sellable; ?></span>
							<?php } else { ?>
							<span class="rounded-md bg-red-100 px-2 py-0.5 text-xs font-medium text-red-700"><?php echo $lang_not_sellable; ?></span>
							<?php } ?>
						</td>

						<td class="px-4 py-3 align-top text-gray-700">
							<?php echo !empty($s['reason']) ? htmlspecialchars($s['reason']) : '—'; ?>
						</td>

						<td class="px-4 py-3 align-top">
							<?php if ($can_manage) { ?>
							<div class="flex flex-wrap items-center gap-2">
								<button type="button" @click="openEditor(<?php echo (int) $s['id']; ?>)"
									class="rounded-md border border-gray-300 px-2.5 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_fix_set; ?></button>

								<button type="button" @click="toggleSet(<?php echo (int) $s['id']; ?>, <?php echo $disabled ? 1 : 0; ?>)"
									class="rounded-md border border-gray-300 px-2.5 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50"><?php echo $disabled ? $lang_enable : $lang_disable; ?></button>

								<button type="button" @click="deleteSet(<?php echo (int) $s['id']; ?>, '<?php echo addslashes(htmlspecialchars($s['name'], ENT_QUOTES)); ?>')"
									class="rounded-md border border-red-200 px-2.5 py-1 text-xs font-medium text-red-600 hover:bg-red-50"><?php echo $lang_delete; ?></button>
							</div>
							<?php } else { ?>
							<span class="text-xs text-gray-400">—</span>
							<?php } ?>
						</td>
					</tr>
				<?php } } else { ?>
					<tr>
						<td colspan="6" class="px-4 py-8 text-center text-gray-400"><?php echo $lang_no_sets; ?></td>
					</tr>
				<?php } ?>
				</tbody>
			</table>
		</div>
	</div>

	<!-- ===================== Editor ===================== -->
	<div x-show="editorOpen" x-cloak class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/40 p-4">
		<div class="mt-6 w-full max-w-3xl rounded-xl bg-white shadow-xl" @click.outside="editorOpen = false">

			<div class="flex items-center justify-between border-b border-gray-100 px-5 py-3">
				<h2 class="text-base font-semibold text-gray-900"
					x-text="form.id > 0 ? '<?php echo addslashes($lang_fix_set); ?>' : '<?php echo addslashes($lang_add_set); ?>'"></h2>
				<button type="button" @click="editorOpen = false" class="text-xl leading-none text-gray-400 hover:text-gray-700">&times;</button>
			</div>

			<div class="grid grid-cols-1 gap-4 px-5 py-4 sm:grid-cols-2">
				<div class="sm:col-span-2">
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_set_name; ?></label>
					<input type="text" x-model="form.name" @input="syncCode()" maxlength="255"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_set_code; ?></label>
					<input type="text" x-model="form.code" @input="codeTouched = true" maxlength="50"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm uppercase focus:border-gray-500 focus:outline-none" />
					<p class="mt-1 text-xs text-gray-500"><?php echo $lang_set_code_hint; ?></p>
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_category; ?> <span class="text-gray-400">(<?php echo $lang_optional; ?>)</span></label>
					<select x-model="form.category"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
						<option value="">—</option>
						<?php foreach ($categories as $c) { ?>
						<option value="<?php echo (int) $c['id']; ?>"><?php echo htmlspecialchars($c['name']); ?></option>
						<?php } ?>
					</select>
				</div>
				<div class="sm:col-span-2">
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_description; ?> <span class="text-gray-400">(<?php echo $lang_optional; ?>)</span></label>
					<input type="text" x-model="form.description" maxlength="255"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_status; ?></label>
					<select x-model="form.status"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
						<option value="1"><?php echo $lang_enable; ?></option>
						<option value="0"><?php echo $lang_disable; ?></option>
					</select>
				</div>
			</div>

			<!-- Member picker -->
			<div class="border-t border-gray-100 px-5 py-4">
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_set_members; ?></label>

				<div class="relative">
					<input type="text" x-model="search" @input.debounce.300ms="findProducts()"
						placeholder="<?php echo $lang_search_product; ?>"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />

					<div x-show="results.length > 0" x-cloak
						class="absolute z-10 mt-1 max-h-64 w-full overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-lg">
						<template x-for="p in results" :key="p.code">
							<button type="button" @click="addMember(p)"
								class="flex w-full items-center justify-between px-3 py-2 text-left text-sm hover:bg-gray-50">
								<span>
									<span class="font-medium text-gray-800" x-text="p.name"></span>
									<span class="text-gray-400" x-text="'(' + p.code + ')'"></span>
								</span>
								<span class="text-xs text-gray-500">
									<?php echo $cur; ?> <span x-text="money(p.price)"></span>
									· <?php echo $lang_in_stock; ?>: <span x-text="p.in_stock"></span>
								</span>
							</button>
						</template>
					</div>
				</div>

				<div class="mt-3 overflow-hidden rounded-lg border border-gray-200">
					<table class="min-w-full divide-y divide-gray-200 text-sm">
						<thead class="bg-gray-50 text-left">
							<tr>
								<th class="px-3 py-2 font-medium text-gray-600"><?php echo $lang_name; ?></th>
								<th class="w-24 px-3 py-2 font-medium text-gray-600"><?php echo $lang_qty; ?></th>
								<th class="w-28 px-3 py-2 font-medium text-gray-600"><?php echo $lang_in_stock; ?></th>
								<th class="w-28 px-3 py-2 font-medium text-gray-600"><?php echo $lang_sets_supported; ?></th>
								<th class="w-16 px-3 py-2 font-medium text-gray-600"><?php echo $lang_action; ?></th>
							</tr>
						</thead>
						<tbody class="divide-y divide-gray-100">
							<template x-for="(m, i) in members" :key="m.pcode">
								<tr>
									<td class="px-3 py-2">
										<div class="font-medium text-gray-800" x-text="m.name"></div>
										<div class="text-xs text-gray-400" x-text="m.pcode"></div>
									</td>
									<td class="px-3 py-2">
										<input type="number" min="1" step="1" x-model.number="m.qty"
											class="w-20 rounded-md border border-gray-300 px-2 py-1 text-sm focus:border-gray-500 focus:outline-none" />
									</td>
									<td class="px-3 py-2 text-gray-700" x-text="m.in_stock"></td>
									<td class="px-3 py-2" :class="memberSets(m) > 0 ? 'text-gray-700' : 'font-semibold text-red-600'" x-text="memberSets(m)"></td>
									<td class="px-3 py-2">
										<button type="button" @click="removeMember(i)" class="text-xs font-medium text-red-600 hover:text-red-800"><?php echo $lang_delete; ?></button>
									</td>
								</tr>
							</template>
							<tr x-show="members.length === 0">
								<td colspan="5" class="px-3 py-4 text-center text-xs text-gray-400"><?php echo $lang_add_member; ?></td>
							</tr>
						</tbody>
					</table>
				</div>

				<div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-sm">
					<div class="text-gray-600">
						<?php echo $lang_total; ?>: <?php echo $cur; ?> <span class="font-semibold" x-text="money(setTotal())"></span>
					</div>
					<div class="text-gray-600">
						<?php echo $lang_sets_available; ?>:
						<span class="font-semibold" :class="setsAvailable() > 0 ? 'text-green-700' : 'text-red-600'" x-text="setsAvailable()"></span>
					</div>
				</div>
			</div>

			<div class="flex items-center justify-end gap-2 border-t border-gray-100 px-5 py-3">
				<button type="button" @click="editorOpen = false"
					class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_cancel; ?></button>
				<button type="button" @click="save()" :disabled="saving"
					class="rounded-lg bg-accent px-4 py-2 text-sm font-medium text-white hover:bg-accent-dark disabled:opacity-50">
					<span x-show="!saving"><?php echo $lang_submit; ?></span>
					<span x-show="saving">…</span>
				</button>
			</div>
		</div>
	</div>
</div>

<script>
	function setsApp() {
		return {
			editorOpen: false,
			saving: false,
			codeTouched: false,
			base: '<?=base_url()?>',
			outletId: '<?php echo (int) $view_outlet; ?>',
			form: { id: 0, name: '', code: '', description: '', category: '', status: 1 },
			members: [],
			search: '',
			results: [],

			async openEditor(id) {
				this.editorOpen = true;
				this.members = [];
				this.search = '';
				this.results = [];
				this.codeTouched = (id > 0);
				this.form = { id: 0, name: '', code: '', description: '', category: '', status: 1 };

				try {
					const res = await Kyahi.postJSON(this.base + 'products/set_json', { id: id || 0, outlet_id: this.outletId });
					if (!res || !res.success) { Kyahi.alert('error', (res && res.message) || 'Could not load the set.'); return; }

					const s = res.data.set;
					this.form = {
						id: s.id,
						name: s.name || '',
						code: s.code || '',
						description: s.description || '',
						category: s.category || '',
						status: (String(s.status) === '0') ? 0 : 1
					};
					this.members = (s.members || []).map(function (m) {
						return { pcode: m.pcode, name: m.name, qty: parseInt(m.qty, 10) || 1, in_stock: m.in_stock, retail: m.retail };
					});
				} catch (e) { Kyahi.netError(e); }
			},

			// The code is suggested from the name until the user edits it themselves.
			syncCode() {
				if (this.form.id > 0 || this.codeTouched) { return; }
				const slug = (this.form.name || '').toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 12);
				this.form.code = slug ? ('SET-' + slug) : '';
			},

			async findProducts() {
				const term = (this.search || '').trim();
				if (term.length < 2) { this.results = []; return; }

				try {
					const res = await Kyahi.postJSON(this.base + 'products/set_product_search', { term: term, outlet_id: this.outletId });
					this.results = (res && res.success && res.data) ? (res.data.products || []) : [];
				} catch (e) {
					this.results = [];
				}
			},

			addMember(p) {
				const hit = this.members.find(function (m) { return m.pcode === p.code; });
				if (hit) { hit.qty = (parseInt(hit.qty, 10) || 0) + 1; }
				else { this.members.push({ pcode: p.code, name: p.name, qty: 1, in_stock: p.in_stock, retail: p.price }); }
				this.search = '';
				this.results = [];
			},

			removeMember(i) { this.members.splice(i, 1); },

			money(n) {
				return (parseFloat(n) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
			},

			setTotal() {
				return this.members.reduce(function (s, m) { return s + (parseFloat(m.retail) || 0) * (parseInt(m.qty, 10) || 0); }, 0);
			},

			memberSets(m) {
				const qty = parseInt(m.qty, 10) || 0;
				if (qty < 1) { return 0; }
				return Math.floor((parseFloat(m.in_stock) || 0) / qty);
			},

			setsAvailable() {
				if (this.members.length === 0) { return 0; }
				return Math.min.apply(null, this.members.map(m => this.memberSets(m)));
			},

			async save() {
				if (!this.form.name.trim()) { Kyahi.alert('error', 'Please give the set a name.'); return; }
				if (this.members.length === 0) { Kyahi.alert('error', 'Add at least one item to the set.'); return; }

				this.saving = true;
				try {
					const res = await Kyahi.postJSON(this.base + 'products/set_save', {
						id: this.form.id,
						name: this.form.name,
						code: this.form.code,
						description: this.form.description,
						category: this.form.category,
						status: this.form.status,
						member_code: this.members.map(m => m.pcode),
						member_qty: this.members.map(m => m.qty)
					});

					if (res && res.success) {
						this.editorOpen = false;
						Kyahi.alertAndReload('success', res.message);
					} else {
						Kyahi.alert('error', (res && res.message) || 'Could not save the set.');
					}
				} catch (e) { Kyahi.netError(e); } finally {
					this.saving = false;
				}
			},

			async toggleSet(id, status) {
				try {
					const res = await Kyahi.postJSON(this.base + 'products/set_toggle', { id: id, status: status });
					if (res && res.success) { Kyahi.alertAndReload('success', res.message); }
					else { Kyahi.alert('error', (res && res.message) || 'Could not update the set.'); }
				} catch (e) { Kyahi.netError(e); }
			},

			async deleteSet(id, name) {
				if (!window.confirm('Delete the set "' + name + '"?\n\nSales already made keep their record. To stop selling it but keep it, use Disable instead.')) { return; }

				try {
					const res = await Kyahi.postJSON(this.base + 'products/set_delete', { id: id });
					if (res && res.success) { Kyahi.alertAndReload('success', res.message); }
					else { Kyahi.alert('error', (res && res.message) || 'Could not delete the set.'); }
				} catch (e) { Kyahi.netError(e); }
			}
		};
	}
</script>

<?php
    require_once 'includes/tailwind_footer.php';
?>
