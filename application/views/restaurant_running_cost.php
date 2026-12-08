<?php
    require_once 'includes/tailwind_header.php';
    require_once 'includes/alert.php';

    // "Cost the day, not the plate."
    //
    // A kitchen cannot price one plate, so this screen never asks it to. It asks
    // the only answerable question: what did we spend today to cook at all?
    //
    // The CATEGORY IS THE ITEM — "Chicken 20,000" is the day's chicken spend.
    // Amount is the only field that matters; the note is a scribble in the margin.
    //
    // Every figure below comes from Constant_model, which is the single place that
    // defines sales, running cost and margin for the whole application.
    $boot_json = htmlspecialchars(json_encode($boot), ENT_QUOTES, 'UTF-8');
?>
<div class="w-full" x-data="runningCostApp(<?php echo $boot_json; ?>)" x-cloak>

	<!-- Heading + controls -->
	<div class="mb-4 flex flex-wrap items-start justify-between gap-3">
		<div class="min-w-0">
			<h1 class="text-2xl font-semibold text-gray-900"><?php echo $lang_running_cost; ?></h1>
			<p class="mt-1 max-w-xl text-sm text-gray-500"><?php echo $lang_running_cost_hint; ?></p>
		</div>
		<div class="flex w-full min-w-0 flex-wrap items-center gap-2 sm:w-auto">
			<?php if (count($outlets) > 1) { ?>
			<form action="<?=base_url()?>restaurant/running_cost" method="get" class="flex w-full min-w-0 items-center gap-2 sm:w-auto">
				<label class="shrink-0 text-sm text-gray-600"><?php echo $lang_outlet; ?></label>
				<select name="outlet" onchange="this.form.submit()"
					class="w-full min-w-0 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none sm:w-auto sm:max-w-xs">
					<?php foreach ($outlets as $o) { ?>
					<option value="<?php echo (int) $o->id; ?>" <?php if ((int) $o->id === (int) $outlet_id) { echo 'selected="selected"'; } ?>><?php echo htmlspecialchars($o->name); ?></option>
					<?php } ?>
				</select>
			</form>
			<?php } ?>
			<a href="<?=base_url()?>restaurant/report?outlet=<?php echo (int) $outlet_id; ?>"
				class="w-full rounded-lg border border-gray-300 px-4 py-2 text-center text-sm font-medium text-gray-700 hover:bg-gray-50 sm:w-auto"><?php echo $lang_running_cost_report; ?></a>
		</div>
	</div>

	<!-- Guardrail: money booked in Expenses under a running category is counted twice -->
	<?php if ($dupe_count > 0) { ?>
	<div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
		<?php echo $lang_expense_warning; ?>
		<span class="font-semibold"><?php echo $currency; ?> <?php echo number_format($dupe_total, 2); ?></span>
		<span class="text-amber-700">(<?php echo (int) $dupe_count; ?>)</span>
		<a href="<?=base_url()?>expenses/view" class="ms-2 font-medium underline"><?php echo $lang_expenses; ?></a>
	</div>
	<?php } ?>

	<!-- Today's picture: sales, what it cost, what is left -->
	<div class="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_sales; ?></div>
			<div class="mt-1 text-2xl font-bold text-gray-900"><?php echo $currency; ?> <span x-text="money(daySales())"></span></div>
			<div class="mt-0.5 text-xs text-gray-400" x-text="date"></div>
		</div>

		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_running_cost; ?></div>
			<div class="mt-1 text-2xl font-bold text-gray-900"><?php echo $currency; ?> <span x-text="money(total())"></span></div>
			<div class="mt-0.5 text-xs" x-text="entered ? '<?php echo $lang_entered; ?>' : '<?php echo $lang_not_entered; ?>'"
				:class="entered ? 'text-green-600' : 'text-amber-600'"></div>
		</div>

		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_margin; ?></div>
			<div class="mt-1 text-2xl font-bold" :class="margin() >= 0 ? 'text-green-700' : 'text-red-600'">
				<?php echo $currency; ?> <span x-text="money(margin())"></span>
			</div>
			<div class="mt-0.5 text-xs text-gray-400"><span x-text="marginPct()"></span>% <?php echo $lang_margin_percent; ?></div>
		</div>
	</div>

	<!-- The sheet -->
	<div class="rounded-xl border border-gray-200 bg-white shadow-sm">

		<div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-4 py-3">
			<div class="flex flex-wrap items-center gap-3">
				<label class="text-sm font-medium text-gray-700"><?php echo $lang_date; ?></label>
				<input type="date" x-model="date" @change="onDateChange()" :max="today"
					class="rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
				<button type="button" @click="date = today; onDateChange();"
					class="text-xs font-medium text-gray-500 underline hover:text-gray-800"><?php echo $lang_today_sales; ?></button>
			</div>
			<div class="text-xs text-gray-500">
				<?php echo $lang_running_cost_month; ?>:
				<span class="font-semibold text-gray-800"><?php echo $currency; ?> <span x-text="money(monthTotal)"></span></span>
				<span class="mx-1 text-gray-300">|</span>
				<span x-text="monthEntered"></span> <?php echo $lang_days_entered; ?>
			</div>
		</div>

		<!-- FIND AN ITEM — always here, never a popup and never a hidden menu.
		     Type a few letters, the matching items appear, tap one and it lands on the
		     sheet. The box clears itself so you can search straight away for the next
		     item: search, pick, amount, search, pick, amount. -->
		<div class="relative border-b border-gray-100 px-4 py-3" @click.outside="resultsOpen = false">
			<label for="rc-search" class="mb-1 block text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_running_cost_find; ?></label>
			<div class="relative">
				<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor"
					class="pointer-events-none absolute inset-y-0 start-3 my-auto h-4 w-4 text-gray-400">
					<path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" />
				</svg>
				<input id="rc-search" type="search" x-ref="search" x-model="query" autocomplete="off" enterkeyhint="done"
					@focus="resultsOpen = true"
					@input="resultsOpen = true; highlight = 0"
					@keydown.down.prevent="move(1)"
					@keydown.up.prevent="move(-1)"
					@keydown.enter.prevent="choose()"
					@keydown.escape="resultsOpen = false"
					placeholder="<?php echo $lang_running_cost_search_placeholder; ?>"
					class="w-full rounded-lg border border-gray-300 py-2.5 pe-3 ps-9 text-base focus:border-gray-500 focus:outline-none sm:text-sm" />
			</div>

			<div x-show="resultsOpen" x-cloak
				class="absolute inset-x-4 z-30 mt-1 max-h-72 overflow-auto rounded-lg border border-gray-200 bg-white shadow-lg">
				<template x-for="(c, i) in results()" :key="'r' + c.key">
					<button type="button" @click="pick(c)" @mouseenter="highlight = i"
						:class="highlight === i ? 'bg-gray-100' : ''"
						class="flex w-full items-center justify-between gap-3 px-4 py-3 text-start text-sm">
						<span class="truncate" :class="c.onSheet ? 'text-gray-400' : 'text-gray-800'" x-text="c.name"></span>
						<span x-show="c.onSheet" x-cloak class="shrink-0 text-xs font-semibold text-green-600">&check;</span>
					</button>
				</template>
				<p x-show="results().length === 0" class="px-4 py-4 text-sm text-gray-400"><?php echo $lang_no_match_found; ?></p>
			</div>
		</div>

		<div class="overflow-x-auto">
			<table class="w-full text-sm">
				<thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
					<tr>
						<th class="px-3 py-2 text-start font-medium sm:px-4"><?php echo $lang_category; ?></th>
						<th class="w-28 px-3 py-2 text-end font-medium sm:w-40 sm:px-4"><?php echo $lang_amount; ?></th>
						<th class="w-12 px-2 py-2 sm:w-16 sm:px-4"></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<template x-for="(l, i) in lines" :key="'l' + i">
						<tr>
							<td class="px-3 py-2.5 sm:px-4">
								<span class="block break-words text-gray-800" :class="l.category_id === '' ? 'italic text-gray-500' : ''" x-text="label(l)"></span>
							</td>
							<td class="px-3 py-2.5 sm:px-4">
								<input type="number" step="0.01" min="0" inputmode="decimal" x-model="l.amount"
									:data-amt="i" @keydown.enter.prevent="focusSearch()"
									class="w-full rounded-md border border-gray-300 px-2 py-2 text-end text-base focus:border-gray-500 focus:outline-none sm:text-sm" />
							</td>
							<td class="px-2 py-2.5 text-end sm:px-4">
								<button type="button" @click="removeLine(i)"
									class="rounded p-2 text-lg leading-none text-red-500 hover:bg-red-50 hover:text-red-700"
									aria-label="<?php echo $lang_delete; ?>">&times;</button>
							</td>
						</tr>
					</template>
					<tr x-show="lines.length === 0">
						<td colspan="3" class="px-4 py-8 text-center text-sm text-gray-400">
							<span x-show="categories.length === 0"><?php echo $lang_no_categories; ?></span>
							<span x-show="categories.length > 0"><?php echo $lang_running_cost_empty_hint; ?></span>
						</td>
					</tr>
				</tbody>
				<tfoot class="border-t border-gray-200 bg-gray-50">
					<tr>
						<td class="px-3 py-3 text-sm font-medium text-gray-700 sm:px-4"><?php echo $lang_total; ?></td>
						<td class="px-3 py-3 text-end text-base font-bold text-gray-900 sm:px-4" x-text="money(total())"></td>
						<td class="px-2 py-3 sm:px-4"></td>
					</tr>
				</tfoot>
			</table>
		</div>

		<div class="flex flex-col gap-2 border-t border-gray-100 px-4 py-3 sm:flex-row sm:flex-wrap sm:items-center sm:justify-between">
			<span x-show="entered" x-cloak class="order-2 sm:order-1">
				<button type="button" @click="clearDay()"
					class="w-full rounded-lg border border-red-200 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50 sm:w-auto"><?php echo $lang_clear; ?></button>
			</span>
			<button type="button" @click="save()" :disabled="saving"
				class="order-1 w-full rounded-lg bg-accent px-5 py-2.5 text-sm font-medium text-white hover:bg-accent-dark disabled:opacity-50 sm:order-2 sm:ms-auto sm:w-auto">
				<span x-show="!saving"><?php echo $lang_save; ?></span>
				<span x-show="saving">&hellip;</span>
			</button>
		</div>
	</div>
