<?php
    require_once 'includes/tailwind_header.php';
?>

<div class="w-full" x-data="todaySales()" x-init="load()">
	<div class="mb-6">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $lang_today_sales; ?></h1>
		<p class="mt-1 text-sm text-gray-500"><?php echo date('l, F j, Y'); ?></p>
	</div>

	<!-- Outlet cards -->
	<div class="mb-6 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
		<div role="button" tabindex="0" @click="select(0)" @keydown.enter="select(0)"
			:class="selected == 0 ? 'ring-2 ring-gray-900' : 'ring-1 ring-gray-200'"
			class="cursor-pointer rounded-xl bg-white p-4 text-left shadow-sm transition hover:shadow">
			<div class="flex items-start justify-between gap-2">
				<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $this->lang->line('all_outlets'); ?></div>
				<button type="button" @click.stop="toggle('grand_total_all')"
					:title="show.grand_total_all ? labels.hide : labels.show"
					:aria-label="show.grand_total_all ? labels.hide : labels.show"
					class="-mr-1 -mt-1 rounded-md p-1 opacity-60 hover:opacity-100">
					<svg x-show="!show.grand_total_all" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-4 w-4">
						<path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
						<path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
					</svg>
					<svg x-show="show.grand_total_all" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-4 w-4">
						<path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88" />
					</svg>
				</button>
			</div>
			<div class="mt-1 text-2xl font-bold text-gray-900" :class="show.grand_total_all ? '' : 'opacity-60'"><span x-text="amt('grand_total_all', grand_total_all)"></span></div>
			<?php if ($margin_visible) { ?>
			<div class="mt-0.5 text-[11px] font-semibold" :class="marginCls('grand_total_all', grand_margin)" x-text="show.grand_total_all ? (labels.margin + ': ' + currency + money(grand_margin) + ' (' + grand_margin_percent + '%)') : mask"></div>
			<?php } ?>
			<div class="mt-1 text-xs text-gray-500"><span x-text="totalOrders()"></span> <?php echo $this->lang->line('orders'); ?></div>
		</div>

		<template x-for="o in outlets" :key="o.id">
			<div role="button" tabindex="0" @click="select(o.id)" @keydown.enter="select(o.id)"
				:class="selected == o.id ? 'ring-2 ring-gray-900' : 'ring-1 ring-gray-200'"
				class="cursor-pointer rounded-xl bg-white p-4 text-left shadow-sm transition hover:shadow">
				<div class="flex items-start justify-between gap-2">
					<div class="text-xs font-medium uppercase tracking-wide text-gray-500" x-text="o.name"></div>
					<button type="button" @click.stop="toggle('outlet_' + o.id)"
						:title="show['outlet_' + o.id] ? labels.hide : labels.show"
						:aria-label="show['outlet_' + o.id] ? labels.hide : labels.show"
						class="-mr-1 -mt-1 rounded-md p-1 opacity-60 hover:opacity-100">
						<svg x-show="!show['outlet_' + o.id]" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-4 w-4">
							<path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
							<path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
						</svg>
						<svg x-show="show['outlet_' + o.id]" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-4 w-4">
							<path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88" />
						</svg>
					</button>
				</div>
				<div class="mt-1 text-2xl font-bold text-gray-900" :class="show['outlet_' + o.id] ? '' : 'opacity-60'"><span x-text="amt('outlet_' + o.id, o.total)"></span></div>
				<?php if ($margin_visible) { ?>
				<div class="mt-0.5 text-[11px] font-semibold" :class="marginCls('outlet_' + o.id, o.margin)" x-text="show['outlet_' + o.id] ? (labels.margin + ': ' + currency + money(o.margin) + ' (' + o.margin_percent + '%)') : mask"></div>
				<?php } ?>
				<div class="mt-1 text-xs text-gray-500"><span x-text="o.count"></span> <?php echo $this->lang->line('orders'); ?></div>
			</div>
		</template>
	</div>

	<?php
        // Summary totals — each amount stays masked until its own eye icon is clicked.
        $lang_show_value = $this->lang->line('show_value');
        $lang_hide_value = $this->lang->line('hide_value');

        $totals_cards = array(
            // Money actually received today (any sale, including old balances).
            array('key' => 'collected', 'label' => 'collected_today', 'card_cls' => 'rounded-xl bg-accent p-4 text-white shadow-sm', 'label_cls' => 'text-white/80', 'value_cls' => 'text-2xl font-bold', 'show' => 'totals.cash > 0 || totals.transfer > 0 || totals.pos_amount > 0'),
            // Sales recorded today.
            array('key' => 'total_amount', 'label' => 'total_amount', 'card_cls' => 'rounded-xl border border-gray-200 bg-white p-4 shadow-sm', 'label_cls' => 'text-gray-500', 'value_cls' => 'text-xl font-bold text-gray-900'),
            array('key' => 'discount', 'label' => 'discount', 'card_cls' => 'rounded-xl border border-gray-200 bg-white p-4 shadow-sm', 'label_cls' => 'text-gray-500', 'value_cls' => 'text-xl font-bold text-gray-900'),
            array('key' => 'cash', 'label' => 'cash', 'card_cls' => 'rounded-xl border border-gray-200 bg-white p-4 shadow-sm', 'label_cls' => 'text-gray-500', 'value_cls' => 'text-xl font-bold text-gray-900'),
            array('key' => 'pos_amount', 'label' => 'pos_amount', 'card_cls' => 'rounded-xl border border-gray-200 bg-white p-4 shadow-sm', 'label_cls' => 'text-gray-500', 'value_cls' => 'text-xl font-bold text-gray-900'),
            array('key' => 'transfer', 'label' => 'transfer_bank', 'card_cls' => 'rounded-xl border border-gray-200 bg-white p-4 shadow-sm', 'label_cls' => 'text-gray-500', 'value_cls' => 'text-xl font-bold text-gray-900'),
            array('key' => 'deposit', 'label' => 'deposit_used', 'card_cls' => 'rounded-xl border border-gray-200 bg-white p-4 shadow-sm', 'label_cls' => 'text-gray-500', 'value_cls' => 'text-xl font-bold text-gray-900'),
            array('key' => 'debit', 'label' => 'debit_unpaid', 'card_cls' => 'rounded-xl border border-gray-200 bg-white p-4 shadow-sm', 'label_cls' => 'text-gray-500', 'value_cls' => 'text-xl font-bold text-gray-900'),
            array('key' => 'returns', 'label' => 'total_return', 'card_cls' => 'rounded-xl border border-gray-200 bg-white p-4 shadow-sm', 'label_cls' => 'text-gray-500', 'value_cls' => 'text-xl font-bold text-gray-900'),
            array('key' => 'repayment', 'label' => 'repayments_received', 'card_cls' => 'rounded-xl border border-gray-200 bg-white p-4 shadow-sm', 'label_cls' => 'text-gray-500', 'value_cls' => 'text-xl font-bold text-gray-900'),
        );

        // Margin carries its own percentage line. It is shown whenever the day has
        // any sales, so a loss-making day is visible instead of silently hidden —
        // but only to the roles granted 'sales.gross_margin'.
        if ($margin_visible) {
            $totals_cards[] = array('key' => 'margin', 'label' => 'total_margin', 'card_cls' => 'rounded-xl border border-gray-200 bg-white p-4 shadow-sm', 'label_cls' => 'text-gray-500', 'value_cls' => 'text-xl font-bold text-gray-900', 'show' => 'totals.total_amount > 0', 'pct' => true);
        }
    ?>
	<!-- Summary cards -->
	<div class="mb-6 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-5">
		<?php foreach ($totals_cards as $card) { $card_key = $card['key']; ?>
		<div class="<?php echo $card['card_cls']; ?>" x-show="<?php echo isset($card['show']) ? $card['show'] : 'totals.' . $card_key . ' > 0'; ?>">
			<div class="flex items-start justify-between gap-2">
				<div class="text-xs font-medium uppercase tracking-wide <?php echo $card['label_cls']; ?>"><?php echo $this->lang->line($card['label']); ?></div>
				<button type="button" @click="toggle('<?php echo $card_key; ?>')"
					:title="show.<?php echo $card_key; ?> ? labels.hide : labels.show"
					:aria-label="show.<?php echo $card_key; ?> ? labels.hide : labels.show"
					class="-mr-1 -mt-1 rounded-md p-1 opacity-60 hover:opacity-100">
					<!-- eye: amount hidden, click to reveal -->
					<svg x-show="!show.<?php echo $card_key; ?>" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-4 w-4">
						<path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z" />
						<path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
					</svg>
					<!-- eye-slash: amount shown, click to hide -->
					<svg x-show="show.<?php echo $card_key; ?>" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-4 w-4">
						<path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88" />
					</svg>
				</button>
			</div>
			<div class="mt-1 <?php echo $card['value_cls']; ?>" :class="show.<?php echo $card_key; ?> ? '' : 'opacity-60'"><span<?php if (!empty($card['pct'])) { ?> class="font-semibold" :class="marginCls('<?php echo $card_key; ?>', totals.<?php echo $card_key; ?>)"<?php } ?> x-text="amt('<?php echo $card_key; ?>', totals.<?php echo $card_key; ?>)"></span></div>
			<?php if (!empty($card['pct'])) { ?>
			<div class="mt-0.5 text-[11px] font-semibold" :class="marginCls('<?php echo $card_key; ?>', totals.<?php echo $card_key; ?>)" x-text="show.<?php echo $card_key; ?> ? (totals.<?php echo $card_key; ?>_percent + '%') : mask"></div>
			<?php } ?>
		</div>
		<?php } ?>
	</div>

	<!-- What the two groups of figures mean. Without this line the page looks
	     wrong: money received today (including last month's balances being
	     settled) is not the same number as the sales recorded today. -->
	<p class="mb-4 -mt-3 text-[11px] leading-relaxed text-gray-400">
		<?php echo $this->lang->line('sales_vs_money_note'); ?>
	</p>

	<!-- Search + table -->
	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="flex flex-col gap-3 border-b border-gray-200 p-4 sm:flex-row sm:items-center sm:justify-between">
			<div class="flex flex-1 gap-2">
				<input type="text" x-model="search" @keydown.enter="load()"
					placeholder="<?php echo $this->lang->line('search_sales'); ?>"
					class="w-full max-w-sm rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
				<button type="button" @click="load()" class="rounded-lg bg-accent px-4 py-2 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $this->lang->line('search'); ?></button>
				<button type="button" @click="resetFilters()" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $this->lang->line('reset'); ?></button>
			</div>
			<a href="<?=base_url()?>sales/exportSales" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_export_to_excel; ?></a>
		</div>

