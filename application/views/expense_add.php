<?php
    require_once 'includes/tailwind_header.php';

    // Low-friction expense entry — the same idea as the kitchen's running-cost sheet:
    // search the category, tap it, then the description and the amount.
    //
    // The field order is the order the money is thought about — what was it for, what
    // was it, how much — and nothing else is asked for. The category list comes from
    // Constant_model (this outlet's most-used first, kitchen items left out in
    // restaurant mode), so this screen and the report can never disagree about it.
    $boot = array(
        'categories' => $categories,
        'outlet'     => (!empty($user_outlet) && $user_outlet > 0) ? (string) $user_outlet : '',
        'date'       => date('Y-m-d'),
        'base'       => base_url(),
        'url'        => base_url() . 'expenses/insertNewExpenses',
        't'          => array(
            'need_category' => $lang_expenses_need_category,
            'need_amount'   => $lang_expenses_need_amount,
            'need_outlet'   => $lang_expenses_need_outlet,
            'need_date'     => $lang_expenses_need_date,
            'failed'        => $this->lang->line('expenses_save_failed'),
            'placeholder'   => $lang_expenses_category_placeholder,
            'change'        => $lang_expenses_change,
            'unitemised'    => '',
        ),
    );

    $boot_json = htmlspecialchars(json_encode($boot), ENT_QUOTES, 'UTF-8');
?>

