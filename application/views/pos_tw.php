<?php
    require_once 'includes/pos_tw_header.php';

    // --- Category map (product code => category name) ---
    $categoryMap = array();
    $catResult = $this->db->query("SELECT code, category_name FROM product_cat");
    foreach ($catResult->result() as $cat) {
        $categoryMap[$cat->code] = $cat->category_name;
    }

    // --- Suspended bill items (restored into the cart) ---
    $suspend_id = 0;
    $susDisAmt = '0';
    $initialItems = array();
    if (isset($_GET['suspend_id'])) {
        $suspend_id = $_GET['suspend_id'];
        $susData = $this->Constant_model->getDataTwoColumn('suspend', 'id', "$suspend_id", 'status', '0');
        if (count($susData) == 1) {
            $susDisAmt = $susData[0]->discount_total;
            $susItemData = $this->Constant_model->getDataOneColumn('suspend_items', 'suspend_id', $suspend_id);
            foreach ($susItemData as $si) {
                $initialItems[] = array(
                    'pcode' => $si->product_code,
                    'name'  => $si->product_name,
                    'category' => isset($categoryMap[$si->product_code]) ? $categoryMap[$si->product_code] : '',
                    'price' => (float) $si->product_price,
                    'qty'   => (float) $si->qty,
                );
            }
        }
    }

    // --- Product grid ---
    $allProdData = $this->Constant_model->getDataOneColumn('pos_item', 'outlet_id', $outlet);

    // Price mode: retail is always available; wholesale only when enabled in
    // the business profile (price_model or business_type).
    $settingRow = $this->db->get_where('site_setting')->row();
    $price_model = isset($settingRow->price_model) ? $settingRow->price_model : 'purchase_retail';
    $business_type = isset($settingRow->business_type) ? $settingRow->business_type : 'general_merchant';
    $showWholesale = ($price_model === 'purchase_wholesale_retail') || ($business_type === 'wholesale_distributor');

    // When the "Adjust at POS" price model is active, the cashier can change
    // the selling price per line (haggle) and the totals recalculate live.
    // The business picks the price MODEL; the role decides who may haggle.
    $allowPriceAdjust = ($price_model === 'purchase_retail_adjust')
        && $this->Constant_model->can('pos.price_adjust');

    // Discount: the business-profile master switch AND this role's permission
    // (business profile -> Discount in POS, Roles & Permissions -> POS -> Apply Discount).
    $allowDiscount = $this->Constant_model->get_discount_enabled()
        && $this->Constant_model->can('pos.discount');

    // Hold / suspend a bill for later.
    $allowHold = $this->Constant_model->can('pos.hold');

    $wholesaleMap = array();
    $costMap = array();
    $shopProducts = array();
    $wpResult = $this->db->query("SELECT code, name, retail_price, status, COALESCE(wholesale_price, 0) AS wholesale_price, COALESCE(purchase_price, 0) AS purchase_price FROM products");
    foreach ($wpResult->result() as $wp) {
        $wholesaleMap[$wp->code] = (float) $wp->wholesale_price;
        $costMap[$wp->code] = (float) $wp->purchase_price;
        $shopProducts[$wp->code] = $wp;
    }

    // Product list (mobile search + barcode dropdown)
    //
    // pos_item holds THIS OUTLET's stock, so those rows come first. The shop's
    // other active products are appended after them with qty 0, because a
    // product that has no stock row here was invisible to the search box
    // ("No matching records found" for an item the shop really does sell).
    // They stay out of the way of browsing - the first tiles are still this
    // outlet's stock - and tapping one says out of stock instead of nothing.
    $productList = array();
    $listedCodes = array();
    $stockByCode = array();
    $firstRowByCode = array();
    foreach ($allProdData as $ap) {
        // Stock is the SUM of this outlet's rows for the code: `inventory` is not
        // unique on (product_code, outlet_id), and showing one row's quantity made
        // the till refuse a quantity the shop really has.
        $stockByCode[$ap->code] = (isset($stockByCode[$ap->code]) ? $stockByCode[$ap->code] : 0) + (float) $ap->qty;

        // ONE card per product. The outlet view joins products to inventory row by
        // row, so a product with two stock rows at this counter came back twice -
        // and a duplicated key makes Alpine's keyed x-for re-use the wrong card,
        // which is why the live search showed cards that did not match the term.
        if (isset($listedCodes[$ap->code])) {
            continue;
        }
        $listedCodes[$ap->code] = true;
        $firstRowByCode[$ap->code] = $ap;
    }
    foreach ($firstRowByCode as $ap_code => $ap) {
        $productList[] = array(
            'code'      => (string) $ap->code,
            'name'      => $ap->name,
            'category'  => isset($categoryMap[$ap->code]) ? $categoryMap[$ap->code] : '',
            'price'     => (float) $ap->retail_price,
            'wholesale' => isset($wholesaleMap[$ap->code]) ? $wholesaleMap[$ap->code] : 0,
            // What the shop paid — the POS floor: the price may never go below this.
            'cost'      => isset($costMap[$ap->code]) ? $costMap[$ap->code] : 0,
            'qty'       => $stockByCode[$ap_code],
        );
    }
    foreach ($shopProducts as $sp_code => $sp) {
        if (isset($listedCodes[$sp_code]) || (int) $sp->status !== 1) {
            continue;
        }
        $productList[] = array(
            'code'      => (string) $sp_code,
            'name'      => $sp->name,
            'category'  => isset($categoryMap[$sp_code]) ? $categoryMap[$sp_code] : '',
            'price'     => (float) $sp->retail_price,
            'wholesale' => (float) $sp->wholesale_price,
            'cost'      => (float) $sp->purchase_price,
            'qty'       => 0,
        );
    }

    // --- Collection (Set) Sale -------------------------------------------------
    // A set owns NO stock and NO price: it is a list of real products. The tile is a
    // shortcut that drops the members into the cart as ordinary lines, so the very
    // same inventory deduction runs. Availability comes from Constant_model, so the
    // till and the office screen always show the same number.
    // Disabled sets stay off the POS; a set that is merely short of stock is still
    // listed, greyed out with the reason, so the cashier can tell the customer what
    // to bring/fix instead of silently losing the sale.
    $collectionOn = $this->Constant_model->get_collection_sale();
    $posSets = array();

    if ($collectionOn) {
        foreach ($this->Constant_model->sets_for_outlet($outlet) as $set) {
            if ((int) $set['status'] !== 1) {
                continue;
            }

            $members = array();
            foreach ($set['members'] as $m) {
                $members[] = array(
                    'pcode'           => $m['pcode'],
                    'name'            => $m['name'],
                    // Same key names as pos/getSetDetail returns, so the online and the
                    // cached-offline path feed addSet() identical shapes.
                    'price'           => (float) $m['retail'],
                    'wholesale_price' => (float) $m['wholesale'],
                    'qty'             => (int) $m['required_qty'],
                    'in_stock'        => (float) $m['in_stock'],
                );
            }

            $posSets[] = array(
                'code'            => $set['code'],
                'name'            => $set['name'],
                'sellable'        => (bool) $set['sellable'],
                'reason'          => (string) $set['reason'],
                'sets_available'  => (int) $set['sets_available'],
                'retail_total'    => (float) $set['retail_total'],
                'wholesale_total' => (float) $set['wholesale_total'],
                'members'         => $members,
            );
        }
    }

    // --- Payment methods ---
    $payMethodData = $this->Constant_model->getDataOneColumn('payment_method', 'status', '1');

    // --- Opened bills ---
    // The first list in the "Opened Hold" modal is rendered here by the
    // controller ($opened_bills_html) so the modal never opens empty while the
    // AJAX is still in flight. The search box then replaces it with the result of
    // pos/getopenedBill, which uses the same query.
?>
<script>
	window.POS = {
		items: <?php echo json_encode($initialItems); ?>,
		products: <?php echo json_encode($productList); ?>,
		sets: <?php echo json_encode($posSets); ?>,
		collectionSale: <?php echo $collectionOn ? 'true' : 'false'; ?>,
		t: {
			set: '<?php echo addslashes($this->lang->line('set')); ?>',
			sets: '<?php echo addslashes($this->lang->line('sets')); ?>',
			incompleteSet: '<?php echo addslashes($this->lang->line('incomplete_set')); ?>',
			removeSet: '<?php echo addslashes($this->lang->line('remove_set')); ?>',
			setOutOfStock: '<?php echo addslashes($this->lang->line('set_out_of_stock')); ?>',
			floor: '<?php echo addslashes($this->lang->line('price_below_cost')); ?>',
			walkInNoDebit: '<?php echo addslashes($this->lang->line('walk_in_no_debit')); ?>',
			walkInCreditNeedsAccount: '<?php echo addslashes($this->lang->line('walk_in_credit_needs_account')); ?>',
			walkIn: '<?php echo addslashes($this->lang->line('walk_in')); ?>',
			setNotFound: '<?php echo addslashes($this->lang->line('pos_set_not_found')); ?>',
			discountTooBig: '<?php echo addslashes($this->lang->line('pos_discount_too_big')); ?>',
			discountBelowCost: '<?php echo addslashes($this->lang->line('discount_below_cost')); ?>',
			discountMaxAllowed: '<?php echo addslashes($this->lang->line('discount_max_allowed')); ?>',
			cardInvalid: '<?php echo addslashes($this->lang->line('pos_card_not_valid')); ?>',
			exactPayable: '<?php echo addslashes($this->lang->line('pos_exact_payable')); ?>',
			holdFailed: '<?php echo addslashes($this->lang->line('pos_hold_failed')); ?>',
			customerNotSaved: '<?php echo addslashes($this->lang->line('pos_customer_not_saved')); ?>'
		},
		paymentMethods: <?php echo json_encode(array_map(function ($pm) {
			return array('id' => (string) $pm->id, 'name' => $pm->name);
		}, $payMethodData)); ?>,
		suspendId: '<?php echo $suspend_id; ?>',
		tax: '<?php echo $tax; ?>',
		// A held bill may carry a discount its owner was allowed to give. A cashier
		// who may not discount cannot complete it with that discount, so it starts
		// at 0 — the totals on screen are then exactly what will be charged.
		discount: '<?php echo $allowDiscount ? $susDisAmt : '0'; ?>',
		outlet: '<?php echo $outlet; ?>',
		canAddCustomer: <?php echo $this->Constant_model->can('customers.add') ? 'true' : 'false'; ?>,
		showWholesale: <?php echo $showWholesale ? 'true' : 'false'; ?>,
		// The walk-in account the till starts on and returns to after every sale.
		walkInId: '<?php echo isset($walk_in_id) ? (int) $walk_in_id : 0; ?>',
		base: '<?=base_url()?>'
	};
</script>