<div x-show="loading" class="px-4 py-10 text-center text-gray-400"><?php echo $this->lang->line('loading'); ?></div>

		<div x-show="!loading" x-cloak class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_date; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_sale_id; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_type; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_outlets; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_customer; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_items; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_sub_total; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_tax; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_grand_total; ?></th>
						<?php if ($margin_visible) { ?>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('gross_margin'); ?></th>
						<?php } ?>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_action; ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<template x-for="r in rows" :key="r.id">
						<tr>
							<td class="whitespace-nowrap px-4 py-3 text-gray-900" x-text="r.datetime"></td>
							<td class="px-4 py-3 text-gray-900" x-text="r.id"></td>
							<td class="px-4 py-3 font-semibold">
        <span x-show="r.type_code == '1'" class="rounded bg-blue-100 px-2 py-0.5 text-xs font-semibold text-blue-700"><?php echo $this->lang->line('sale'); ?></span>
									<span x-show="r.type_code == '2'" class="rounded bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-700"><?php echo $this->lang->line('return'); ?></span>
							</td>
							<td class="px-4 py-3 text-gray-900" x-text="r.outlet_name"></td>
							<td class="px-4 py-3 text-gray-900" x-text="r.customer_name"></td>
							<td class="px-4 py-3 text-gray-900" x-text="r.total_items"></td>
							<td class="px-4 py-3 text-gray-900">₦<span x-text="money(r.subtotal)"></span></td>
							<td class="px-4 py-3 text-gray-900">₦<span x-text="money(r.tax)"></span></td>
							<td class="px-4 py-3 font-semibold text-gray-900">₦<span x-text="money(r.grandtotal)"></span></td>
							<?php if ($margin_visible) { ?>
							<td class="whitespace-nowrap px-4 py-3">
								<template x-if="r.margin !== null && r.margin !== undefined">
									<span class="font-semibold" :class="r.margin < 0 ? 'text-red-600' : 'text-green-600'">₦<span x-text="money(r.margin)"></span><span class="ml-1 text-xs font-normal text-gray-400" x-text="'(' + r.margin_percent + '%)'"></span></span>
								</template>
								<template x-if="r.margin === null || r.margin === undefined"><span class="text-gray-400">–</span></template>
							</td>
							<?php } ?>
							<td class="px-4 py-3">
								<div class="flex items-center gap-2">
									<button type="button" @click="printReceipt(r.id, r.type_code)" title="<?php echo $this->lang->line('print'); ?> <?php echo $this->lang->line('receipt'); ?>" class="rounded-md bg-gray-100 px-2.5 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-200"><?php echo $this->lang->line('print'); ?></button>
									<button x-show="canEdit && r.type_code == '1'" type="button" @click="editSale(r.id)" title="<?php echo $this->lang->line('edit'); ?> <?php echo $this->lang->line('sale_id'); ?>" class="rounded-md bg-amber-500 px-2.5 py-1.5 text-xs font-medium text-white hover:bg-amber-600"><?php echo $this->lang->line('edit'); ?></button>
									<button x-show="canDelete && r.type_code == '1'" type="button" @click="deleteSale(r.id)" title="<?php echo $this->lang->line('delete'); ?>" class="rounded-md bg-red-600 px-2.5 py-1.5 text-xs font-medium text-white hover:bg-red-500"><?php echo $this->lang->line('delete'); ?></button>
								</div>
							</td>
						</tr>
					</template>
					<tr x-show="!loading && rows.length === 0">
						<td colspan="<?php echo $margin_visible ? 11 : 10; ?>" class="px-4 py-8 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
					</tr>
				</tbody>
			</table>
		</div>
	</div>