<div class="w-full" x-data="expenseAdd(<?php echo $boot_json; ?>)" x-cloak>
	<div class="mb-6">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $lang_add_new_expenses; ?></h1>
	</div>

	<div class="rounded-xl border border-gray-200 bg-white shadow-sm">

		<!-- 1 · CATEGORY — find it and tap it. No dropdown to hunt through. -->
		<div class="relative border-b border-gray-100 px-4 py-4 sm:px-6" @click.outside="resultsOpen = false">
			<label for="exp-cat" class="mb-1 block text-sm font-medium text-gray-700">
				<?php echo $lang_expenses_category; ?> <span class="text-red-500">*</span>
			</label>

			<div class="relative">
				<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"
					class="pointer-events-none absolute inset-y-0 start-3 my-auto h-4 w-4 text-gray-400">
					<path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" />
				</svg>
				<input id="exp-cat" type="search" x-ref="search" x-model="query" autocomplete="off" enterkeyhint="done"
					@focus="resultsOpen = true"
					@input="resultsOpen = true; highlight = 0"
					@keydown.down.prevent="move(1)"
					@keydown.up.prevent="move(-1)"
					@keydown.enter.prevent="choose()"
					@keydown.escape="resultsOpen = false"
					:placeholder="categoryId ? t.change : t.placeholder"
					class="w-full rounded-lg border border-gray-300 py-2.5 pe-3 ps-9 text-base focus:border-gray-500 focus:outline-none sm:text-sm" />
			</div>

			<!-- What was picked. Clicking it away puts the search box back in charge. -->
			<template x-if="categoryId">
				<div class="mt-2 flex items-center gap-2">
					<span class="inline-flex items-center gap-2 rounded-full bg-accent px-3 py-1.5 text-sm font-medium text-white">
						<span x-text="categoryName"></span>
						<button type="button" @click="clearCategory()" class="text-lg leading-none text-gray-300 hover:text-white"
							aria-label="<?php echo $lang_expenses_change; ?>">&times;</button>
					</span>
				</div>
			</template>

			<div x-show="resultsOpen" x-cloak
				class="absolute inset-x-4 z-30 mt-1 max-h-72 overflow-auto rounded-lg border border-gray-200 bg-white shadow-lg sm:inset-x-6">
				<template x-for="(c, i) in results()" :key="'c' + c.id">
					<button type="button" @click="pick(c)" @mouseenter="highlight = i"
						:class="highlight === i ? 'bg-gray-100' : ''"
						class="flex w-full items-center justify-between gap-3 px-4 py-3 text-start text-sm">
						<span class="truncate text-gray-800" x-text="c.name"></span>
					</button>
				</template>
				<p x-show="results().length === 0" class="px-4 py-4 text-sm text-gray-400"><?php echo $lang_no_match_found; ?></p>
			</div>
		</div>

		<!-- 2 · WHAT IT WAS FOR, AND HOW MUCH -->
		<div class="border-b border-gray-100 px-4 py-4 sm:px-6">
			<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
				<div class="min-w-0">
					<label for="exp-reason" class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_expenses_description; ?></label>
					<input id="exp-reason" type="text" x-ref="reason" x-model="reason" maxlength="250"
						@keydown.enter.prevent="focusAmount()"
						class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-base focus:border-gray-500 focus:outline-none sm:text-sm" />
				</div>
				<div class="min-w-0">
					<label for="exp-amount" class="mb-1 block text-sm font-medium text-gray-700">
						<?php echo $lang_amount; ?> <span class="text-red-500">*</span>
					</label>
					<input id="exp-amount" type="number" step="0.01" min="0" inputmode="decimal" x-ref="amount" x-model="amount"
						@keydown.enter.prevent="submit()"
						class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-base focus:border-gray-500 focus:outline-none sm:text-sm" />
				</div>
			</div>
		</div>

		<!-- 3 · WHERE AND WHEN -->
		<div class="px-4 py-4 sm:px-6">
			<div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
				<div class="min-w-0">
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_outlets; ?> <span class="text-red-500">*</span></label>
					<select x-model="outlet"
						class="w-full min-w-0 rounded-lg border border-gray-300 px-3 py-2.5 text-base focus:border-gray-500 focus:outline-none sm:py-2 sm:text-sm">
						<option value=""><?php echo $lang_choose_outlet; ?></option>
						<?php
                            if ($user_role == 1) {
                                $outletData = $this->Constant_model->getDataOneColumnSortColumn('outlets', 'status', '1', 'name', 'ASC');
                            } else {
                                $outletData = $this->Constant_model->getDataOneColumn('outlets', 'id', "$user_outlet");
                            }
                            for ($u = 0; $u < count($outletData); ++$u) {
                                $outlet_id = $outletData[$u]->id;
                                $outlet_name = $outletData[$u]->name; ?>
						<option value="<?php echo $outlet_id; ?>"><?php echo $outlet_name; ?></option>
						<?php
                            }
                        ?>
					</select>
				</div>
				<div class="min-w-0">
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_date; ?> <span class="text-red-500">*</span></label>
					<input type="date" x-model="date"
						class="w-full rounded-lg border border-gray-300 px-3 py-2.5 text-base focus:border-gray-500 focus:outline-none sm:py-2 sm:text-sm" />
				</div>
				<div class="min-w-0">
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_file; ?> (<?php echo $lang_less_than; ?> 2MB)</label>
					<input type="file" x-ref="file" name="uploadFile"
						class="block w-full text-sm text-gray-600 file:mr-4 file:rounded-lg file:border-0 file:bg-gray-100 file:px-3 file:py-2 file:text-sm file:font-medium file:text-gray-700 hover:file:bg-gray-200" />
				</div>
			</div>
		</div>

		<div class="flex flex-col gap-2 border-t border-gray-100 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-6">
			<a href="<?=base_url()?>expenses/view"
				class="w-full rounded-lg border border-gray-300 px-4 py-2.5 text-center text-sm font-medium text-gray-700 hover:bg-gray-50 sm:w-auto"><?php echo $lang_back; ?></a>
			<button type="button" @click="submit()" :disabled="saving"
				class="w-full rounded-lg bg-accent px-5 py-2.5 text-sm font-medium text-white hover:bg-accent-dark disabled:opacity-50 sm:w-auto">
				<span x-show="!saving"><?php echo $lang_expenses_save_another; ?></span>
				<span x-show="saving"><?php echo $lang_expenses_saving; ?></span>
			</button>
		</div>
	</div>