<div class="flex-1 min-h-0 overflow-hidden p-2 sm:p-3" x-data="posApp()" x-cloak>
	<!--
	  The sale is posted by the Submit button and by nothing else.
	  @keydown.enter on the form swallows Enter coming out of the fields - a
	  half-typed amount or customer name must never become an order - while
	  leaving the buttons alone, so Enter on the focused Submit button still
	  posts and the scan box keeps its own Enter handler (it adds the line).
	-->
	<form action="<?=base_url()?>pos/insertSale" method="post" @submit="onSubmit($event)" @keydown.enter="onEnterKey($event)" class="flex h-full min-h-0 flex-col">

		<input type="hidden" name="outlet" :value="outlet" />
		<input type="hidden" name="row_count" :value="items.length + 1" />
		<input type="hidden" name="suspend_id" :value="suspendId" />
		<input type="hidden" name="tax" :value="tax" />
		<input type="hidden" name="tax_amt" :value="taxAmt().toFixed(2)" />
		<input type="hidden" name="subTotal" :value="subtotal().toFixed(2)" />
		<input type="hidden" name="dis_amt" :value="discount" />
		<input type="hidden" name="final_total_payable" :value="grandTotal().toFixed(2)" />
		<input type="hidden" name="final_total_qty" :value="totalItems()" />
		<input type="hidden" name="returned_change" :value="change().toFixed(2)" />
		<input type="hidden" name="customer" :value="selectedCustomer" />

		<!-- Per-item hidden fields -->
		<template x-for="(it, i) in items" :key="it.pcode + '-' + i">
			<div>
				<input type="hidden" :name="'pcode_' + (i + 1)" :value="it.pcode" />
				<input type="hidden" :name="'price_' + (i + 1)" :value="it.price" />
				<input type="hidden" :name="'qty_' + (i + 1)" :value="it.qty" />
				<input type="hidden" :name="'set_' + (i + 1)" :value="it.setRef || ''" />
			</div>
		</template>

		<!-- Toolbar removed: Opened Hold + Today Sales now live in the navbar. -->

		<div class="grid min-h-0 flex-1 grid-cols-1 items-stretch gap-2 lg:grid-cols-3 lg:gap-4">
			<!-- ============ CART (left) ============ -->
			<div class="flex min-h-0 min-w-0 flex-col space-y-2 lg:space-y-3">
				<?php if ($showWholesale) { ?>
				<div class="flex items-center gap-1 rounded-lg bg-gray-100 p-1 text-xs font-semibold lg:hidden">
					<button type="button" @click="setPriceMode('retail')"
						:class="priceMode === 'retail' ? 'bg-accent text-white' : 'text-gray-600'"
						class="flex-1 rounded-md px-2 py-1.5 transition"><?php echo $this->lang->line('retail_price'); ?></button>
					<button type="button" @click="setPriceMode('wholesale')"
						:class="priceMode === 'wholesale' ? 'bg-accent text-white' : 'text-gray-600'"
						class="flex-1 rounded-md px-2 py-1.5 transition"><?php echo $this->lang->line('wholesale_price'); ?></button>
				</div>
				<?php } ?>
				<!--
				  Who is buying. The till used to show only an "Add customer" button and
				  quietly bill the first customer in the list, which is how a credit sale
				  ends up on the wrong account. One field: type to search, tap to choose,
				  the X returns to a walk-in.
				-->
				<div class="relative flex items-stretch gap-2">
					<div class="relative min-w-0 flex-1">
						<svg class="pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true">
							<path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.5 20.25a7.5 7.5 0 0 1 15 0" />
						</svg>
						<input type="text" x-model="custSearch" @focus="custOpen = true" @click="custOpen = true"
							@keydown.escape="custOpen = false" autocomplete="off"
							placeholder="<?php echo $this->lang->line('customer'); ?>"
							aria-label="<?php echo $this->lang->line('customer'); ?>"
							class="h-11 w-full rounded-lg border border-gray-300 bg-white ps-9 pe-9 text-sm text-gray-800 shadow-sm transition placeholder:text-gray-400 focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent-soft" />
						<button type="button" x-show="custSearch" x-cloak @click="useWalkIn()"
							:title="t.walkIn" :aria-label="t.walkIn"
							class="absolute end-2 top-1/2 -translate-y-1/2 rounded p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-700">
							<svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true">
								<path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
							</svg>
						</button>

						<ul x-show="custOpen" x-cloak @click.outside="custOpen = false"
							class="absolute inset-x-0 top-full z-30 mt-1 max-h-72 overflow-y-auto rounded-lg border border-gray-200 bg-white py-1 shadow-xl">
							<template x-for="c in filteredCustomers()" :key="c.cust_id">
								<li>
									<button type="button" @mousedown.prevent="pickCustomer(c); custOpen = false"
										class="flex w-full items-center justify-between gap-3 px-3 py-2 text-left text-sm text-gray-800 transition hover:bg-gray-50">
										<span class="truncate" x-text="c.cust_name"></span>
										<span class="shrink-0 font-mono text-[11px] text-gray-400" x-text="'#' + c.cust_id"></span>
									</button>
								</li>
							</template>
							<li x-show="filteredCustomers().length === 0" class="px-3 py-2 text-sm text-gray-500"><?php echo $this->lang->line('no_customer_found'); ?></li>
							<li class="mt-1 border-t border-gray-100 pt-1">
								<button type="button" @mousedown.prevent="useWalkIn()"
									class="flex w-full items-center gap-2 px-3 py-2 text-left text-sm text-gray-600 transition hover:bg-gray-50">
									<svg class="h-4 w-4 text-gray-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true">
										<path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.5 20.25a7.5 7.5 0 0 1 15 0" />
									</svg>
									<?php echo $this->lang->line('walk_in'); ?>
								</button>
							</li>
						</ul>
					</div>

					<?php if ($this->Constant_model->can('customers.add')) { ?>
					<button type="button" @click="openAddCustomer()" :title="'<?php echo addslashes($lang_add_customer); ?>'"
						class="inline-flex h-11 shrink-0 items-center justify-center gap-1.5 rounded-lg border border-accent bg-accent-soft px-3 text-[13px] font-semibold text-accent-dark shadow-sm transition hover:bg-gray-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent active:translate-y-px">
						<svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true">
							<path stroke-linecap="round" stroke-linejoin="round" d="M18 7.5v3m0 0v3m0-3h3m-3 0h-3M6.75 7.5a3.75 3.75 0 1 1 7.5 0 3.75 3.75 0 0 1-7.5 0ZM3 20.25a6 6 0 0 1 12 0" />
						</svg>
						<span class="hidden sm:inline"><?php echo $lang_add_customer; ?></span>
						<span class="sr-only sm:hidden"><?php echo $lang_add_customer; ?></span>
					</button>
					<?php } ?>
				</div>

				<div class="relative flex min-h-0 min-w-0 flex-1 flex-col rounded-xl border border-gray-200 bg-white shadow-sm">
					<div class="relative rounded-t-xl border-b border-gray-200 p-2 sm:p-3">
						<input type="text" x-model="barcode" @input="onBarcodeInput()" @focus="focusBarcode()" @keydown.enter.prevent="addByBarcode()" placeholder="<?php echo $lang_scan_barcode; ?>"
							class="w-full rounded-lg border border-gray-400 px-3 py-2 text-base focus:border-gray-600 focus:outline-none" />
						<ul x-show="barcodeResults.length > 0" x-cloak @click.outside="closeBarcodeResults()"
							class="absolute left-3 right-3 top-full z-20 mt-1 max-h-72 overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-xl">
							<!--
							  Root cause of the old "Cannot read properties of undefined (reading '_x_effects')"
							  crash: barcodeResults could contain the SAME code twice, so :key="p.code"
							  produced duplicate keys. Alpine's keyed x-for desyncs on duplicates
							  (it warns "Duplicate key on x-for") and then crashes while removing rows.
							  searchBarcode() now de-duplicates by code, which makes p.code a unique
							  AND stable key. Do not add the loop index to the key: an index-based key
							  changes whenever the list shrinks, forcing needless teardown.
							-->
							<template x-for="p in barcodeResults" :key="p.code">
								<li>
									<button type="button" @mousedown.prevent="selectResult(p)" @click.stop
										class="block w-full border-b border-gray-100 px-3 py-2 text-left text-sm last:border-0 hover:bg-gray-100">
										<span class="font-medium text-gray-800" x-text="p.name"></span>
										<span class="ml-2 text-xs text-gray-500"><?php echo $lang_qty; ?>: <span class="font-semibold text-gray-700" x-text="p.qty"></span> · <span x-text="money(priceMode === 'wholesale' && p.wholesale > 0 ? p.wholesale : p.price)"></span></span>
									</button>
								</li>
							</template>
						</ul>
					</div>
					<div class="hidden grid-cols-12 bg-gray-50 px-3 py-2 text-xs font-semibold uppercase text-gray-500 sm:grid sm:text-sm">
						<div class="<?php echo $allowPriceAdjust ? 'col-span-4' : 'col-span-5'; ?>"><?php echo $lang_products; ?></div>
						<div class="<?php echo $allowPriceAdjust ? 'col-span-2' : 'col-span-3'; ?> text-center"><?php echo $lang_qty; ?></div>
						<div class="<?php echo $allowPriceAdjust ? 'col-span-5' : 'col-span-3'; ?> text-right"><?php echo $lang_per_item; ?></div>
						<div class="col-span-1 text-center">X</div>
					</div>

					<div x-ref="cartItems" class="min-h-0 flex-1 divide-y divide-gray-100 overflow-y-auto overscroll-contain">
						<template x-for="(it, i) in items" :key="it.pcode + '-' + i">
							<div>
								<!-- Set group header — only above the FIRST member of the group, so the
								     cashier sees that this line of items came from a set. -->
								<div x-show="setStart(i)" x-cloak class="flex items-center justify-between bg-amber-50 px-2 py-1 text-[11px] font-semibold text-amber-800 sm:px-3">
									<span>
										<span x-text="setNameOf(it.setRef)"></span>
										<span class="font-normal text-amber-700">· <span x-text="setHeader(it.setRef)"></span></span>
									</span>
									<button type="button" @click="removeSet(it.setRef)"
										class="rounded px-1 text-[11px] font-medium text-amber-900 underline hover:text-amber-700"
										x-text="t.removeSet"></button>
								</div>
								<!-- Phone: product name on its own line, controls below. sm+: single row. -->
								<div class="pos-cart-row grid grid-cols-12 items-center gap-x-1 gap-y-1.5 px-2 py-2 sm:gap-y-0 sm:px-3">
								<div class="col-span-12 min-w-0 <?php echo $allowPriceAdjust ? 'sm:col-span-4' : 'sm:col-span-5'; ?>">
									<div class="rounded bg-accent px-2 py-1 text-sm font-medium text-white">
										<span x-text="it.name"></span><br /><span class="text-xs" x-text="it.category || ''"></span>
									</div>
								</div>
								<?php if ($allowPriceAdjust) { ?>
								<!-- Qty only: no ± steppers here, so the number is never squeezed out. -->
								<div class="col-span-3 flex items-center justify-start sm:col-span-2 sm:justify-center">
									<input type="text" inputmode="decimal" x-model.number="it.qty" @focus="$event.target.select()" @change="setQty(i, it.qty)" class="w-14 rounded border border-gray-300 px-1 py-0.5 text-center text-sm sm:w-14 sm:text-base" />
								</div>
								<?php } else { ?>
								<div class="col-span-5 flex items-center justify-start gap-1 sm:col-span-3 sm:justify-center">
									<button type="button" @click="minus(i)" class="h-7 w-6 shrink-0 rounded bg-gray-200 text-base text-gray-700 hover:bg-gray-300 sm:w-7">−</button>
									<input type="text" inputmode="decimal" x-model.number="it.qty" @focus="$event.target.select()" @change="setQty(i, it.qty)" class="w-12 rounded border border-gray-300 px-1 py-0.5 text-center text-sm sm:w-14 sm:text-base" />
									<button type="button" @click="plus(i)" class="h-7 w-6 shrink-0 rounded bg-gray-200 text-base text-gray-700 hover:bg-gray-300 sm:w-7">+</button>
								</div>
								<?php } ?>
								<?php if ($allowPriceAdjust) { ?>
								<!-- Adjust at POS: the price SITS BETWEEN the two fields — type on the left to
								     subtract, on the right to add. -->
								<div class="col-span-7 flex items-center justify-end gap-1 sm:col-span-5 sm:justify-center">
									<input type="text" inputmode="decimal" x-model="it.adj_minus" @input="setAdj(i, 'minus', $event.target.value)" @focus="$event.target.select()" placeholder="0" title="<?php echo $this->lang->line('adjust_price_down'); ?>" class="w-11 rounded border border-red-300 bg-red-50 px-1 py-0.5 text-right text-sm text-red-700 sm:w-12" />
									<input type="text" inputmode="decimal" x-model.number="it.price" @focus="$event.target.select()" @change="setPrice(i, it.price)" class="w-16 rounded border border-gray-400 px-1 py-0.5 text-center text-sm font-semibold sm:w-20" />
									<input type="text" inputmode="decimal" x-model="it.adj_plus" @input="setAdj(i, 'plus', $event.target.value)" @focus="$event.target.select()" placeholder="0" title="<?php echo $this->lang->line('adjust_price_up'); ?>" class="w-11 rounded border border-green-300 bg-green-50 px-1 py-0.5 text-left text-sm text-green-700 sm:w-12" />
								</div>
								<?php } else { ?>
								<div class="col-span-5 text-right text-sm font-semibold sm:col-span-3" x-text="money(it.price)"></div>
								<?php } ?>
								<div class="col-span-2 flex justify-end sm:col-span-1 sm:justify-center">
									<button type="button" @click="removeItem(i)" class="rounded px-1 text-base font-bold text-red-600 hover:text-red-800">✕</button>
								</div>
							</div>
							</div>
						</template>
						<div x-show="items.length === 0" class="px-4 py-6 text-center text-sm text-gray-400"><?php echo $lang_please_add_product; ?></div>
					</div>

					<!-- Footer: totals + actions (fixed, compact) -->
					<div class="shrink-0 border-t border-gray-200 bg-gray-100 px-2 py-1.5 text-gray-900 sm:px-3 sm:py-2">
						<div class="grid grid-cols-2 gap-x-4 gap-y-1 text-[11px] sm:text-xs">
							<div class="flex justify-between"><span><?php echo $lang_total_items; ?> :</span><span x-text="qtyLabel(totalItems())"></span></div>
							<div class="flex items-baseline justify-between font-bold"><span><?php echo $lang_total; ?> :</span><span x-text="money(subtotal())"></span></div>
							<?php if ($allowDiscount) { ?>
							<div class="flex items-center justify-between">
								<span><?php echo $lang_dis_amt; ?>/% :</span>
								<input type="text" x-model="discount" @input="applyDiscount()" class="w-16 rounded border border-gray-500 bg-white px-1.5 py-0.5 text-xs text-gray-900" />
							</div>
							<?php } ?>
							<div class="flex items-baseline justify-between"><span><?php echo $lang_tax; ?> (<?php echo $tax; ?>%) :</span><span x-text="money(taxAmt())"></span></div>
						</div>
					<div class="mt-1 flex items-baseline justify-between border-t border-gray-300 pt-1 text-base font-extrabold tracking-wide sm:pt-1.5">
							<span><?php echo $lang_total_payable; ?> :</span><span class="text-base sm:text-lg" x-text="money(grandTotal())"></span>
						</div>
					</div>

					<div class="grid shrink-0 <?php echo $allowHold ? 'grid-cols-3' : 'grid-cols-2'; ?> gap-1.5 border-t border-gray-200 p-2 sm:gap-2 sm:p-3">
						<button type="button" @click="cancelSale()" class="rounded-lg bg-red-700 px-2 py-2 text-xs font-medium text-white hover:bg-red-600 sm:px-4 sm:py-2.5 sm:text-sm"><?php echo $lang_cancel; ?></button>
						<?php if ($allowHold) { ?>
						<button type="button" @click="openHold()" class="rounded-lg bg-rose-900 px-2 py-2 text-xs font-medium text-white hover:bg-rose-800 sm:px-4 sm:py-2.5 sm:text-sm"><?php echo $lang_hold; ?></button>
						<?php } ?>
						<button type="button" @click="openPayment()" class="rounded-lg bg-green-600 px-2 py-2 text-xs font-medium text-white hover:bg-green-500 sm:px-4 sm:py-2.5 sm:text-sm"><?php echo $lang_payment; ?></button>
					</div>
				</div>
			</div>

			<!-- ============ PRODUCTS (right) ============ -->
			<div class="hidden min-h-0 min-w-0 flex-col lg:col-span-2 lg:flex">
				<div class="flex h-full min-h-0 flex-col overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
					<div class="border-b border-gray-200 px-4 py-3">
						<div class="mb-2 rounded-lg bg-accent-dark px-3 py-1.5 text-base font-medium text-white">
							<?php
                                $outletNameData = $this->Constant_model->getDataOneColumn('outlets', 'id', $outlet);
                                echo (count($outletNameData) > 0) ? $outletNameData[0]->name : '';
                            ?>
						</div>
						<?php if ($showWholesale) { ?>
						<div class="mb-2 flex items-center gap-1 rounded-lg bg-gray-100 p-1 text-xs font-semibold">
							<button type="button" @click="setPriceMode('retail')"
								:class="priceMode === 'retail' ? 'bg-accent text-white' : 'text-gray-600'"
								class="flex-1 rounded-md px-2 py-1.5 transition"><?php echo $this->lang->line('retail_price'); ?></button>
							<button type="button" @click="setPriceMode('wholesale')"
								:class="priceMode === 'wholesale' ? 'bg-accent text-white' : 'text-gray-600'"
								class="flex-1 rounded-md px-2 py-1.5 transition"><?php echo $this->lang->line('wholesale_price'); ?></button>
						</div>
						<?php } ?>
						<input type="text" x-model="searchTerm" @focus="searchTerm = ''" placeholder="<?php echo $lang_search_product_by_namecode; ?>"
							class="w-full rounded-lg border border-gray-400 px-3 py-2 text-base focus:border-gray-600 focus:outline-none" />
					</div>
					<div class="min-h-0 flex-1 overflow-y-auto p-4">
						<?php if ($collectionOn && count($posSets) > 0) { ?>
						<!-- Collection (Set) Sale — tapping a set drops its members into the cart -->
						<div class="mb-4">
							<div class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500"><?php echo $this->lang->line('collection_sets'); ?></div>
							<div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">
								<?php foreach ($posSets as $ps) { ?>
								<button type="button"
									<?php if ($ps['sellable']) { ?>@click="addSet('<?php echo addslashes($ps['code']); ?>')"<?php } else { ?>@click="showSetReasonNow('<?php echo addslashes(htmlspecialchars($ps['name'], ENT_QUOTES)); ?>', '<?php echo addslashes($ps['reason']); ?>')"<?php } ?>
									x-show="matches('<?php echo strtolower(addslashes(htmlspecialchars($ps['name'], ENT_QUOTES))); ?>', '<?php echo strtolower(addslashes($ps['code'])); ?>')"
									title="<?php echo htmlspecialchars($ps['reason'], ENT_QUOTES); ?>"
									class="rounded-lg border px-2 py-3 text-center shadow-sm transition <?php echo $ps['sellable'] ? 'border-amber-300 bg-amber-50 hover:border-amber-500 hover:bg-amber-100' : 'cursor-not-allowed border-gray-200 bg-gray-100 opacity-70'; ?>">
									<div class="text-[10px] font-bold uppercase tracking-wide <?php echo $ps['sellable'] ? 'text-amber-700' : 'text-gray-500'; ?>"><?php echo $this->lang->line('set'); ?> ×<?php echo count($ps['members']); ?></div>
									<div class="mt-1 text-sm font-semibold text-gray-800"><?php echo htmlspecialchars($ps['name']); ?></div>
									<div class="mt-1 text-base font-bold <?php echo $ps['sellable'] ? 'text-amber-800' : 'text-gray-500'; ?>" x-text="money(setTotal('<?php echo addslashes($ps['code']); ?>'))"></div>
									<?php if ($ps['sellable']) { ?>
									<div class="mt-0.5 text-[11px] font-semibold text-amber-700"><?php echo (int) $ps['sets_available']; ?> <?php echo $this->lang->line('sets'); ?></div>
									<?php } else { ?>
									<div class="mt-0.5 text-[11px] font-semibold text-red-700"><?php echo $this->lang->line('not_sellable'); ?></div>
									<?php } ?>
								</button>
								<?php } ?>
							</div>
						</div>

						<!-- Why a set cannot be sold, in words -->
						<div x-show="showSetReason" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
							<div class="w-full max-w-md rounded-xl bg-white p-5 shadow-xl" @click.outside="showSetReason = false">
								<div class="text-xs font-bold uppercase tracking-wide text-red-700" x-text="t.setOutOfStock"></div>
								<div class="mt-1 text-base font-semibold text-gray-900" x-text="setReasonTitle"></div>
								<div class="mt-2 text-sm text-gray-700" x-text="setReasonText"></div>
								<div class="mt-4 text-right">
									<button type="button" @click="showSetReason = false" class="rounded-lg bg-accent px-4 py-2 text-sm font-medium text-white hover:bg-accent-dark">OK</button>
								</div>
							</div>
						</div>
						<?php } ?>

						<!--
						  Product tiles are built from the catalogue ALREADY IN THE PAGE
						  (window.POS.products, the same list the offline engine uses), and
						  only the first visibleProducts() of them are put in the DOM.

						  PHP used to print every product here: with ~3,500 lines that is
						  ~17,500 elements plus TWO Alpine effects per tile (x-show +
						  x-text) - and every keystroke in the search box re-evaluated all
						  of them, so typing died as the catalogue grew. The list, the
						  matcher and the tap behaviour are unchanged; only the materialised
						  window is.
						-->
						<div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">
							<template x-for="p in visibleProducts()" :key="String(p.code)">
								<button type="button" @click="addProduct(p.code)"
									class="rounded-lg border border-gray-200 bg-white px-2 py-4 text-center shadow-sm transition hover:border-accent hover:bg-accent-soft">
									<div class="text-base font-bold text-accent-dark" x-text="money(priceFor(p.code))"></div>
									<div class="mt-1 text-sm font-semibold text-gray-800" x-text="p.name"></div>
									<div class="mt-1 text-xs font-semibold text-gray-600" x-text="p.category || '—'"></div>
									<div class="mt-0.5 text-[11px] text-gray-500"><?php echo $lang_qty; ?>: <span x-text="p.qty"></span></div>
								</button>
							</template>
						</div>
						<div x-show="visibleProducts().length === 0" x-cloak class="py-6 text-center text-sm text-gray-500">
							<?php echo $this->lang->line('no_match_found'); ?>
						</div>
						<!-- The rest of the catalogue is one tap away, not one page of scroll. -->
						<div x-show="hiddenProductCount() > 0" x-cloak class="mt-3 text-center">
							<button type="button" @click="showMoreProducts()"
								class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 shadow-sm hover:bg-gray-100">
								<?php echo $this->lang->line('show_more_products'); ?>
								(<span x-text="hiddenProductCount()"></span>)
							</button>
						</div>
					</div>
				</div>
			</div>
		</div>

		<?php require_once 'includes/pos_tw_modals.php'; ?>
	</form>