</div>

<script>
	function runningCostApp(boot) {
		return {
			base: '<?=base_url()?>',
			outletId: boot.outlet_id,
			today: boot.today,
			date: boot.date,
			entered: !!boot.entered,
			query: '',
			resultsOpen: false,
			highlight: 0,
			lines: [],
			categories: boot.categories || [],
			monthTotal: boot.month_total || 0,
			monthEntered: boot.month_entered || 0,
			daySales_: <?php echo (float) $day['net_sales']; ?>,
			saving: false,
			t: boot.t,

			init() {
				this.hydrate((boot.lines || []));
			},

			// Server lines come back with a numeric category id (or null for "unitemised");
			// the picker works in strings, so normalise once, here.
			hydrate(rows) {
				this.lines = (rows || []).map(function (r) {
					return {
						category_id: (r.category_id === null || r.category_id === undefined) ? '' : String(r.category_id),
						amount: (parseFloat(r.amount) || 0)
					};
				});
			},

			// The name shown on the row. The category IS the item, so there is nothing
			// else to show — no note, no quantity, no description.
			label(l) {
				if (l.category_id === '' || l.category_id === null) { return this.t.unitemised; }
				const hit = this.categories.find(function (c) { return String(c.id) === String(l.category_id); });
				return hit ? hit.name : this.t.unitemised;
			},

			has(id) {
				return this.lines.some(function (l) { return String(l.category_id) === String(id); });
			},

			/**
			 * What the search box offers. With nothing typed the whole list is shown in
			 * the kitchen's own order (what this outlet uses most, first), so an item is
			 * never hidden behind perfect spelling. Names that START with what was typed
			 * come before names that merely contain it, so the obvious match is the one
			 * Enter picks.
			 *
			 * "Unitemised" is always LAST: it is the honest line for a day the owner chose
			 * not to break down, but it must never be what Enter grabs by accident.
			 */
			results() {
				const q = (this.query || '').trim().toLowerCase();
				const self = this;
				const match = [];
				const starts = [];

				this.categories.forEach(function (c) {
					if (q === '') {
						match.push(c);
						return;
					}

					const name = c.name.toLowerCase();
					const at = name.indexOf(q);

					if (at === 0) {
						starts.push(c);
					} else if (at > 0) {
						match.push(c);
					}
				});

				const out = starts.concat(match).map(function (c) {
					return { key: String(c.id), id: String(c.id), name: c.name, onSheet: self.has(c.id) };
				});

				out.push({ key: 'none', id: '', name: this.t.unitemised, onSheet: this.has('') });

				return out;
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

			/**
			 * Add the picked item to the sheet. Picking something already on the sheet does
			 * not stack a second row — it jumps to that row instead, because two "Chicken"
			 * lines look like a mistake and quietly double the day.
			 */
			pick(c) {
				this.query = '';
				this.resultsOpen = false;
				this.highlight = 0;

				const id = String(c.id);
				const hit = this.lines.find(function (l) { return String(l.category_id) === id; });

				if (hit) {
					this.focusAmount(this.lines.indexOf(hit));
					return;
				}

				this.lines.push({ category_id: id, amount: '' });
				this.focusAmount(this.lines.length - 1);
			},

			focusAmount(i) {
				this.$nextTick(() => {
					const el = this.$root.querySelector('[data-amt="' + i + '"]');
					if (el) {
						el.focus();
						el.select();
						el.scrollIntoView({ block: 'nearest' });
					}
				});
			},

			// Enter on an amount goes back to the search box, so the next item can be
			// typed straight away without reaching for the mouse.
			focusSearch() {
				this.$nextTick(() => {
					const el = this.$refs.search;
					if (el) { el.focus(); el.select(); }
				});
			},

			removeLine(i) {
				this.lines.splice(i, 1);
			},

			total() {
				return this.lines.reduce(function (s, l) { return s + (parseFloat(l.amount) || 0); }, 0);
			},

			daySales() {
				return this.daySales_;
			},

			// Margin uses the total currently on screen, so the cashier sees the number
			// move as she types — before saving.
			margin() {
				return this.daySales_ - this.total();
			},

			marginPct() {
				if (this.daySales_ <= 0) { return '0.0'; }
				return ((this.margin() / this.daySales_) * 100).toFixed(1);
			},

			money(n) {
				return (parseFloat(n) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
			},

			async onDateChange() {
				if (!this.date) { return; }
				try {
					const res = await Kyahi.postJSON(this.base + 'restaurant/sheet_json', {
						outlet_id: this.outletId,
						date: this.date
					});
					if (!res || !res.success) {
						Kyahi.alert('error', (res && res.message) || this.t.failed);
						return;
					}
					const d = res.data;
					this.entered = !!d.entered;
					this.hydrate(d.lines || []);
					this.monthTotal = d.month_total || 0;
					this.monthEntered = d.month_entered || 0;
					this.categories = d.categories || this.categories;
					this.daySales_ = (d.day_sales === undefined) ? this.daySales_ : (parseFloat(d.day_sales) || 0);
					this.$nextTick(() => {
						history.replaceState({}, '', this.base + 'restaurant/running_cost?date=' + this.date + '&outlet=' + this.outletId);
					});
				} catch (e) {
					Kyahi.alert('error', this.t.generic_error);
				}
			},

			async save() {
				const payload = this.lines.filter(function (l) {
					return (parseFloat(l.amount) || 0) > 0;
				}).map(function (l) {
					return { category_id: l.category_id, amount: l.amount };
				});

				if (payload.length === 0 && this.entered) {
					if (!window.confirm(this.t.confirm)) { return; }
				}

				this.saving = true;
				try {
					const res = await Kyahi.postJSON(this.base + 'restaurant/save', {
						outlet_id: this.outletId,
						date: this.date,
						lines: payload
					});
					if (!res || !res.success) {
						Kyahi.alert('error', (res && res.message) || this.t.failed);
						return;
					}
					this.entered = !!res.data.entered;
					this.monthTotal = res.data.month_total || 0;
					if (res.data.month_entered !== undefined) { this.monthEntered = res.data.month_entered; }
					this.hydrate(payload);
					Kyahi.alert('success', res.message || this.t.saved);
				} catch (e) {
					Kyahi.alert('error', this.t.generic_error);
				} finally {
					this.saving = false;
				}
			},

			async clearDay() {
				if (!window.confirm(this.t.confirm)) { return; }

				this.saving = true;
				try {
					const res = await Kyahi.postJSON(this.base + 'restaurant/save', {
						outlet_id: this.outletId,
						date: this.date,
						lines: []
					});
					if (!res || !res.success) {
						Kyahi.alert('error', (res && res.message) || this.t.failed);
						return;
					}
					this.entered = false;
					this.hydrate([]);
					this.monthTotal = res.data.month_total || 0;
					if (res.data.month_entered !== undefined) { this.monthEntered = res.data.month_entered; }
					Kyahi.alert('success', res.message || this.t.cleared);
				} catch (e) {
					Kyahi.alert('error', this.t.generic_error);
				} finally {
					this.saving = false;
				}
			}
		};
	}
</script>

<?php
    require_once 'includes/tailwind_footer.php';
?>