</div>

<script>
	/**
	 * Expense entry: search the category, pick it, describe it, price it.
	 * The endpoint and the fields it posts are unchanged — only the way the person
	 * gets to them is new.
	 */
	function expenseAdd(boot) {
		return {
			base: boot.base,
			url: boot.url,
			outlet: boot.outlet,
			date: boot.date,
			reason: '',
			amount: '',
			categoryId: '',
			categoryName: '',
			query: '',
			resultsOpen: false,
			highlight: 0,
			categories: boot.categories || [],
			saving: false,
			t: boot.t,

			/** Prefix matches first, so the obvious one is what Enter takes. */
			results() {
				const q = (this.query || '').trim().toLowerCase();
				const starts = [];
				const holds = [];

				this.categories.forEach(function (c) {
					if (q === '') { holds.push(c); return; }
					const at = c.name.toLowerCase().indexOf(q);
					if (at === 0) { starts.push(c); }
					else if (at > 0) { holds.push(c); }
				});

				return starts.concat(holds);
			},

			move(step) {
				const n = this.results().length;
				if (n === 0) { return; }
				this.highlight = (this.highlight + step + n) % n;
			},

			choose() {
				const r = this.results();
				if (r.length === 0) { return; }
				this.pick(r[Math.min(this.highlight, r.length - 1)]);
			},

			pick(c) {
				this.categoryId = String(c.id);
				this.categoryName = c.name;
				this.query = '';
				this.resultsOpen = false;
				this.highlight = 0;
				this.focusReason();
			},

			clearCategory() {
				this.categoryId = '';
				this.categoryName = '';
				this.$nextTick(() => {
					const el = this.$refs.search;
					if (el) { el.focus(); }
				});
			},

			/** Category → description → amount, the order the money is thought about. */
			focusReason() {
				this.$nextTick(() => {
					const el = this.$refs.reason;
					if (el) { el.focus(); }
				});
			},

			focusAmount() {
				this.$nextTick(() => {
					const el = this.$refs.amount;
					if (el) { el.focus(); el.select(); }
				});
			},

			/**
			 * Save, then stay exactly here — same outlet, same date, empty fields — because a
			 * shop's expenses arrive in bunches. Back is how you leave when you are done.
			 */
			async submit() {
				if (!this.outlet) { Kyahi.alert('error', this.t.need_outlet); return; }
				if (!this.date) { Kyahi.alert('error', this.t.need_date); return; }
				if (!this.categoryId) { Kyahi.alert('error', this.t.need_category); this.$refs.search.focus(); return; }
				if (!String(this.amount).trim()) { Kyahi.alert('error', this.t.need_amount); this.focusAmount(); return; }

				this.saving = true;
				try {
					const fd = new FormData();
					fd.append('outlet', this.outlet);
					fd.append('date', this.date);
					fd.append('amount', this.amount);
					fd.append('reason', this.reason);
					fd.append('category', this.categoryId);
					if (this.$refs.file && this.$refs.file.files[0]) { fd.append('uploadFile', this.$refs.file.files[0]); }

					const res = await fetch(this.url, {
						method: 'POST',
						body: fd,
						headers: { 'X-Requested-With': 'XMLHttpRequest' }
					});
					const data = await res.json();

					if (!data.success) {
						Kyahi.alert('error', data.message || this.t.failed);
						return;
					}

					this.reason = '';
					this.amount = '';
					this.categoryId = '';
					this.categoryName = '';
					this.query = '';
					if (this.$refs.file) { this.$refs.file.value = ''; }
					Kyahi.alert('success', data.message);
					this.$nextTick(() => { if (this.$refs.search) { this.$refs.search.focus(); } });
				} catch (e) {
					Kyahi.alert('error', this.t.failed);
				} finally {
					this.saving = false;
				}
			}
		};
	}
</script>

<?php
    require_once 'includes/alert.php';
    require_once 'includes/tailwind_footer.php';
?>