</div>

<script>
	function posApp() {
		// Payment methods the till treats specially (mirrors Pos::insertSale).
		const DEBIT_METHOD_ID = '6';      // credit / ledger sale
		const GIFT_CARD_METHOD_ID = '7';  // needs a live card balance
		// The smallest step the ± buttons use. Shops sell halves (½ kg, ½ litre),
		// so the floor is half a unit, not one whole unit.
		const HALF_UNIT = 0.5;

		return {
			items: window.POS.items,
			products: window.POS.products || [],
			sets: window.POS.sets || [],
			collectionSale: window.POS.collectionSale === true,
			t: window.POS.t || {},
			paymentMethods: window.POS.paymentMethods || [],
			suspendId: window.POS.suspendId,
			tax: parseFloat(window.POS.tax) || 0,
			outlet: window.POS.outlet,
			base: window.POS.base,
			barcode: '',
			barcodeResults: [],
			searchTerm: '',
			custSearch: '',
			showCust: false,
			// Customer combobox on the till (see the field above the cart).
			custOpen: false,
			discount: window.POS.discount || '0',
			showWholesale: window.POS.showWholesale === true,
			priceMode: 'retail',

			// modals
			showPayment: false, showHold: false, showTodaySales: false, showOpenedBill: false,
			showAddCustomer: false, showOutStock: false, showMinQty: false, showNoItem: false,
			showNotFound: false, notFoundCode: '',
			showSetReason: false, setReasonTitle: '', setReasonText: '',

			// ---- offline POS (see assets/js/pos-offline.js) ----
			offlineMode: false, offlineEnabled: false, offlineStatus: 'online', offlinePending: 0,
			offlineCredit: null, offlineSaved: null, offlineHoldBlocked: false, todayOffline: false,
			saving: false, savingCustomer: false,
			canShare: !!(navigator.share),

			// customers + today sales + opened bills
			customers: [], holdCustomers: [],
			selectedCustomer: '',
			// The shop's walk-in account (site_setting.default_customer_id). The till
			// opens on it and comes back to it after every completed sale, so the next
			// buyer is never billed to the previous one.
			walkInId: String(window.POS.walkInId || ''),
			holdRef: Math.floor(Math.random() * 9999),
			// Identity of the CURRENT cart (db_upgrade_039). Re-generated whenever a
			// sale finishes, so two carts can never share a client reference.
			cartStamp: Date.now(),
			holdDesc: '',
			walkInName: '',
			paidBy: '', paid: 0, transferPaid: 0, transferPaidBank: 0, cheque: '', cardNumb: '', addiCardNumb: '',
			depositUsed: 0, selectedDeposit: 0,
			today: { todaydate: '0000-00-00', totalCash: 0, totalNett: 0, totalVisa: 0, totalMaster: 0, totalCheque: 0, totalAmt: 0 },
			openedBillsHtml: '', openedSearch: '',
			newCust: { fn: '', em: '', mb: '' },

					init() {
						window.addEventListener('pos-modal', (e) => {
							if (e.detail === 'hold') this.openOpenedBill();
							else if (e.detail === 'today') this.openTodaySales();
						});
						this.startOffline();

						// The customer field is visible from the first second, so its list has to be
						// too. It used to load only when Payment/Hold opened.
						this.loadCustomers();

						// x-model="paidBy" starts empty, and a <select> with no matching
						// value still DISPLAYS its first option — so the cashier saw
						// "Cash" while the form was posting paid_by="". That recorded
						// payment_method 0 / no name on the sale. Default the model to
						// what is actually shown, so online and offline agree.
						if (!this.paidBy && this.paymentMethods.length) {
							this.paidBy = this.paymentMethods[0].id;
						}
					},

					// ---- offline POS ----
					startOffline() {
						const eng = window.PosOffline;
						if (!eng) { return; }

						const apply = (s) => {
							this.offlineEnabled = s.enabled;
							this.offlineStatus = s.status;
							this.offlinePending = s.pending;
							this.offlineMode = (s.status === 'offline');
							this.syncPaymentMethod();
						};
						apply(eng.state());
						eng.on('state', apply);
						eng.on('queue', apply);
						eng.on('ready', apply);

						// The cached bootstrap is fresher than the inline product JSON,
						// and it is the ONLY catalogue available once the line dies.
						eng.on('catalog', (b) => {
							if (b && b.products && b.products.length) { this.products = this.mergeCatalogue(b.products); }
						});

						eng.start();
					},

					// Offline uses a cached catalogue, but it must obey the same stock
					// limit as the online till. The server re-checks the live quantity
					// when a queued sale is imported.
					allowOversell() { return false; },

					/*
					 * Idempotency key for THIS cart (db_upgrade_039).
					 *
					 * Stable while the cart is untouched, so pressing Payment again after
					 * "server unreachable" re-sends the SAME reference and the server
					 * returns the sale it already saved instead of writing a second one.
					 * It changes as soon as the cart does, and again when a sale finishes —
					 * a different cart is a different sale.
					 */
					clientRef() {
						const sig = (this.items || []).map(function (it) {
							return it.pcode + ':' + it.qty + ':' + it.price;
						}).join('|') + '#' + (this.selectedCustomer || '') + '#' + (this.paidBy || '')
							+ '#' + (this.grandTotal() || 0) + '#' + (this.discount || '');

						let h = 5381;
						for (let i = 0; i < sig.length; i++) {
							h = ((h * 33) ^ sig.charCodeAt(i)) >>> 0;
						}

						return 'CR-' + this.cartStamp.toString(36) + '-' + h.toString(36);
					},

					saleContext() {
						return {
							clientRef: this.clientRef(),
							outlet: this.outlet,
							items: this.items,
							customerId: this.selectedCustomer,
							walkInName: this.walkInName,
							paidBy: this.paidBy,
							cheque: this.cheque,
							addiCardNumb: this.addiCardNumb,
							cardNumb: this.cardNumb,
							paid: this.paid,
							transferPaid: this.transferPaid,
							transferPaidBank: this.transferPaidBank,
							depositUsed: this.depositUsed,
							taxPercent: this.tax,
							grossTotal: this.gross(),
							subtotal: this.subtotal(),
							discountRaw: this.discount,
							discountAmt: this.discAmt(),
							taxAmt: this.taxAmt(),
							grandTotal: this.grandTotal(),
							returnedChange: this.change()
						};
					},

					async submitSaleOfflineAware() {
						if (this.saving) { return; }
						this.saving = true;
						try {
							/*
							 * MUST NOT use this.$el here.
							 *
							 * Alpine resolves the $el magic against the element that
							 * OWNS the running expression, not against the x-data root.
							 * This method is invoked from the form's @submit handler, so
							 * inside it $el IS the <form> itself — and
							 * this.$el.querySelector('form') therefore returns null.
							 *
							 * Handing null to PosOffline.submitSale made online checkout
							 * impossible: the online branch runs `new FormData(form)`,
							 * which throws on null, so the sale was never posted and the
							 * cashier only saw "Could not save the sale." Offline it
							 * looked fine because that branch queues the sale BEFORE
							 * touching the form.
							 *
							 * $root is the x-data root element and always contains the
							 * form; document is a defensive fallback.
							 */
							const form = (this.$root || document).querySelector('form');
							const res = await window.PosOffline.submitSale(form, this.saleContext());
							if (res.offline) {
								this.showPayment = false;
								this.offlineSaved = res.sale;
							} else {
								// Sale accepted: the browser is navigating to the invoice.
								// Leave `saving` true so a stray extra click cannot reach
								// the server while that navigation is still in flight.
								window.location.href = res.redirect || (this.base + 'pos/view_invoice?id=' + res.order_id);
								return;
							}
						} catch (err) {
							// Surface the REAL reason (server refusal, HTTP error, expired
							// session) instead of one generic message for everything.
							Kyahi.alert('error', window.PosOffline
								? window.PosOffline.errorText(err)
								: 'Could not save the sale. Please try again.');
						}
						this.saving = false;
					},

					/*
					 * Save the cart as an OPEN BILL (a hold).
					 *
					 * A held bill is not a sale: the server writes one `suspend` row
					 * and nothing else, so its amount can never appear in the sales
					 * or debit list until it is completed with a payment.
					 *
					 * The hold flag travels as a real POST field, never as a submit
					 * button's name — a disabled submit button is dropped from the
					 * form, and that is how a hold used to arrive as an unpaid
					 * (debit) sale instead.
					 */
					async submitHold() {
						if (this.saving) { return; }

						if (window.PosOffline) {
							this.offlineMode = (window.PosOffline.state().status === 'offline');
						}
						// Held bills live only on this till while offline (§7.2) — say so
						// plainly instead of failing with a server error.
						if (this.offlineMode) {
							this.showHold = false;
							this.offlineHoldBlocked = true;
							return;
						}

						this.saving = true;
						try {
							const form = (this.$root || document).querySelector('form');
							const fd = form ? new FormData(form) : new FormData();
							fd.set('hold_bill_submit', '1');

							const res = await fetch(this.base + 'pos/insertSale', {
								method: 'POST',
								credentials: 'same-origin',
								headers: { 'X-Requested-With': 'XMLHttpRequest' },
								body: fd
							});

							// Read the body as TEXT first: a PHP notice in front of the
							// JSON must not be mistaken for "the server said no".
							const text = await res.text();
							let json = null;
							try {
								json = JSON.parse(text);
							} catch (e) {
								const hit = text.match(/\{[\s\S]*\}/);
								if (hit) { try { json = JSON.parse(hit[0]); } catch (e2) { json = null; } }
							}

							if (!json || !json.success) {
								this.saving = false;
								Kyahi.alert('error', (json && json.message) ? json.message : 'Could not hold the bill.');
								return;
							}

							// Same destination the old form post used: the hold slip.
							window.location.href = json.redirect
								|| (this.base + 'pos/view_hold?id=' + ((json.data && json.data.suspend_id) ? json.data.suspend_id : ''));
						} catch (err) {
							this.saving = false;
							Kyahi.alert('error', window.PosOffline ? window.PosOffline.errorText(err) : 'Could not hold the bill. Please try again.');
						}
					},

					printOfflineReceipt() {
						if (!this.offlineSaved || !window.PosOffline) { return; }
						window.PosOffline.printHtml(window.PosOffline.receiptHtml(this.offlineSaved));
					},

					async shareOfflineReceipt() {
						if (!this.offlineSaved || !window.PosOffline) { return; }
						const sale = this.offlineSaved;
						const text = 'Receipt ' + sale.offline_ref + ' - ' + window.PosOffline.money(sale.grandtotal);
						try {
							// html2canvas is loaded only when the cashier actually shares,
							// so the POS does not pay for it on every page load.
							const has = window.html2canvas || await this.loadScript(this.base + 'assets/js/html2canvas.min.js');
							if (has) {
								const full = window.PosOffline.receiptHtml(sale);
								const style = (full.match(/<style>[\s\S]*?<\/style>/) || [''])[0];
								const body = (full.match(/<body>([\s\S]*)<\/body>/) || ['', ''])[1];

								const holder = document.createElement('div');
								holder.style.position = 'fixed';
								holder.style.left = '-10000px';
								holder.style.width = '80mm';
								holder.style.background = '#fff';
								holder.innerHTML = style + body;
								document.body.appendChild(holder);

								const canvas = await window.html2canvas(holder, { scale: 2, backgroundColor: '#ffffff' });
								holder.remove();

								const blob = await new Promise((r) => canvas.toBlob(r, 'image/png'));
								const file = new File([blob], 'receipt-' + sale.offline_ref + '.png', { type: 'image/png' });
								if (navigator.canShare && navigator.canShare({ files: [file] })) {
									await navigator.share({ files: [file], title: 'Receipt', text: text });
									return;
								}
							}
							await navigator.share({ title: 'Receipt', text: text });
						} catch (e) { /* the cashier closed the share sheet */ }
					},

					loadScript(src) {
						return new Promise((resolve) => {
							const s = document.createElement('script');
							s.src = src;
							s.onload = () => resolve(true);
							s.onerror = () => resolve(false);
							document.head.appendChild(s);
						});
					},

					finishOfflineSale() {
						// Reset in place. A reload would need the service worker to be
						// ready, which it may not be on a brand-new device.
						this.offlineSaved = null;
						// The next cart is a different sale and needs its own reference.
						this.cartStamp = Date.now();
						this.items = [];
						this.discount = '0';
						// The finished customer does not carry over: the next buyer at the
						// counter is a new one, so the field returns to walk-in until the
						// cashier picks or adds somebody.
						this.resetToWalkIn();
						this.walkInName = '';
						this.paid = 0; this.transferPaid = 0; this.transferPaidBank = 0;
						this.cheque = ''; this.cardNumb = ''; this.addiCardNumb = '';
						this.depositUsed = 0; this.selectedDeposit = 0;
						this.holdDesc = '';
						this.barcode = '';
						this.barcodeResults = [];
						this.searchTerm = '';
						this.showPayment = false;
					},
			// ---- math ----
			gross() {
				return this.items.reduce(function (s, it) { return s + (parseFloat(it.price) || 0) * (parseFloat(it.qty) || 0); }, 0);
			},
			discAmt() {
				const d = String(this.discount || '').trim();
				if (d === '' || d === '0') return 0;
				if (d.indexOf('%') >= 0) {
					const pct = parseFloat(d) || 0;
					return this.gross() * (pct / 100);
				}
				return parseFloat(d) || 0;
			},
			subtotal() { return this.gross() - this.discAmt(); },
			taxAmt() { return this.subtotal() * (this.tax / 100); },
			grandTotal() { return this.subtotal() + this.taxAmt(); },
			totalItems() {
				return this.items.reduce(function (s, it) { return (parseFloat(it.price) > 0) ? s + (parseFloat(it.qty) || 0) : s; }, 0);
			},
			money(n) {
				const v = parseFloat(n) || 0;
				return v.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
			},
			// Quantities accumulate as floats, so 0.1 + 0.2 must not become
			// 0.30000000000000004 on a line.
			roundQty(q) {
				const v = parseFloat(q);
				return isNaN(v) ? 0 : Math.round(v * 1000) / 1000;
			},
			// A quantity written the way a shop writes it: 0.5 -> "1/2",
			// 0.25 -> "1/4", 1.5 -> "1 1/2". Anything that is not a conventional
			// fraction (0.7, 1.15) stays a plain decimal, so nothing is invented.
			qtyLabel(q) {
				const v = parseFloat(q);
				if (!v || isNaN(v)) { return '0'; }

				const sign = (v < 0) ? '-' : '';
				const abs = Math.abs(v);
				const whole = Math.floor(abs);
				const frac = abs - whole;

				if (frac < 0.0001) { return sign + String(whole); }

				// Smallest denominator first, so 0.5 reads "1/2" and never "2/4".
				const dens = [2, 3, 4, 5, 6, 8];
				for (let k = 0; k < dens.length; k++) {
					const den = dens[k];
					const num = Math.round(frac * den);
					if (num < 1 || num >= den) { continue; }
					if (Math.abs(frac - (num / den)) > 0.01) { continue; }
					const div = this.qtyGcd(num, den);
					return sign + (whole > 0 ? whole + ' ' : '') + (num / div) + '/' + (den / div);
				}

				return sign + String(this.roundQty(abs));
			},
			qtyGcd(a, b) {
				a = Math.abs(a);
				b = Math.abs(b);
				while (b) { const t = a % b; a = b; b = t; }
				return a || 1;
			},
			priceFor(code) {
				const p = this.products.find(function (x) { return x.code === code; });
				if (!p) return 0;
				if (this.priceMode === 'wholesale') {
					const w = parseFloat(p.wholesale) || 0;
					if (w > 0) return w;
				}
				return parseFloat(p.price) || 0;
			},
			scrollCartToBottom() {
				this.$nextTick(() => {
					const el = this.$refs.cartItems;
					if (el) el.scrollTop = el.scrollHeight;
				});
			},
			change() {
				const dep = (parseFloat(this.depositUsed) || 0);
				if (String(this.paidBy) === DEBIT_METHOD_ID) return 0;
				if (String(this.paidBy) === GIFT_CARD_METHOD_ID) {
					const gv = parseFloat(this.paid) || 0;
					return gv >= this.grandTotal() ? 0 : this.grandTotal() - gv - dep;
				}
				const allPaid = (parseFloat(this.paid) || 0) + (parseFloat(this.transferPaid) || 0) + (parseFloat(this.transferPaidBank) || 0) + dep;
				return this.grandTotal() - allPaid;
			},
			canSubmit() {
				if (this.items.length === 0) return false;
				return Math.round(this.change() * 100) === 0;
			},
			applyDeposit() {
				if (!this.selectedDeposit || this.selectedDeposit <= 0) {
					this.depositUsed = 0;
					return;
				}
				const gt = this.grandTotal();
				this.depositUsed = Math.min(this.selectedDeposit, gt);
				this.paid = Math.max(0, gt - this.depositUsed);
			},
			onDepositChange() {
				const dep = Math.min(Math.max(parseFloat(this.depositUsed) || 0, 0), this.selectedDeposit);
				this.depositUsed = dep;
				const gt = this.grandTotal();
				const other = (parseFloat(this.transferPaid) || 0) + (parseFloat(this.transferPaidBank) || 0);
				this.paid = Math.max(0, gt - dep - other);
			},

			// Enter posts the sale only when it is pressed on the Submit button:
			// a button's own activation is left untouched, but Enter inside a
			// text field / select would implicitly submit the form, so it is
			// swallowed. The scan box's Enter is safe either way - its own
			// handler has already run and added the scanned line.
			onEnterKey(e) {
				const tag = String((e.target && e.target.tagName) || '').toUpperCase();
				if (tag === 'BUTTON' || tag === 'A') { return; }
				if (tag === 'INPUT' || tag === 'SELECT' || tag === 'TEXTAREA') { e.preventDefault(); }
			},

			// The engine's catalogue is this outlet's LIVE stock. The list baked into
			// the page also carries the shop's other active products (no stock row
			// here) so the product search can find them - keep those when the
			// engine's copy lands, otherwise they would vanish a second after load.
			mergeCatalogue(live) {
				const have = {};
				const merged = [];
				// One entry per code on the way in as well: the offline catalogue is
				// built from the same outlet view and can repeat a code just like the
				// page-rendered list, which would break the grid again a second after
				// the page finished loading.
				live.forEach((p) => {
					const code = String(p.code);
					if (have[code]) { return; }
					have[code] = true;
					merged.push(p);
				});
				this.products.forEach((p) => {
					const code = String(p.code);
					if (have[code]) { return; }
					have[code] = true;
					merged.push(p);
				});
				return merged;
			},

			// ---- helpers ----
			// One matcher for BOTH search boxes: every word typed must appear in the
			// product NAME or in its CODE. So "golden oats" finds "Rolled Oats Golden
			// Penny" and "12" finds product code 12.
			tokenMatch(name, code, term) {
				const t = String(term || '').toLowerCase().trim();
				if (!t) { return true; }
				const n = String(name || '').toLowerCase();
				const c = String(code || '').toLowerCase();
				const tokens = t.split(/\s+/);
				for (let i = 0; i < tokens.length; i++) {
					if (tokens[i] && n.indexOf(tokens[i]) === -1 && c.indexOf(tokens[i]) === -1) {
						return false;
					}
				}
				return true;
			},
			matches(name, code) {
				return this.tokenMatch(name, code, this.searchTerm);
			},

			// ---- product grid ----
			// The catalogue can hold thousands of lines, so only a window of it is
			// ever built into the DOM (see the grid markup). This does not change
			// WHAT is offered - the same list, the same matcher - only how much of
			// it is on the page at once.
			gridLimit: 60,
			gridProducts() {
				const t = String(this.searchTerm || '').trim();
				const seen = {};
				const out = [];
				for (let i = 0; i < this.products.length; i++) {
					const p = this.products[i];
					const code = String(p.code);
					// ONE card per product, whatever the source: the outlet's stock
					// view can hand the same code over more than once (two inventory
					// rows for it), and a duplicated x-for key makes Alpine re-use the
					// wrong card - the search then shows cards that do not match the
					// term. The first occurrence wins, as the server reads it.
					if (seen[code]) { continue; }
					if (t && !this.tokenMatch(p.name, p.code, t)) { continue; }
					seen[code] = true;
					out.push(p);
				}
				return out;
			},
			visibleProducts() {
				return this.gridProducts().slice(0, this.gridLimit);
			},
			hiddenProductCount() {
				return Math.max(0, this.gridProducts().length - this.gridLimit);
			},
			showMoreProducts() {
				this.gridLimit += 60;
			},

			// ---- Collection (Set) Sale ------------------------------------------
			// A set is a list of real products. Adding one drops each member onto the
			// cart as its own line, so the ordinary per-item inventory deduction runs and
			// the receipt lists exactly what has to be picked off the shelf.
			setDef(code) {
				const c = String(code || '').toLowerCase();
				return this.sets.find(function (s) { return String(s.code).toLowerCase() === c; }) || null;
			},
			setNameOf(code) {
				const def = this.setDef(code);
				return def ? def.name : String(code || '');
			},
			// Sum of the members at the CURRENT price mode — a set has no price of its own.
			setTotal(code) {
				const def = this.setDef(code);
				if (!def) { return 0; }
				const useWholesale = (this.priceMode === 'wholesale');
				return (def.members || []).reduce(function (s, m) {
					const w = parseFloat(m.wholesale_price) || 0;
					const p = (useWholesale && w > 0) ? w : (parseFloat(m.price) || 0);
					return s + p * (parseInt(m.qty, 10) || 1);
				}, 0);
			},
			showSetReasonNow(name, reason) {
				this.setReasonTitle = name;
				this.setReasonText = reason || '';
				this.showSetReason = true;
			},
			// Indexes of the cart lines that belong to one set.
			setLines(ref) {
				const out = [];
				for (let i = 0; i < this.items.length; i++) {
					if (this.items[i].setRef === ref) { out.push(i); }
				}
				return out;
			},
			// True only for the first line of a set, so the header is drawn once.
			setStart(i) {
				const it = this.items[i];
				if (!it || !it.setRef) { return false; }
				const prev = this.items[i - 1];
				return !prev || prev.setRef !== it.setRef;
			},
			// "2 Sets" while the group is complete, otherwise an honest "incomplete set 4/5".
			setHeader(ref) {
				const def = this.setDef(ref);
				const total = def ? (def.members || []).length : 0;
				const lines = this.setLines(ref);
				let min = null;
				for (let k = 0; k < lines.length; k++) {
					const q = parseInt(this.items[lines[k]].qty, 10) || 0;
					min = (min === null) ? q : Math.min(min, q);
				}
				if (min === null) { min = 0; }

				if (total > 0 && lines.length === total) {
					return (min <= 1) ? ('1 ' + this.t.set) : (min + ' ' + this.t.sets);
				}
				return this.t.incompleteSet + ' ' + lines.length + '/' + (total > 0 ? total : '?');
			},
			// Removing a whole set — one tap, no confirmation.
			removeSet(ref) {
				for (let i = this.items.length - 1; i >= 0; i--) {
					if (this.items[i].setRef === ref) { this.items.splice(i, 1); }
				}
			},
			// A second set needs a second complete round of stock.
			canAddSet(code, members) {
				const def = this.setDef(code);
				if (!def || !def.sellable) { return false; }

				const lines = this.setLines(code);
				const onCart = lines.length
					? Math.min.apply(null, lines.map(i => parseInt(this.items[i].qty, 10) || 0))
					: 0;
				const needed = onCart + 1;

				const list = members || def.members || [];
				for (let k = 0; k < list.length; k++) {
					const req = parseInt(list[k].qty, 10) || 1;
					if ((parseFloat(list[k].in_stock) || 0) < (req * needed)) { return false; }
				}
				return true;
			},
			async addSet(code) {
				const def = this.setDef(code);
				if (!def) { Kyahi.alert('error', this.t.setNotFound); return; }

				if (!def.sellable) { this.showSetReasonNow(def.name, def.reason); return; }

				// Fresh availability when the line is up; the cached copy when it is down.
				let members = def.members || [];
				if (!this.offlineNow()) {
					try {
						const d = await this.netGet(this.base + 'pos/getSetDetail?code=' + encodeURIComponent(code) + '&outlet_id=' + encodeURIComponent(this.outlet), 8000);
						if (d && d.set_name === '') {
							this.showSetReasonNow(def.name, d.reason || '');
							return;
						}
						if (d && d.set_name && d.items) { members = d.items; }
					} catch (e) {
						if (window.PosOffline) { window.PosOffline.markOffline(); }
					}
				}

				if (!this.canAddSet(code, members)) {
					this.showSetReasonNow(def.name, def.reason || '');
					return;
				}

				const useWholesale = (this.priceMode === 'wholesale');

				for (let k = 0; k < members.length; k++) {
					const m = members[k];
					const w = parseFloat(m.wholesale_price) || 0;
					const price = (useWholesale && w > 0) ? w : (parseFloat(m.price) || 0);

					// ALWAYS its own line: never merged into a line the cashier added by hand,
					// so removing the set removes exactly its own items.
					this.items.push({
						pcode: m.pcode,
						name: m.name,
						category: '',
						price: Math.max(price, this.floorFor(m.pcode)),
						retail: parseFloat(m.price) || 0,
						wholesale: w,
						qty: parseInt(m.qty, 10) || 1,
						setRef: def.code
					});
				}

				this.scrollCartToBottom();
			},
			async netGet(url, ms) {
				const ctrl = ('AbortController' in window) ? new AbortController() : null;
				let timer = null;
				if (ctrl) { timer = setTimeout(() => ctrl.abort(), ms || 8000); }
				try {
					const res = await fetch(url, { signal: ctrl ? ctrl.signal : undefined });
					return await res.json();
				} finally {
					if (timer) { clearTimeout(timer); }
				}
			},

			// True when we already KNOW the line is down, so a tap can skip the
			// network entirely instead of waiting for a timeout first.
			offlineNow() {
				if (navigator.onLine === false) { return true; }
				return !!(window.PosOffline && window.PosOffline.isOffline());
			},

			// The cached catalogue entry, in the shape getProductDetail returns.
			cachedProd(pcode) {
				const p = window.PosOffline ? window.PosOffline.findProduct(pcode) : null;
				if (!p) { return null; }
				return {
					prod_name: p.name,
					price: p.price,
					wholesale_price: p.wholesale,
					product_category: p.category,
					qty: p.qty
				};
			},

			/*
			 * Adding an item used to be painfully slow offline. The cause was NOT the
			 * offline queue: a bare fetch() has no timeout, so when DNS was dead the
			 * browser sat on the request for tens of seconds before giving up, and
			 * ONLY THEN did we fall back to the cached catalogue. Worse, nothing told
			 * the engine the line had died, so EVERY tap repeated the same wait.
			 *
			 * Now: if we already know we are offline, answer from the cache with no
			 * network attempt at all; otherwise cap the wait and flip the engine to
			 * offline on the first failure so the next tap is instant.
			 */
			async getProd(pcode) {
				if (this.offlineNow()) {
					const cached = this.cachedProd(pcode);
					if (cached) { return cached; }
				} else {
					try {
						const d = await this.netGet(this.base + 'pos/getProductDetail?pcode=' + encodeURIComponent(pcode) + '&outlet_id=' + encodeURIComponent(this.outlet), 8000);
						if (d && d.prod_name) { return d; }
					} catch (e) {
						if (window.PosOffline) { window.PosOffline.markOffline(); }
					}
				}

				const fallback = this.cachedProd(pcode);
				if (fallback) { return fallback; }
				throw new Error('unknown-product');
			},
			searchBarcode(term) {
				const t = String(term || '').toLowerCase().trim();
				if (!t) { return []; }

				const hits = [];
				const seen = {};

				// Collection Sale: a set is offered next to the products, so the same
				// search box reaches it — including on a phone, which has no product
				// grid to tap. Tapping the hit runs addSet() through selectResult().
				if (this.collectionSale) {
					for (let s = 0; s < this.sets.length; s++) {
						const set = this.sets[s];
						const setKey = String(set.code || '');
						if (seen[setKey]) { continue; }
						if (!this.tokenMatch(set.name, set.code, t)) { continue; }
						seen[setKey] = true;
						hits.push({
							code: set.code,
							name: set.name,
							category: this.t.set,
							price: parseFloat(set.retail_total) || 0,
							wholesale: parseFloat(set.wholesale_total) || 0,
							// Shown next to the name; a set keeps its place in the list even
							// when short of stock, because the reason is worth telling.
							qty: parseInt(set.sets_available, 10) || 0
						});
					}
				}

				for (let i = 0; i < this.products.length; i++) {
					const p = this.products[i];
					const codeKey = String(p.code || '');
					if (seen[codeKey]) { continue; }
					// Only offer what can actually be sold: a product with no stock left
					// is never suggested (offline and online share this one list).
					if ((parseFloat(p.qty) || 0) <= 0) { continue; }
					if (!this.tokenMatch(p.name, p.code, t)) { continue; }
					seen[codeKey] = true;
					hits.push(p);
				}

				// Exact code first, then codes starting with the term, then name matches.
				const rank = function (code) {
					if (code === t) { return 0; }
					if (code.indexOf(t) === 0) { return 1; }
					return 2;
				};
				hits.sort(function (a, b) {
					return rank(String(a.code || '').toLowerCase()) - rank(String(b.code || '').toLowerCase());
				});

				return hits.slice(0, 10);
			},
			onBarcodeInput() {
				this.barcodeResults = this.searchBarcode(this.barcode);
			},
			closeBarcodeResults() {
				if (this.barcodeResults.length > 0) { this.barcodeResults = []; }
			},
			focusBarcode() {
				this.barcode = '';
				this.closeBarcodeResults();
			},
			selectResult(p) {
				const code = (p && p.code) ? p.code : '';
				if (!code) { return; }
				this.barcode = '';
				this.closeBarcodeResults();
				this.addProduct(code);
			},
			async addByBarcode() {
				const typed = (this.barcode || '').trim();
				if (!typed) { return; }
				const typedLower = typed.toLowerCase();
				const exact = this.products.find(function (p) { return String(p.code).toLowerCase() === typedLower; });
				const results = this.searchBarcode(typed);
				this.barcode = '';
				this.closeBarcodeResults();
				if (exact) { await this.addProduct(exact.code); return; }
				if (results.length > 0) { await this.addProduct(results[0].code); return; }
				await this.addProduct(typed);
			},
			async addProduct(pcode) {
				// A set code typed or scanned into the same box adds the whole set.
				if (this.collectionSale && this.setDef(pcode)) { await this.addSet(pcode); return; }

				try {
					const d = await this.getProd(pcode);
					if (!d || !d.prod_name) { this.notFound(pcode); return; }
					// The code resolved, so any not-found modal left open from an earlier
					// scan must go - otherwise a rescan would add the line behind it.
					this.showNotFound = false;
					const retail = parseFloat(d.price) || 0;
					const wholesale = parseFloat(d.wholesale_price) || 0;
					const price = (this.priceMode === 'wholesale' && wholesale > 0) ? wholesale : retail;
					const qty = parseFloat(d.qty) || 0;
					if (qty <= 0 && !this.allowOversell()) { this.showOutStock = true; return; }

					const existing = this.items.find(function (it) { return it.pcode === pcode; });
					if (existing) {
						const next = this.roundQty(existing.qty + 1);
						if (this.allowOversell() || qty >= next) { existing.qty = next; }
						else { this.showOutStock = true; }
					} else {
						this.items.push({ pcode: pcode, name: d.prod_name, category: d.product_category || '', price: Math.max(price, this.floorFor(pcode)), retail: retail, wholesale: wholesale, qty: 1 });
						this.scrollCartToBottom();
					}
				} catch (e) {
					// A product this outlet has no stock row for is listed so the search
					// can find it, but it is not in the offline catalogue. Say "out of
					// stock" rather than leaving the tap silent.
					const local = this.products.find((p) => String(p.code) === String(pcode));
					if (local && (parseFloat(local.qty) || 0) <= 0) { this.showOutStock = true; return; }
					// Offline the catalogue is a snapshot, so "not in the cache" is not
					// the same as "no such product" - say which one it is.
					if (this.offlineNow()) {
						Kyahi.alert('error', this.offlineMode
							? 'This product is not in the offline catalogue on this device, so it cannot be sold until the connection returns.'
							: Kyahi.netError(e, { silent: true }));
						return;
					}
					this.notFound(pcode);
				}
			},
			// A code that matches nothing in the catalogue. The cashier gets a modal,
			// not a toast: the box has already been cleared, so a toast would leave
			// them with no way to see what was scanned.
			notFound(pcode) {
				this.notFoundCode = String(pcode || '');
				this.showNotFound = true;
			},
			async plus(i) {
				const it = this.items[i];
				const next = this.roundQty(it.qty + 1);
				try {
					const d = await this.getProd(it.pcode);
					const qty = parseFloat(d.qty) || 0;
					if (this.allowOversell() || qty >= next) { it.qty = next; } else { this.showOutStock = true; }
				} catch (e) {
					// "Could not read the stock figure" is a real, different problem from
					// "the product does not exist" - so say that, not "Network error".
					Kyahi.alert('error', this.offlineMode
						? 'This product is not in the offline catalogue on this device, so its quantity cannot be changed until the connection returns.'
						: Kyahi.netError(e, { silent: true }));
				}
			},
			minus(i) {
				const it = this.items[i];
				if (it.qty > 1) { it.qty = this.roundQty(it.qty - 1); return; }
				// Below one the till steps down to the half unit instead of refusing:
				// a shop that sells by halves still needs the button to reach them.
				if (it.qty > HALF_UNIT) { it.qty = HALF_UNIT; return; }
				this.showMinQty = true;
			},
			async setQty(i, qty) {
				const it = this.items[i];
				// A fraction is a real sale (½ kg, ¼ litre), so the only floor is
				// "more than nothing" — 0, a blank and a minus still bounce.
				const v = this.roundQty(qty);
				if (!v || v <= 0) { it.qty = 1; this.showMinQty = true; return; }
				try {
					const d = await this.getProd(it.pcode);
					const stock = parseFloat(d.qty) || 0;
					if (this.allowOversell() || stock >= v) { it.qty = v; } else { it.qty = 1; this.showOutStock = true; }
				} catch (e) { }
			},
			setPrice(i, price) {
				const it = this.items[i];
				// Freeze the anchor at the price the line had BEFORE this edit, so a
				// hand-typed price also shows up in the adjustment fields.
				const anchor = this.baseOf(it);
				const v = parseFloat(price);
				it.price = this.applyFloor(it, (isNaN(v) || v < 0) ? 0 : v);
				this.syncAdj(i, anchor);
			},
			// Purchase price = a HARD FLOOR: the shop never sells below what it paid for the
			// item. 0 (nothing on file) means there is nothing to enforce.
			floorFor(pcode) {
				const list = this.products || [];
				for (let k = 0; k < list.length; k++) {
					if (list[k].code === pcode) { return parseFloat(list[k].cost) || 0; }
				}
				return 0;
			},
			// Clamp a price to the floor and say so ONCE per attempt — typing three digits
			// that all sit under the floor must not fire three toasts.
			applyFloor(it, price) {
				const floor = this.floorFor(it.pcode);

				if (floor > 0 && price < floor) {
					if (!it.floorHit) {
						it.floorHit = true;
						Kyahi.alert('error', (this.t.floor || '') + ': ' + this.money(floor));
					}
					return floor;
				}

				it.floorHit = false;
				return price;
			},
			// The list price this line started from — the anchor the adjustment fields
			// measure from. Frozen the first time it is needed and then never moved, so
			// the two fields always describe the same number instead of drifting.
			// Switching retail/wholesale changes what the till CHARGES, not only what
			// the tiles advertise: every line still on its list price is re-priced.
			// A line the cashier haggled over keeps its own price (their adjustment
			// is a decision, not a default).
			setPriceMode(mode) {
				if (mode === 'wholesale' && !this.priceModeAvailable('wholesale')) { return; }
				this.priceMode = mode;

				const wholesaleMode = (mode === 'wholesale');
				this.items.forEach((it) => {
					const list = wholesaleMode ? Number(it.wholesale || 0) : Number(it.retail || 0);
					if (!list) { return; }
					const manual = String(it.adj_minus || '').trim() !== '' || String(it.adj_plus || '').trim() !== '';
					it.base = list;
					if (!manual) { it.price = this.applyFloor(it, list); }
				});
			},
			priceModeAvailable(mode) {
				if (mode !== 'wholesale') { return true; }
				if (!this.showWholesale) { return false; }
				// Useful only if at least one line actually has a wholesale price.
				return this.items.some((it) => Number(it.wholesale || 0) > 0);
			},
			baseOf(it) {
				const b = parseFloat(it.base);
				if (!isNaN(b)) { return b; }
				it.base = parseFloat(it.price) || 0;
				return it.base;
			},
			// "Adjust at POS": the cashier haggles either DOWN (the left field) or UP (the
			// right field) from the list price. Runs on every keystroke, so the price changes
			// as the number is typed. Both fields describe the same number, so typing in one
			// clears the other.
			setAdj(i, sign, raw) {
				const it = this.items[i];

				// Never rewrite the field being typed in: a half-typed "5." must stay put under
				// the caret. Only the OTHER field is cleared.
				if (sign === 'minus') {
					if (raw !== undefined) { it.adj_minus = raw; }
					it.adj_plus = '';
				} else {
					if (raw !== undefined) { it.adj_plus = raw; }
					it.adj_minus = '';
				}

				let down = parseFloat(it.adj_minus) || 0;
				let up = parseFloat(it.adj_plus) || 0;

				if (down < 0) { down = 0; }
				if (up < 0) { up = 0; }

				const next = this.baseOf(it) - down + up;
				it.price = this.applyFloor(it, next < 0 ? 0 : next);
			},
			syncAdj(i, anchor) {
				const it = this.items[i];
				const base = (anchor === undefined) ? this.baseOf(it) : anchor;
				const delta = Math.round(((parseFloat(it.price) || 0) - base) * 100) / 100;
				it.adj_minus = delta < 0 ? Math.abs(delta) : '';
				it.adj_plus = delta > 0 ? delta : '';
			},
			removeItem(i) { this.items.splice(i, 1); },
			// What the whole basket cost the shop. The discount floor is measured
			// against this, not against one line: a cashier may take profit out of a
			// sale, but the sale may never end below what the goods cost to buy.
			costTotal() {
				return this.items.reduce((s, it) => s + (this.floorFor(it.pcode) * (parseFloat(it.qty) || 0)), 0);
			},
			// The largest discount the floor allows right now.
			maxDiscount() {
				const cost = this.costTotal();
				if (cost <= 0) { return this.gross(); }
				return Math.max(0, Math.round((this.gross() - cost) * 100) / 100);
			},
			applyDiscount() {
				const d = String(this.discount || '').trim();
				if (d && d.indexOf('%') < 0 && parseFloat(d) >= this.gross()) {
					Kyahi.alert('error', this.t.discountTooBig);
					this.discount = '0';
					return;
				}

				// The purchase price is a HARD FLOOR, discount included. The line
				// clamp already stops a single price going under cost; without this
				// one a cashier could keep every line at list price and then take the
				// profit — and more — out of the total instead.
				const max = this.maxDiscount();
				if (this.discAmt() > max + 0.004) {
					Kyahi.alert('error', this.t.discountBelowCost + ' ' + this.t.discountMaxAllowed + ': ' + this.money(max));
					this.discount = '0';
				}
			},
			cancelSale() { window.location.reload(); },

			// ---- modal openers ----
			openPayment() {
				if (this.items.length === 0) { this.showNoItem = true; return; }
				// Re-read the live state before deciding what may be offered.
				if (window.PosOffline) {
					this.offlineMode = (window.PosOffline.state().status === 'offline');

					// A stale "offline" flag must not decide how THIS payment is taken
					// (the offline banner and the credit/partial/deposit rules). Probe
					// the line again — in the background, so the modal still opens at
					// once — and let the state event correct offlineMode if the line
					// is actually up.
					if (this.offlineMode) { window.PosOffline.ping(true); }
				}
				this.paid = this.grandTotal();
				this.depositUsed = 0;
				this.selectedDeposit = 0;
				this.loadCustomers();
				this.showPayment = true;
			},
			openHold() { if (this.items.length === 0) { this.showNoItem = true; return; } this.loadCustomers(); this.showHold = true; },
			openAddCustomer() { this.showAddCustomer = true; },
			openOpenedBill() { this.loadOpenedBills(''); this.showOpenedBill = true; },
			openTodaySales() { this.loadTodaySales(); this.showTodaySales = true; },

			// ---- ajax ----
			async loadCustomers() {
				if (this.offlineNow()) {
					// Offline: use the cached list straight away, no network attempt.
					this.customers = (window.PosOffline && window.PosOffline.customers().length)
						? window.PosOffline.customers()
						: [];
				} else {
					try {
						const data = await this.netGet(this.base + 'pos/loadCustomer', 8000);
						this.customers = (data && data.categories) ? data.categories : [];
					} catch (e) {
						if (window.PosOffline) { window.PosOffline.markOffline(); }
						this.customers = (window.PosOffline && window.PosOffline.customers().length)
							? window.PosOffline.customers()
							: [];
					}
				}
				// The till opens on the walk-in account: most counter sales go to a face,
				// not to a file, and billing whoever happens to sit first in the list puts
				// the sale on the wrong person's ledger. It is a starting point, not a
				// rule — the field stays searchable and "Add customer" is right beside it.
				const known = this.customers.some((c) => String(c.cust_id) === String(this.selectedCustomer));
				if (!this.selectedCustomer || !known) {
					const walk = this.walkInRow();
					this.selectedCustomer = walk ? walk.cust_id : (this.customers.length ? this.customers[0].cust_id : '');
				}
				const sel = this.customerRow();
				this.custSearch = sel ? this.customerLabel(sel) : '';
				// A deposit balance is a stale figure offline, so it is never
				// offered for spending while disconnected (§7.1).
				this.selectedDeposit = (!this.offlineMode && !this.offlineNow() && sel && parseFloat(sel.cust_deposit) > 0)
					? parseFloat(sel.cust_deposit)
					: 0;
				this.applyDeposit();
				this.syncPaymentMethod();
			},

			// ---- walk-in customer ----
			// The walk-in account is `site_setting.default_customer_id` — the row the
			// shop itself nominates in Settings. The name is only a second opinion:
			// a shop may keep that account under any label ("Counter sale", the
			// owner's own name), and it may also have created a row literally called
			// "Walk-in customer" that Settings does not point at. Checking both means
			// neither a rename nor a re-seed can lose it. The name test is the JS twin
			// of the SQL filter `fullname LIKE '%walk%'`, so it also holds for a list
			// cached on the device.
			isWalkInName(name) {
				return String(name || '').toLowerCase().indexOf('walk') !== -1;
			},
			isWalkInRow(c) {
				if (!c) { return false; }
				if (this.walkInId && String(c.cust_id) === String(this.walkInId)) { return true; }
				return this.isWalkInName(c.cust_name);
			},
			walkInRow() {
				const byId = this.walkInId
					? this.customers.find((c) => String(c.cust_id) === String(this.walkInId))
					: null;
				return byId || this.customers.find((c) => this.isWalkInName(c.cust_name)) || null;
			},
			customerRow() {
				const id = this.selectedCustomer;
				return this.customers.find((c) => String(c.cust_id) === String(id)) || null;
			},
			// What the field shows. The walk-in account is LABELLED, never named: the
			// name on that row may belong to a real person (many shops nominate their
			// own account as the default), and printing it would read as if this sale
			// were billed to them.
			customerLabel(c) {
				return this.isWalkInRow(c) ? (this.t.walkIn || '') : String((c && c.cust_name) || '');
			},
			// What the cashier may choose from. The walk-in is never one of them:
			// nobody can be chased for a sale billed to it, so it stays only the
			// account the till holds until a real customer is picked.
			selectableCustomers() {
				return this.customers.filter((c) => !this.isWalkInRow(c));
			},
			// The customer this sale is really billed to.
			effectiveCustomer() {
				return this.customerRow();
			},
			isWalkInSelected() {
				const c = this.effectiveCustomer();
				return !!c && this.isWalkInRow(c);
			},
			// The Hold picker: the selectable customers plus the walk-in when that
			// is the value already in hand, so the list never lies about whose bill
			// is being held — but it is still not on offer to pick.
			holdCustomerOptions() {
				const list = this.selectableCustomers();
				const cur = this.effectiveCustomer();
				return (cur && this.isWalkInRow(cur)) ? [cur].concat(list) : list;
			},
			// Methods on offer right now: Debit is credit, which a walk-in customer
			// can never be given, and a gift card needs its balance read live (§7.2).
			visiblePaymentMethods() {
				const walkIn = this.isWalkInSelected();
				const offline = this.offlineMode;
				return this.paymentMethods.filter(function (pm) {
					if (String(pm.id) === DEBIT_METHOD_ID) { return !walkIn; }
					if (String(pm.id) === GIFT_CARD_METHOD_ID) { return !offline; }
					return true;
				});
			},
			// Keep the posted method and the one on screen the same: whenever the
			// list changes (customer picked, connection lost) the current value must
			// still be on offer, or the till would post a method it never showed.
			syncPaymentMethod() {
				const shown = this.visiblePaymentMethods();
				if (shown.some((pm) => String(pm.id) === String(this.paidBy))) { return; }
				this.paidBy = shown.length ? shown[0].id : '';
			},

			filteredCustomers() {
				const list = this.selectableCustomers();
				const raw = String(this.custSearch || '').trim();
				// The field opens holding the walk-in label. Treat that — and an empty
				// field — as "nothing typed yet", so the list under it is the whole
				// customer book instead of a one-word search that matches nobody.
				if (!raw || raw === String(this.t.walkIn || '')) { return list; }
				const t = raw.toLowerCase();
				return list.filter(function (c) {
					const n = String(c.cust_name || '').toLowerCase();
					const id = String(c.cust_id || '').toLowerCase();
					return n.indexOf(t) >= 0 || id.indexOf(t) >= 0;
				});
			},
			pickCustomer(c) {
				this.selectedCustomer = c.cust_id;
				this.custSearch = c.cust_name;
				this.selectedDeposit = (parseFloat(c.cust_deposit) > 0) ? parseFloat(c.cust_deposit) : 0;
				this.applyDeposit();
				this.syncPaymentMethod();
				this.showCust = false;
				this.custOpen = false;
			},
			// Back to an anonymous sale. The walk-in row is the shop's own
			// fallback account, so the till keeps a valid customer id to post.
			useWalkIn() {
				const walk = this.walkInRow();
				this.selectedCustomer = walk ? walk.cust_id : '';
				this.custSearch = walk ? this.customerLabel(walk) : '';
				this.selectedDeposit = 0;
				this.applyDeposit();
				this.syncPaymentMethod();
				this.custOpen = false;
			},
			// After a completed sale the till must not keep the finished customer: the
			// next buyer is usually somebody else, and a name left in the field is how
			// a sale ends up billed to the previous customer. Back to walk-in — and
			// only the customer resets; the cashier may change it whenever they like
			// or add a new one from the button beside the field.
			resetToWalkIn() {
				const walk = this.walkInRow();
				this.selectedCustomer = walk ? walk.cust_id : '';
				this.custSearch = walk ? this.customerLabel(walk) : '';
				this.selectedDeposit = 0;
				this.depositUsed = 0;
				this.applyDeposit();
				this.syncPaymentMethod();
				this.custOpen = false;
			},
			async checkGiftCard() {
				if (!this.cardNumb || String(this.paidBy) !== GIFT_CARD_METHOD_ID) return;
				try {
					const res = await fetch(this.base + 'pos/loadGiftCardValue?card_numb=' + encodeURIComponent(this.cardNumb));
					const data = await res.json();
					if (data.errorMsg === 'success') {
						this.paid = parseFloat(data.value) || 0;
					} else {
						this.paid = 0;
						this.cardNumb = '';
						Kyahi.alert('error', this.t.cardInvalid);
					}
				} catch (e) {
					// The balance could not be read, so the card cannot be trusted for
					// this sale: say why, and leave the till on a method that works.
					this.paid = 0;
					Kyahi.netError(e, { prefix: this.t.cardInvalid });
				}
			},
			onPaymentMethodChange() {
				// Legacy behavior: switching payment method clears the tendered amount,
				// so Debit (and other methods) must be re-entered from zero.
				this.paid = 0;
				this.transferPaid = 0;
				this.transferPaidBank = 0;
				this.cheque = '';
				this.cardNumb = '';
				this.addiCardNumb = '';
			},
			async loadTodaySales() {
				this.todayOffline = false;
				if (this.offlineNow()) {
					// Today's totals live only on the server. Never hang on them.
					this.todayOffline = true;
					this.today = { todaydate: '', totalCash: 0, totalNett: 0, totalVisa: 0, totalMaster: 0, totalCheque: 0, totalAmt: 0 };
					return;
				}
				try {
					const data = await this.netGet(this.base + 'pos/loadTodaySales?outlet_id=' + encodeURIComponent(this.outlet), 8000);
					this.today = data || {};
				} catch (e) {
					if (window.PosOffline) { window.PosOffline.markOffline(); }
				}
			},
			async loadOpenedBills(q) {
				if (this.offlineNow()) {
					// Opening or searching held bills needs the server. Leave the
					// list this page was rendered with rather than hanging.
					return;
				}
				try {
					const res = await fetch(this.base + 'pos/getopenedBill?q=' + encodeURIComponent(q || ''));
					this.openedBillsHtml = await res.text();
				} catch (e) { this.openedBillsHtml = ''; }
			},
			async saveCustomer() {
				// Same single-submission rule as the sale Submit: the first click
				// locks the button so a second one cannot create the customer twice.
				if (this.savingCustomer) { return; }
				if (!this.newCust.fn) { Kyahi.alert('error', '<?php echo addslashes($this->lang->line('enter_customer_name')); ?>'); return; }
				this.savingCustomer = true;
				try {
					// POST + JSON: CSRF only checks POST, and a write reachable from a
					// GET is a write any page can trigger for the cashier.
					const data = await Kyahi.postJSON(this.base + 'pos/addNewCustomer', this.newCust);
					if (data && data.success && data.data && data.data.cust_id) {
						this.newCust = { fn: '', em: '', mb: '' };
						this.showAddCustomer = false;
						await this.loadCustomers();
						this.selectedCustomer = data.data.cust_id;
						this.custSearch = data.data.cust_name || '';
						this.custOpen = false;
						this.syncPaymentMethod();
						Kyahi.alert('success', data.message);
					} else {
						Kyahi.alert('error', (data && data.message) ? data.message : this.t.customerNotSaved);
					}
				} catch (e) { Kyahi.netError(e); }
				this.savingCustomer = false;
			},
			onSubmit(e) {
				// A sale/hold submit is already in flight — swallow every repeat
				// submit event so the bill is never posted twice (a double-click
				// on Submit used to send the receipt to the server twice).
				if (this.saving) { e.preventDefault(); return; }

				const submitter = (e.submitter && e.submitter.name) ? e.submitter.name : '';

				// A held bill is NOT a sale, so a hold may never fall through to the
				// sale submit below. The hold modal's button calls submitHold();
				// this is the safety net for a page still carrying the old one.
				if (submitter === 'hold_bill_submit') {
					e.preventDefault();
					this.submitHold();
					return;
				}

				// Debit is credit. A walk-in customer has nobody to chase for the
				// money, so it can never be given one — the dropdown hides it, so
				// reaching here means a stale page or a form that was tampered with.
				if (String(this.paidBy) === DEBIT_METHOD_ID && this.isWalkInSelected()) {
					e.preventDefault();
					Kyahi.alert('error', this.t.walkInCreditNeedsAccount || this.t.walkInNoDebit || '');
					return;
				}

				if (this.items.length === 0) { e.preventDefault(); this.showNoItem = true; return; }

				const engineOn = !!(window.PosOffline && window.PosOffline.isEnabled());

				// Credit / partial payment / deposit while offline get an explanation,
				// not a generic validation error (§7.1).
				if (engineOn && this.offlineMode) {
					const blocked = window.PosOffline.checkOfflinePayment(this.saleContext());
					if (blocked) {
						e.preventDefault();
						this.showPayment = false;
						this.offlineCredit = blocked;
						return;
					}
				}

				if (this.showPayment && !this.canSubmit()) {
					e.preventDefault();
					Kyahi.alert('error', this.t.exactPayable);
					return;
				}

				// No engine (feature off, or IndexedDB unavailable) -> keep today's
				// plain form post, unchanged. Lock the flag first so a second click
				// cannot post the same sale again while the browser navigates.
				if (!engineOn) { this.saving = true; return; }

				e.preventDefault();
				this.submitSaleOfflineAware();
			}
		};
	}
</script>

</body>
</html>
