<?php
    require_once 'includes/tailwind_header.php';

    $productOptions = array(array('value' => '-', 'label' => 'All'));
    $productList = $this->Constant_model->getDataAll('products', 'name', 'ASC');
    foreach ($productList as $pr) {
        $productOptions[] = array('value' => $pr->code, 'label' => $pr->name.' ['.$pr->code.']');
    }

    $customerOptions = array(array('value' => '-', 'label' => 'All Customers'));
    $customerList = $this->Constant_model->getDataAll('customers', 'fullname', 'ASC');
    foreach ($customerList as $c) {
        $customerOptions[] = array('value' => (string) $c->id, 'label' => $c->fullname.(!empty($c->mobile) ? ' ['.$c->mobile.']' : ''));
    }
?>

<div class="w-full" x-data="productMovement()" x-cloak>
	<div class="mb-6 text-center">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $setting_site_name; ?></h1>
		<h2 class="mt-1 text-lg font-semibold uppercase text-gray-500">Product Movement</h2>
	</div>

	<!-- Filters -->
	<div class="mb-6 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
		<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700">Product</label>
				<div class="relative" @click.outside="showProd = false">
					<input type="text" x-model="prodSearch" @input="showProd = true" @focus="prodSearch = ''; showProd = true"
						placeholder="Search product..." class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
					<div x-show="showProd" x-cloak class="absolute z-20 mt-1 max-h-56 w-full overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-xl">
						<template x-for="p in filteredProducts()" :key="p.value">
							<button type="button" @click="pickProduct(p)" class="block w-full border-b border-gray-100 px-3 py-2 text-left text-sm last:border-0 hover:bg-gray-100">
								<span x-text="p.label"></span>
							</button>
						</template>
						<div x-show="filteredProducts().length === 0" class="px-3 py-2 text-sm text-gray-400">No match found</div>
					</div>
				</div>
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700">Customer</label>
				<div class="relative" @click.outside="showCust = false">
					<input type="text" x-model="custSearch" @input="showCust = true" @focus="custSearch = ''; showCust = true"
						placeholder="Search customer..." class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
					<div x-show="showCust" x-cloak class="absolute z-20 mt-1 max-h-56 w-full overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-xl">
						<template x-for="c in filteredCustomers()" :key="c.value">
							<button type="button" @click="pickCustomer(c)" class="block w-full border-b border-gray-100 px-3 py-2 text-left text-sm last:border-0 hover:bg-gray-100">
								<span x-text="c.label"></span>
							</button>
						</template>
						<div x-show="filteredCustomers().length === 0" class="px-3 py-2 text-sm text-gray-400">No match found</div>
					</div>
				</div>
			</div>
			<div>
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_start_date; ?></label>
				<input type="date" x-model="startDate" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
			</div>
			<div class="flex items-end gap-2">
				<div class="flex-1">
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_end_date; ?></label>
					<input type="date" x-model="endDate" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
				</div>
				<button type="button" @click="loadReport()" :disabled="loading"
					class="rounded-lg bg-accent px-4 py-2.5 text-sm font-semibold text-white hover:bg-accent-dark disabled:opacity-70">
					<span class="inline-flex items-center justify-center gap-2">
						<svg x-show="loading" x-cloak class="h-4 w-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path></svg>
						<span><?php echo $lang_get_report; ?></span>
					</span>
				</button>
			</div>
		</div>

		<div class="mt-3 flex flex-wrap items-center gap-1.5 border-t border-gray-100 pt-3 text-xs">
			<span class="text-gray-500"><?php echo $this->lang->line('custom_range'); ?>:</span>
			<button type="button" @click="range('today')" class="rounded-md bg-gray-100 px-2.5 py-1 font-medium text-gray-700 hover:bg-gray-200"><?php echo $this->lang->line('today'); ?></button>
			<button type="button" @click="range('7')" class="rounded-md bg-gray-100 px-2.5 py-1 font-medium text-gray-700 hover:bg-gray-200"><?php echo $this->lang->line('last_7_days'); ?></button>
			<button type="button" @click="range('30')" class="rounded-md bg-gray-100 px-2.5 py-1 font-medium text-gray-700 hover:bg-gray-200"><?php echo $this->lang->line('last_30_days'); ?></button>
			<button type="button" @click="range('month')" class="rounded-md bg-gray-100 px-2.5 py-1 font-medium text-gray-700 hover:bg-gray-200"><?php echo $this->lang->line('this_month'); ?></button>
			<button type="button" @click="range('lastmonth')" class="rounded-md bg-gray-100 px-2.5 py-1 font-medium text-gray-700 hover:bg-gray-200"><?php echo $this->lang->line('last_month'); ?></button>
		</div>
	</div>

	<!-- Summary cards -->
	<template x-if="loaded">
		<div class="mb-6 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6">
			<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
				<div class="text-xs text-gray-500">Total Sale Out Qty</div>
				<div class="mt-1 text-lg font-semibold text-gray-900" x-text="summary.sale_out + ' units'"></div>
			</div>
			<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
				<div class="text-xs text-gray-500">Total Cost Amount</div>
				<div class="mt-1 text-lg font-semibold text-gray-900" x-text="'N ' + summary.total_cost_amount"></div>
			</div>
			<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
				<div class="text-xs text-gray-500">Total Sale Amount</div>
				<div class="mt-1 text-lg font-semibold text-gray-900" x-text="'N ' + summary.total_sale_amount"></div>
			</div>
			<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
				<div class="text-xs text-gray-500">Stock In</div>
				<div class="mt-1 text-lg font-semibold text-gray-900" x-text="'N ' + summary.stock_in"></div>
			</div>
			<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
				<div class="text-xs text-gray-500">Current Qty in Stock</div>
				<div class="mt-1 text-lg font-semibold text-gray-900" x-text="'N ' + summary.current_qty"></div>
			</div>
			<div class="rounded-xl border border-green-200 bg-green-50 p-4 shadow-sm">
				<div class="text-xs font-medium text-green-700">Gross Profit</div>
				<div class="mt-1 text-lg font-bold text-green-800" x-text="'N ' + summary.gross_profit"></div>
			</div>
		</div>
	</template>

	<!-- Sale Out table -->
	<div class="mb-6 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="border-b border-gray-200 px-4 py-3 text-sm font-semibold text-gray-900">Sale Out Report</div>
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600">Ordered Date</th>
						<th class="px-4 py-3 font-medium text-gray-600">Customer</th>
						<th class="px-4 py-3 font-medium text-gray-600">Product Description</th>
						<th class="px-4 py-3 text-center font-medium text-gray-600">Qty</th>
						<th class="px-4 py-3 text-right font-medium text-gray-600">Cost Price</th>
						<th class="px-4 py-3 text-right font-medium text-gray-600">Sale Price</th>
						<th class="px-4 py-3 text-right font-medium text-gray-600">Cost Amount</th>
						<th class="px-4 py-3 text-right font-medium text-gray-600">Sale Amount</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<template x-if="loaded && saleRows.length > 0">
						<template x-for="r in saleRows" :key="r.date + r.code">
							<tr>
								<td class="px-4 py-3 text-gray-900" x-text="r.date"></td>
								<td class="px-4 py-3 text-gray-900">
									<span x-text="r.customer"></span>
									<span x-show="r.mobile" class="block text-xs text-gray-500" x-text="r.mobile"></span>
								</td>
								<td class="px-4 py-3 text-gray-900" x-text="r.product + ' [' + r.code + ']'"></td>
								<td class="px-4 py-3 text-center text-gray-900" x-text="r.qty"></td>
								<td class="px-4 py-3 text-right text-gray-900" x-text="r.cost_price"></td>
								<td class="px-4 py-3 text-right text-gray-900" x-text="r.sale_price"></td>
								<td class="px-4 py-3 text-right text-gray-900" x-text="r.cost_amount"></td>
								<td class="px-4 py-3 text-right text-gray-900" x-text="r.sale_amount"></td>
							</tr>
						</template>
					</template>
					<tr x-show="loaded && saleRows.length === 0">
						<td colspan="8" class="px-4 py-6 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
					</tr>
					<tr x-show="loading">
						<td colspan="8" class="px-4 py-6 text-center text-gray-400">Loading…</td>
					</tr>
				</tbody>
			</table>
		</div>
	</div>

	<!-- Stock In table -->
	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="border-b border-gray-200 px-4 py-3 text-sm font-semibold text-gray-900">Stock In Report</div>
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600">Ordered Date</th>
						<th class="px-4 py-3 font-medium text-gray-600">Product Description</th>
						<th class="px-4 py-3 font-medium text-gray-600">Qty</th>
						<th class="px-4 py-3 font-medium text-gray-600">Cost Price</th>
						<th class="px-4 py-3 font-medium text-gray-600">Sale Price</th>
						<th class="px-4 py-3 font-medium text-gray-600">Cost Amount</th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<template x-if="loaded && stockRows.length > 0">
						<template x-for="r in stockRows" :key="r.date + r.code">
							<tr>
								<td class="px-4 py-3 text-gray-900" x-text="r.date"></td>
								<td class="px-4 py-3 text-gray-900" x-text="r.product + ' [' + r.code + ']'"></td>
								<td class="px-4 py-3 text-gray-900" x-text="r.qty"></td>
								<td class="px-4 py-3 text-gray-900" x-text="r.cost_price"></td>
								<td class="px-4 py-3 text-gray-900" x-text="r.sale_price"></td>
								<td class="px-4 py-3 text-gray-900" x-text="r.cost_amount"></td>
							</tr>
						</template>
					</template>
					<tr x-show="loaded && stockRows.length === 0">
						<td colspan="6" class="px-4 py-6 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
					</tr>
					<tr x-show="loading">
						<td colspan="6" class="px-4 py-6 text-center text-gray-400">Loading…</td>
					</tr>
				</tbody>
			</table>
		</div>
		<div x-show="loaded" class="border-t border-gray-200 px-4 py-3 text-right text-xs text-gray-500">
			Printed on: <span x-text="summary.printed_on"></span>
		</div>
	</div>
