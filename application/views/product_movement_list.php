<?php
    require_once 'includes/tailwind_header.php';

    $productOptions = array(array('value' => '-', 'label' => $this->lang->line('all')));
    $productList = $this->Constant_model->getDataAll('products', 'name', 'ASC');
    foreach ($productList as $pr) {
        $productOptions[] = array('value' => $pr->code, 'label' => $pr->name.' ['.$pr->code.']');
    }

    $customerOptions = array(array('value' => '-', 'label' => $this->lang->line('all_customers')));
    $customerList = $this->Constant_model->getDataAll('customers', 'fullname', 'ASC');
    foreach ($customerList as $c) {
        $customerOptions[] = array('value' => (string) $c->id, 'label' => $c->fullname.(!empty($c->mobile) ? ' ['.$c->mobile.']' : ''));
    }
?>

<?php /*
    Product movement (F3.3).

    The whole report is meant to be read without scrolling on a desktop:

        title (with the period) · filters in one row
        four figures
        what moved, per product
        sale out (left)        stock in (right)   — each with its own scroll + totals

    On a phone the three panes (by product · sale out · stock in) become tabs.
    The figures come from reports/product_movement_json, which computes the totals
    from the very rows these tables render.
*/ ?>
<div class="flex w-full flex-col md:min-h-[calc(100dvh-6rem)]"
     x-data="productMovement()" x-init="init()" x-cloak>

    <?php /*       ---- title: the period is part of the heading, so a printout says what it is ----
    */ ?>
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-xs font-semibold uppercase tracking-widest text-gray-400"><?php echo $setting_site_name; ?></p>
            <h1 class="mt-0.5 text-xl font-bold text-gray-900 sm:text-2xl"><?php echo $lang_product_movement; ?></h1>
            <p class="mt-0.5 text-xs text-gray-500" data-testid="movement-range">
                <span x-text="startDate"></span> → <span x-text="endDate"></span>
                <span x-show="product !== '-'" x-cloak>· <span x-text="prodSearch"></span></span>
                <span x-show="customer !== '-'" x-cloak>· <span x-text="custSearch"></span></span>
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2 print:hidden">
            <button type="button" @click="window.print()"
                    class="inline-flex min-h-[44px] items-center rounded-lg border border-gray-300 bg-white px-4 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                <?php echo $lang_print; ?>
            </button>
        </div>
    </div>

    <?php /*       ---- filters: one row, the range chips at its end ----
    */ ?>
    <form method="get" action="<?php echo base_url(); ?>reports/product_movement" @submit.prevent="loadReport()"
          class="mb-4 rounded-xl border border-gray-200 bg-white p-3 shadow-sm print:hidden">
        <div class="flex flex-wrap items-end gap-2">
            <div class="min-w-[180px] flex-1">
                <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-gray-500" for="pm-product"><?php echo $lang_product; ?></label>
                <input id="pm-product" list="pm-products" x-model="prodSearch" autocomplete="off"
                       @change="pickProductByLabel()"
                       placeholder="<?php echo $lang_product_name; ?>"
                       class="min-h-[44px] w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-900 focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent-soft">
                <datalist id="pm-products">
                    <?php foreach ($productOptions as $p): ?>
                        <option value="<?php echo htmlspecialchars($p['label'], ENT_QUOTES, 'UTF-8'); ?>" data-code="<?php echo htmlspecialchars($p['value'], ENT_QUOTES, 'UTF-8'); ?>"></option>
                    <?php endforeach; ?>
                </datalist>
            </div>

            <div class="min-w-[170px] flex-1">
                <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-gray-500" for="pm-customer"><?php echo $lang_customer; ?></label>
                <select id="pm-customer" x-model="customer"
                        class="min-h-[44px] w-full rounded-lg border border-gray-300 bg-white px-3 text-sm text-gray-900 focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent-soft">
                    <?php foreach ($customerOptions as $c): ?>
                        <option value="<?php echo htmlspecialchars($c['value'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($c['label'], ENT_QUOTES, 'UTF-8'); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="w-[150px]">
                <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-gray-500" for="pm-from"><?php echo $lang_start_date; ?></label>
                <input id="pm-from" type="date" x-model="startDate"
                       class="min-h-[44px] w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-900 focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent-soft">
            </div>

            <div class="w-[150px]">
                <label class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-gray-500" for="pm-to"><?php echo $lang_end_date; ?></label>
                <input id="pm-to" type="date" x-model="endDate"
                       class="min-h-[44px] w-full rounded-lg border border-gray-300 px-3 text-sm text-gray-900 focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent-soft">
            </div>

            <button type="submit" :disabled="loading"
                    class="inline-flex min-h-[44px] items-center rounded-lg bg-accent px-4 text-sm font-semibold text-white hover:bg-accent-dark disabled:opacity-60">
                <?php echo $lang_get_report; ?>
            </button>

            <div class="ms-auto flex flex-wrap items-center gap-1.5 text-xs">
                <button type="button" @click="range('today')" class="rounded-md bg-gray-100 px-2.5 py-1.5 font-medium text-gray-700 hover:bg-gray-200"><?php echo $lang_today; ?></button>
                <button type="button" @click="range('7')" class="rounded-md bg-gray-100 px-2.5 py-1.5 font-medium text-gray-700 hover:bg-gray-200"><?php echo $lang_last_7_days; ?></button>
                <button type="button" @click="range('30')" class="rounded-md bg-gray-100 px-2.5 py-1.5 font-medium text-gray-700 hover:bg-gray-200"><?php echo $lang_last_30_days; ?></button>
                <button type="button" @click="range('month')" class="rounded-md bg-gray-100 px-2.5 py-1.5 font-medium text-gray-700 hover:bg-gray-200"><?php echo $lang_this_month; ?></button>
                <button type="button" @click="range('lastmonth')" class="rounded-md bg-gray-100 px-2.5 py-1.5 font-medium text-gray-700 hover:bg-gray-200"><?php echo $lang_last_month; ?></button>
            </div>
        </div>
    </form>

    <?php /*       ---- phone: one tab per pane ----
    */ ?>
    <div class="mb-2 grid grid-cols-3 gap-1 rounded-lg bg-gray-100 p-1" data-testid="movement-tabs">
        <button type="button" @click="pane = 'products'"
                class="min-h-[40px] rounded-md px-1 text-xs font-semibold leading-tight"
                :class="pane === 'products' ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500'"><?php echo $lang_by_product; ?></button>
        <button type="button" @click="pane = 'sale'"
                class="min-h-[40px] rounded-md px-1 text-xs font-semibold leading-tight"
                :class="pane === 'sale' ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500'"><?php echo $lang_sale_out; ?></button>
        <button type="button" @click="pane = 'stock'"
                class="min-h-[40px] rounded-md px-1 text-xs font-semibold leading-tight"
                :class="pane === 'stock' ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500'"><?php echo $lang_stock_in; ?></button>
    </div>

    <?php /*       ---- four figures: one row on a desktop ----
    */ ?>
    <div class="mb-4 grid grid-cols-2 gap-3 md:grid-cols-4">
        <div class="rounded-xl border border-gray-200 bg-white p-3 shadow-sm">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-500"><?php echo $lang_sale_out; ?></p>
            <p data-testid="kpi-sale-out" class="mt-1 text-xl font-semibold text-gray-900">
                <span x-text="fmtQty(summary.sale_out)">0</span> <span class="text-sm font-normal text-gray-500"><?php echo $lang_units; ?></span>
            </p>
            <p class="mt-0.5 text-[11px] text-gray-500"><span x-text="summary.sale_lines || 0"></span> <?php echo strtolower($lang_sales); ?></p>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-3 shadow-sm">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-500"><?php echo $lang_stock_in; ?></p>
            <p data-testid="kpi-stock-in" class="mt-1 text-xl font-semibold text-gray-900">
                <span x-text="fmtQty(summary.stock_in)">0</span> <span class="text-sm font-normal text-gray-500"><?php echo $lang_units; ?></span>
            </p>
            <p class="mt-0.5 text-[11px] text-gray-500"><?php echo $lang_current_qty; ?>: <span x-text="fmtQty(summary.current_qty)">0</span></p>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-3 shadow-sm">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-500"><?php echo $lang_sale_amount; ?></p>
            <p data-testid="kpi-sale-amount" class="mt-1 text-xl font-semibold text-gray-900" x-text="money(summary.sale_amount)"><?php echo $site_currency; ?> 0.00</p>
            <p class="mt-0.5 text-[11px] text-gray-500"><?php echo $lang_cost_amount; ?>: <span x-text="money(summary.cost_amount)"><?php echo $site_currency; ?> 0.00</span></p>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-3 shadow-sm">
            <p class="text-[11px] font-semibold uppercase tracking-wide text-gray-500"><?php echo $lang_gross_profit; ?></p>
            <p data-testid="kpi-margin" class="mt-1 text-xl font-semibold"
               :class="(summary.margin || 0) < 0 ? 'text-red-700' : 'text-emerald-700'"
               x-text="money(summary.margin)"><?php echo $site_currency; ?> 0.00</p>
            <p class="mt-0.5 text-[11px] text-gray-500"><span x-text="summary.margin_percent || 0">0</span>% <?php echo $lang_margin; ?></p>
        </div>
    </div>

    <?php /*       ---- what moved, per product ----
    */ ?>
    <section x-show="pane === 'products'" data-testid="pane-products"
             class="mb-3 flex min-h-0 flex-1 flex-col overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
        <div class="flex items-center justify-between gap-2 border-b border-gray-200 px-3 py-2">
            <h2 class="text-sm font-semibold text-gray-900"><?php echo $lang_by_product; ?></h2>
            <span class="text-[11px] text-gray-500" x-text="byProduct.length"></span>
        </div>
        <div class="min-h-0 flex-1 overflow-auto">
            <table class="min-w-[720px] w-full text-sm">
                <thead class="sticky top-0 z-10 bg-gray-50 text-[11px] uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-3 py-2 text-start font-semibold"><?php echo $lang_product_description; ?></th>
                        <th class="px-3 py-2 text-end font-semibold"><?php echo $lang_stock_in; ?></th>
                        <th class="px-3 py-2 text-end font-semibold"><?php echo $lang_sale_out; ?></th>
                        <th class="px-3 py-2 text-end font-semibold"><?php echo $lang_net; ?></th>
                        <th class="px-3 py-2 text-end font-semibold"><?php echo $lang_sale_amount; ?></th>
                        <th class="px-3 py-2 text-end font-semibold"><?php echo $lang_margin; ?></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <template x-for="row in byProduct" :key="row.code">
                        <tr data-testid="product-row">
                            <td class="px-3 py-2">
                                <span class="font-medium text-gray-900" x-text="row.product"></span>
                                <span class="ms-1 font-mono text-[11px] text-gray-400" x-text="'[' + row.code + ']'"></span>
                            </td>
                            <td class="px-3 py-2 text-end text-gray-700" x-text="fmtQty(row.in_qty)"></td>
                            <td class="px-3 py-2 text-end text-gray-700" x-text="fmtQty(row.out_qty)"></td>
                            <td class="px-3 py-2 text-end font-medium" :class="row.net_qty < 0 ? 'text-amber-700' : 'text-gray-700'" x-text="fmtQty(row.net_qty)"></td>
                            <td class="px-3 py-2 text-end text-gray-700" x-text="money(row.sale_amount)"></td>
                            <td class="px-3 py-2 text-end font-medium" :class="row.margin < 0 ? 'text-red-700' : 'text-gray-900'">
                                <span x-text="money(row.margin)"></span>
                                <span class="ms-1 text-[11px] text-gray-400" x-text="row.margin_percent + '%'"></span>
                            </td>
                        </tr>
                    </template>
                    <tr x-show="!loading && byProduct.length === 0">
                        <td colspan="7" class="px-3 py-6 text-center text-sm text-gray-400"><?php echo $lang_no_match_found; ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

    <?php /*       ---- the two flows, side by side ----
    */ ?>
    <?php /* the flows keep a readable floor, so a short window scrolls the page a little rather than the tables a lot */ ?>
    <div class="grid min-h-[200px] flex-1 grid-cols-1 gap-3">

        <section x-show="pane === 'sale'" data-testid="pane-sale"
                 class="flex min-h-0 flex-col overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
            <div class="flex items-center justify-between gap-2 border-b border-gray-200 px-3 py-2">
                <h2 class="text-sm font-semibold text-gray-900"><?php echo $lang_sale_out; ?></h2>
                <span class="text-[11px] text-gray-500" x-text="saleRows.length"></span>
            </div>
            <div class="min-h-0 flex-1 overflow-auto">
                <?php /*       Six columns, not seven: cost per line lives in the cards, and a table
       that needs horizontal scrolling to reach its own margin is not readable.
    */ ?>
                <table class="w-full text-sm">
                    <thead class="sticky top-0 z-10 bg-gray-50 text-[11px] uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-2.5 py-2 text-start font-semibold"><?php echo $lang_ordered_date; ?></th>
                            <th class="px-2.5 py-2 text-start font-semibold"><?php echo $lang_customer; ?></th>
                            <th class="px-2.5 py-2 text-start font-semibold"><?php echo $lang_product; ?></th>
                            <th class="px-2.5 py-2 text-end font-semibold"><?php echo $lang_qty; ?></th>
                            <th class="px-2.5 py-2 text-end font-semibold"><?php echo $lang_cost_amount; ?></th>
                            <th class="px-2.5 py-2 text-end font-semibold"><?php echo $lang_sale_amount; ?></th>
                            <th class="px-2.5 py-2 text-end font-semibold"><?php echo $lang_margin; ?></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <template x-for="row in saleRows" :key="row.id">
                            <tr data-testid="sale-row">
                                <td class="whitespace-nowrap px-2.5 py-2 text-gray-700" x-text="row.date"></td>
                                <td class="px-2.5 py-2 text-gray-700">
                                    <span class="block whitespace-nowrap" x-text="row.customer"></span>
                                    <span x-show="row.mobile" class="block text-[11px] text-gray-400" x-text="row.mobile"></span>
                                </td>
                                <td class="px-2.5 py-2 text-gray-700">
                                    <span class="whitespace-nowrap" x-text="row.product"></span>
                                    <span class="ms-1 font-mono text-[11px] text-gray-400" x-text="'[' + row.code + ']'"></span>
                                </td>
                                <td class="px-2.5 py-2 text-end text-gray-700" x-text="fmtQty(row.qty)"></td>
                                <td class="whitespace-nowrap px-2.5 py-2 text-end text-gray-700" x-text="money(row.cost_amount)"></td>
                                <td class="whitespace-nowrap px-2.5 py-2 text-end text-gray-700" x-text="money(row.sale_amount)"></td>
                                <td class="whitespace-nowrap px-2.5 py-2 text-end font-medium" :class="row.margin < 0 ? 'text-red-700' : 'text-gray-900'" x-text="money(row.margin)"></td>
                            </tr>
                        </template>
                        <tr x-show="!loading && saleRows.length === 0">
                            <td colspan="7" class="px-3 py-6 text-center text-sm text-gray-400"><?php echo $lang_no_match_found; ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="flex items-center justify-between gap-2 border-t border-gray-200 bg-white px-3 py-2 text-xs">
                <span class="text-gray-500"><?php echo $lang_total; ?></span>
                <span class="flex flex-wrap items-center gap-3 font-semibold text-gray-900">
                    <span data-testid="sale-total-qty"><span x-text="fmtQty(summary.sale_out)">0</span> <?php echo $lang_units; ?></span>
                    <span x-text="money(summary.cost_amount)"></span>
                    <span x-text="money(summary.sale_amount)"></span>
                    <span :class="(summary.margin || 0) < 0 ? 'text-red-700' : 'text-emerald-700'" x-text="money(summary.margin)"></span>
                </span>
            </div>
        </section>

        <section x-show="pane === 'stock'" data-testid="pane-stock"
                 class="flex min-h-0 flex-col overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
            <div class="flex items-center justify-between gap-2 border-b border-gray-200 px-3 py-2">
                <h2 class="text-sm font-semibold text-gray-900"><?php echo $lang_stock_in; ?></h2>
                <span class="text-[11px] text-gray-500" x-text="stockRows.length"></span>
            </div>
            <div class="min-h-0 flex-1 overflow-auto">
                <table class="w-full text-sm">
                    <thead class="sticky top-0 z-10 bg-gray-50 text-[11px] uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-2.5 py-2 text-start font-semibold"><?php echo $lang_ordered_date; ?></th>
                            <th class="px-2.5 py-2 text-start font-semibold"><?php echo $lang_product_description; ?></th>
                            <th class="px-2.5 py-2 text-end font-semibold"><?php echo $lang_qty; ?></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <template x-for="row in stockRows" :key="'s' + row.id">
                            <tr data-testid="stock-row">
                                <td class="whitespace-nowrap px-2.5 py-2 text-gray-700" x-text="row.date"></td>
                                <td class="px-2.5 py-2 text-gray-700">
                                    <span class="whitespace-nowrap" x-text="row.product"></span>
                                    <span class="ms-1 font-mono text-[11px] text-gray-400" x-text="'[' + row.code + ']'"></span>
                                </td>
                                <td class="px-2.5 py-2 text-end text-gray-700" x-text="fmtQty(row.qty)"></td>
                            </tr>
                        </template>
                        <tr x-show="!loading && stockRows.length === 0">
                            <td colspan="3" class="px-3 py-6 text-center text-sm text-gray-400"><?php echo $lang_no_match_found; ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="flex items-center justify-between gap-2 border-t border-gray-200 bg-white px-3 py-2 text-xs">
                <span class="text-gray-500"><?php echo $lang_total; ?></span>
                <span class="flex flex-wrap items-center gap-3 font-semibold text-gray-900">
                    <span><span x-text="fmtQty(summary.stock_in)">0</span> <?php echo $lang_units; ?></span>
                    <span x-text="money(stockCost)"></span>
                </span>
            </div>
        </section>
    </div>