</div>

<script>
	function todaySales() {
		return {
			base: '<?=base_url()?>',
			show: {
				grand_total_all: false,
				cash_at_hand: false,
				total_amount: false,
				discount: false,
				cash: false,
				pos_amount: false,
				transfer: false,
				deposit: false,
				debit: false,
				returns: false,
				repayment: false
			},
			currency: '₦',
			mask: '\u2022\u2022\u2022\u2022\u2022\u2022',
			labels: {
				show: <?php echo json_encode($this->lang->line('show_value')); ?>,
				hide: <?php echo json_encode($this->lang->line('hide_value')); ?>,
				margin: <?php echo json_encode($this->lang->line('gross_margin')); ?>
			},
			canDelete: <?php echo ($user_role < 2) ? 'true' : 'false'; ?>,
			canEdit: <?php echo ($user_role == '1') ? 'true' : 'false'; ?>,
			outlets: [],
			rows: [],
			totals: { discount: 0, total_amount: 0, debit: 0, returns: 0, cash: 0, transfer: 0, pos_amount: 0, pos: 0, deposit: 0, repayment: 0, cash_at_hand: 0, margin: 0, margin_percent: 0 },
			grand_total_all: 0,
			grand_margin: 0,
			grand_margin_percent: 0,
			selected: 0,
			search: '',
			loading: true,
			async load() {
				this.loading = true;
				const params = new URLSearchParams();
				if (this.selected) params.set('outlet_id', this.selected);
				if (this.search.trim()) params.set('search', this.search.trim());
				try {
					const res = await fetch(this.base + 'sales/list_sales_json?' + params.toString(), {
						headers: { 'X-Requested-With': 'XMLHttpRequest' }
					});
					const data = await res.json();
					if (data.success) {
						this.outlets = data.data.outlets || [];
						this.rows = data.data.rows || [];
						this.totals = data.data.totals || this.totals;
						this.grand_total_all = data.data.grand_total_all || 0;
						this.grand_margin = data.data.grand_margin || 0;
						this.grand_margin_percent = data.data.grand_margin_percent || 0;
					}
				} catch (e) { Kyahi.netError(e); }
				this.loading = false;
			},
			select(id) {
				this.selected = id;
				this.load();
			},
			resetFilters() {
				this.search = '';
				this.selected = 0;
				this.load();
			},
			totalOrders() {
				return this.outlets.reduce(function (s, o) { return s + (o.count || 0); }, 0);
			},
			amt(key, v) {
				return this.show[key] ? (this.currency + this.money(v)) : this.mask;
			},
			toggle(key) {
				this.show[key] = !this.show[key];
			},
			// Margin is green when it is profit and red when it is a loss; grey while masked.
			marginCls(key, v) {
				if (!this.show[key]) { return 'text-gray-500'; }
				return Number(v || 0) < 0 ? 'text-red-600' : 'text-green-600';
			},
			money(v) {
				return Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
			},
			printReceipt(id, type) {
				const url = type == '1' ? this.base + 'pos/view_invoice?id=' + id : this.base + 'returnorder/printReturn?return_id=' + id;
				window.open(url, '', 'width=380, height=550');
			},
			editSale(id) {
				window.location.href = this.base + 'pos/edit_sale?id=' + id;
			},
			deleteSale(id) {
				if (!confirm('Are you confirm to delete this Sale?')) return;
				window.location.href = this.base + 'sales/deleteSale?id=' + id;
			}
		};
	}
</script>

<?php
    require_once 'includes/alert.php';
    require_once 'includes/tailwind_footer.php';
?>