</div>

<script>
	window.PM = {
		products: <?php echo json_encode($productOptions); ?>,
		customers: <?php echo json_encode($customerOptions); ?>
	};
</script>

<script>
	function productMovement() {
		return {
			products: window.PM.products || [],
			customers: window.PM.customers || [],
			product: '-',
			customer: '-',
			prodSearch: 'All',
			custSearch: 'All Customers',
			showProd: false,
			showCust: false,
			startDate: Kyahi.dates.daysAgo(6),
			endDate: Kyahi.dates.today(),
			loading: false,
			loaded: false,
			saleRows: [],
			stockRows: [],
			summary: {},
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
			filteredProducts() {
				const t = (this.prodSearch || '').toLowerCase().trim();
				if (!t) return this.products;
				return this.products.filter(function (p) { return p.label.toLowerCase().indexOf(t) >= 0; });
			},
			filteredCustomers() {
				const t = (this.custSearch || '').toLowerCase().trim();
				if (!t) return this.customers;
				return this.customers.filter(function (c) { return c.label.toLowerCase().indexOf(t) >= 0; });
			},
			pickProduct(p) {
				this.product = p.value;
				this.prodSearch = p.label;
				this.showProd = false;
			},
			pickCustomer(c) {
				this.customer = c.value;
				this.custSearch = c.label;
				this.showCust = false;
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
						this.summary = (data.data && data.data.summary) ? data.data.summary : {};
						this.loaded = true;
					} else {
						this.saleRows = [];
						this.stockRows = [];
						this.summary = {};
						this.loaded = false;
						Kyahi.alert('error', data.message || Kyahi.msg('unknown'));
					}
				} catch (e) {
					this.saleRows = [];
					this.stockRows = [];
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