</div>

<script>
	window.PM = {
		products: <?php echo json_encode($productOptions); ?>,
		customers: <?php echo json_encode($customerOptions); ?>,
		currency: <?php echo json_encode((string) $site_currency); ?>
	};
</script>

<script>
	function productMovement() {
		return {
			products: window.PM.products || [],
			customers: window.PM.customers || [],
			currency: window.PM.currency || '',
			product: '-',
			customer: '-',
			prodSearch: <?php echo json_encode($lang_all); ?>,
			custSearch: <?php echo json_encode($lang_all_customers); ?>,
			// Which of the three panes is on screen (they are tabs at every width).
			pane: 'products',
			startDate: Kyahi.dates.daysAgo(6),
			endDate: Kyahi.dates.today(),
			loading: false,
			loaded: false,
			saleRows: [],
			stockRows: [],
			byProduct: [],
			summary: {},
			stockCost: 0,

			init() {
				var saved = Kyahi.recallReport('product_movement');
				if (saved) { if (saved.start) { this.startDate = saved.start; } if (saved.end) { this.endDate = saved.end; } }
				this.loadReport();
			},

			range(kind) {
				const d = Kyahi.dates;
				if (kind === 'today') { this.startDate = d.today(); this.endDate = d.today(); }
				if (kind === '7') { this.startDate = d.daysAgo(6); this.endDate = d.today(); }
				if (kind === '30') { this.startDate = d.daysAgo(29); this.endDate = d.today(); }
				if (kind === 'month') { this.startDate = d.monthStart(); this.endDate = d.monthEnd(); }
				if (kind === 'lastmonth') { this.startDate = d.lastMonthStart(); this.endDate = d.lastMonthEnd(); }
				this.loadReport();
			},

			/**
			 * The product box is a datalist: typing narrows it, picking an entry
			 * fills it with "Name [CODE]". The code is what the endpoint filters on.
			 */
			pickProductByLabel() {
				const typed = (this.prodSearch || '').trim();
				const hit = this.products.find(function (p) { return p.label === typed; });
				const byCode = this.products.find(function (p) { return p.value === typed; });

				this.product = hit ? hit.value : (byCode ? byCode.value : '-');

				if (hit) { this.prodSearch = hit.label; }
			},

			money(value) {
				const n = Number(value || 0);

				return this.currency + ' ' + n.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
			},

			/** Quantities are counts, never currency — the legacy printed "N 45.00". */
			fmtQty(value) {
				const n = Number(value || 0);

				return Number.isInteger(n) ? String(n) : n.toFixed(2);
			},

			async loadReport() {
				this.loading = true;
				Kyahi.rememberReport('product_movement', { start: this.startDate, end: this.endDate });

				try {
					const qs = new URLSearchParams({
						start_date: this.startDate,
						end_date: this.endDate,
						paid: this.product,
						customer: this.customer
					});
					const res = await fetch('<?=base_url()?>reports/product_movement_json?' + qs.toString(), {
						headers: { 'X-Requested-With': 'XMLHttpRequest' }
					});
					const data = await res.json();

					if (data.success) {
						this.saleRows = (data.data && data.data.sale_rows) ? data.data.sale_rows : [];
						this.stockRows = (data.data && data.data.stock_rows) ? data.data.stock_rows : [];
						this.byProduct = (data.data && data.data.by_product) ? data.data.by_product : [];
						this.summary = (data.data && data.data.summary) ? data.data.summary : {};
						this.stockCost = this.stockRows.reduce(function (sum, row) { return sum + Number(row.cost_amount || 0); }, 0);
						this.loaded = true;
					} else {
						this.saleRows = [];
						this.stockRows = [];
						this.byProduct = [];
						this.summary = {};
						this.loaded = false;
						Kyahi.alert('error', data.message || Kyahi.msg('unknown'));
					}
				} catch (e) {
					this.saleRows = [];
					this.stockRows = [];
					this.byProduct = [];
					this.summary = {};
					this.loaded = false;
					Kyahi.netError(e);
				}

				this.loading = false;
			}
		};
	}
</script>

<?php
    require_once 'includes/alert.php';
    require_once 'includes/tailwind_footer.php';
?>
