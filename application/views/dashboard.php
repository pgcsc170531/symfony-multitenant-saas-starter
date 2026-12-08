<?php
    require_once 'includes/tailwind_header.php';

    // This view is also loaded by a few legacy controllers (Expenses::index,
    // Pnl::index) whose only job is "show the home page". They do not build the
    // Dashboard controller's data, so resolve the two labels here instead of
    // relying on variables that may not exist — a Notice in a view becomes a
    // visible error block and a sideways scroll on a phone.
    $lang_dashboard  = isset($lang_dashboard) ? $lang_dashboard : $this->lang->line('dashboard');
    $lang_show_value = isset($lang_show_value) ? $lang_show_value : $this->lang->line('show_value');
    $lang_hide_value = isset($lang_hide_value) ? $lang_hide_value : $this->lang->line('hide_value');
?>
<div class="w-full" x-data="dashApp()" x-init="load()">
	<?php
        // `setup_completed` is passed by Dashboard; other controllers that reuse
        // this view (Pnl::index does) do not pass it, so ask before reading it.
        if (($user_role == '1' || $user_role == '2') && isset($setup_completed) && $setup_completed != '1') {
            ?>
	<div class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
		<span><?php echo $this->lang->line('business_profile_prompt'); ?></span>
		<a href="<?=base_url()?>setting/business_profile" class="rounded bg-amber-600 px-3 py-1.5 font-medium text-white hover:bg-amber-700"><?php echo $this->lang->line('business_profile'); ?></a>
	</div>
	<?php
        }
    ?>

	<div class="mb-4 flex flex-wrap items-center justify-between gap-2 sm:mb-6">
		<h1 class="text-xl font-semibold text-gray-900 sm:text-2xl"><?php echo $lang_dashboard; ?></h1>
		<?php /* ONE toggle for every figure below it. The label says what the press
		         will DO ("Hide value" while amounts are showing), and aria-pressed
		         carries the state for a screen reader. Six per-card eyes became this:
		         a cashier who hides the screen for a customer had to press three. */ ?>
		<button type="button" @click="toggleAll()" :aria-pressed="shown ? 'true' : 'false'"
			:title="shown ? labels.hide : labels.show" :aria-label="shown ? labels.hide : labels.show"
			class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 text-xs font-medium text-gray-700 hover:bg-gray-50 md:min-h-0 md:py-1.5">
			<svg x-show="!shown" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-4 w-4 shrink-0">
				<path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573 3.007-9.963-7.178Z" />
				<path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
			</svg>
			<svg x-show="shown" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-4 w-4 shrink-0">
				<path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88" />
			</svg>
			<span x-text="shown ? labels.hide : labels.show"></span>
		</button>
	</div>

	<?php
        // The SAME partial the daily report shows, under the page title so the
        // screen still says what it is before it says what is wrong. The dashboard
        // used to present "Today's Sales" as if it were the whole day, while tills
        // were still holding sales that were not in it. Admin-only: it is about the
        // shop's money, not the cashier's till.
        require __DIR__ . '/includes/offline_report_flag.php';
        ?>

	<?php
        // RESTAURANT MODE ONLY — the one reminder that matters to a kitchen.
        // A day with no running cost on record has no margin, so the silence is what
        // costs money. Shown to anyone who may enter it, and disappears the moment
        // today's sheet exists. Nothing else on this page changes.
        $rc_nudge = false;

        if ($this->Constant_model->get_restaurant_mode() && $this->Constant_model->can('running_cost')) {
            $rc_outlet = (int) $this->session->userdata('user_outlet');

            if ($rc_outlet > 0) {
                $rc_nudge = ($this->Constant_model->running_cost_sheet($rc_outlet, date('Y-m-d')) === null);
            } else {
                $rc_row = $this->db->query(
                    "SELECT COUNT(*) AS n FROM restaurant_running_costs WHERE cost_date = ?",
                    array(date('Y-m-d'))
                )->row();
                $rc_nudge = !($rc_row && (int) $rc_row->n > 0);
            }
        }
    ?>
	<?php if ($rc_nudge) { ?>
	<div class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-gray-200 bg-white px-4 py-3 text-sm text-gray-700 shadow-sm">
		<span><?php echo $this->lang->line('running_cost_not_today'); ?></span>
		<a href="<?=base_url()?>restaurant/running_cost" class="rounded bg-accent px-3 py-1.5 font-medium text-white hover:bg-accent-dark"><?php echo $this->lang->line('running_cost_today'); ?></a>
	</div>
	<?php } ?>

	<?php
        // Daily pulse cards — every amount stays masked until its eye icon is clicked,
        // unless the business chose "shown" as the default in Business Profile.
        $lang_show_value = $this->lang->line('show_value');
        $lang_hide_value = $this->lang->line('hide_value');

        $values_hidden    = isset($values_hidden) ? (string) $values_hidden : '1';
        $shown_by_default = ($values_hidden === '0') ? 'true' : 'false';

        // Gross margin is a profit figure: only the roles granted 'dashboard.gross_margin'
        // (Setting > Roles & Permissions) see it at all. Everyone else keeps the card,
        // the refund line and the "my sales" badge — just not the margin.
        $margin_visible = $this->Constant_model->can('dashboard.gross_margin');

        $pulse_cards = array(
            // The sales card leads with what was actually taken: sales minus refunds.
            // The gross figure and the refund ride underneath, so nothing is hidden.
            // `short` is the phone tab label: four tabs have to share 360 px, so they
            // use the word a cashier says, not the heading a report uses.
            array('key' => 'today_sales', 'value_key' => 'today_net_sales', 'label' => $this->lang->line('today_sales'), 'short' => $this->lang->line('pulse_sales')),
            array('key' => 'today_purchases', 'value_key' => 'today_purchases', 'label' => $this->lang->line('today_purchases'), 'short' => $this->lang->line('pulse_stock_in')),
            array('key' => 'today_expenses', 'value_key' => 'today_expenses', 'label' => $this->lang->line('expenses'), 'short' => $this->lang->line('expenses')),
            array('key' => 'cash_flow', 'value_key' => 'cash_flow', 'label' => $this->lang->line('cash_flow'), 'short' => $this->lang->line('pulse_cash')),
        );

        // One card definition, used by the desktop grid AND the phone panel, so the
        // two layouts can never drift apart. `$flat` drops the border and padding
        // when the card sits inside the phone tab body (a card in a card is noise).
        $render_pulse = function ($card, $flat = false) use ($margin_visible) {
            $card_key = $card['key'];
            $box = $flat
                ? 'min-w-0 overflow-hidden'
                : 'min-w-0 overflow-hidden rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:p-5';
            ?>
		<div class="<?php echo $box; ?>">
			<div class="flex items-start justify-between gap-2">
				<div class="min-w-0 break-words text-[11px] font-medium uppercase leading-snug tracking-wide text-gray-500 sm:text-xs"><?php echo $card['label']; ?></div>
			</div>
			<!-- A long amount shrinks and wraps instead of leaving the card:
			     money that is clipped or scrolls sideways is worse than money that is small. -->
			<div class="mt-1 min-w-0 overflow-hidden text-[clamp(1rem,4.6vw,1.5rem)] font-bold leading-tight tabular-nums [overflow-wrap:anywhere] md:text-2xl" :class="shown ? 'text-gray-900' : 'text-gray-400'">
				<span x-show="shown" x-text="data.currency"></span>
				<span x-text="shown ? money(data.<?php echo $card['value_key']; ?>) : mask"></span>
			</div>
			<?php if ($card_key === 'today_sales') { ?>
			<!-- What was refunded, and the gross it came off. Same eye, same mask.
			     num() strips the thousands separators the payload carries. -->
			<div x-show="num(data.today_returns) > 0" x-cloak class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-[11px] leading-tight">
				<span class="min-w-0 break-words font-semibold text-red-600" x-text="shown ? (labels.returns + ': -' + data.currency + money(data.today_returns)) : mask"></span>
				<span class="min-w-0 break-words text-gray-400" x-text="shown ? (labels.gross + ': ' + data.currency + money(data.today_sales)) : ''"></span>
			</div>
			<!-- Margin rides with the sales figure: same eye, same mask. Red when negative.
			     Roles without 'dashboard.gross_margin' only get the "my sales" badge. -->
			<div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-[11px] leading-tight"<?php if (!$margin_visible) { ?> x-show="data.sales_scoped == 1" x-cloak<?php } ?>>
				<?php if ($margin_visible) { ?>
				<span class="min-w-0 break-words font-semibold" :class="marginCls(data.today_margin)" x-text="shown ? (labels.margin + ': ' + data.currency + money(data.today_margin) + ' (' + data.today_margin_pct + '%)') : mask"></span>
				<?php } ?>
				<span x-show="data.sales_scoped == 1" class="shrink-0 rounded bg-gray-100 px-1.5 py-0.5 text-[10px] font-medium uppercase tracking-wide text-gray-500"><?php echo $this->lang->line('my_sales'); ?></span>
			</div>
			<?php } ?>
		</div>
		<?php
        };
    ?>
        <!-- Top row: Daily Pulse — a tab strip with a body on a phone, four cards from md up -->
        <div class="md:hidden">
                <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
                        <div class="flex items-stretch border-b border-gray-200" role="tablist">
                                <?php foreach ($pulse_cards as $card) { ?>
                                <button type="button" role="tab" @click="pulseTab = '<?php echo $card['key']; ?>'"
                                        :aria-selected="pulseTab === '<?php echo $card['key']; ?>' ? 'true' : 'false'"
                                        :class="pulseTab === '<?php echo $card['key']; ?>' ? 'border-accent text-accent' : 'border-transparent text-gray-500 hover:text-gray-800'"
                                        class="-mb-px flex min-h-11 flex-1 items-center justify-center border-b-2 px-1 py-2 text-center text-[11px] font-semibold leading-tight transition">
                                        <?php echo $card['short']; ?>
                                </button>
                                <?php } ?>
                        </div>
                        <div class="p-3">
                                <?php foreach ($pulse_cards as $card) { ?>
                                <div x-show="pulseTab === '<?php echo $card['key']; ?>'" x-cloak x-transition.opacity.duration.150ms>
                                        <?php $render_pulse($card, true); ?>
                                </div>
                                <?php } ?>
                        </div>
		</div>
	</div>

	<div class="hidden grid-cols-2 gap-3 sm:gap-4 md:grid lg:grid-cols-4">
		<?php foreach ($pulse_cards as $card) { $render_pulse($card); } ?>
	</div>

	<!-- Money to watch: what was refunded today, and what suppliers are still owed. -->
	<div class="mt-3 grid grid-cols-1 gap-3 sm:gap-4 lg:grid-cols-2">
		<div x-show="data.today_returns !== undefined" x-cloak class="rounded-xl border p-4 shadow-sm sm:p-5"
			:class="num(data.today_returns) > 0 ? 'border-red-200 bg-red-50' : 'border-gray-200 bg-white'">
			<div class="flex items-start justify-between gap-2">
				<div class="text-[11px] font-medium uppercase leading-snug tracking-wide text-gray-500 sm:text-xs"><?php echo $this->lang->line('returns'); ?></div>
			</div>
			<div class="mt-1 break-words text-lg font-bold tabular-nums sm:text-2xl" :class="shown ? (num(data.today_returns) > 0 ? 'text-red-600' : 'text-gray-900') : 'text-gray-400'">
				<span x-show="shown" x-text="data.currency"></span>
				<span x-text="shown ? money(data.today_returns) : mask"></span>
			</div>
			<div class="mt-1 text-[11px] leading-tight text-gray-600">
				<span x-text="num(data.today_returns) > 0 ? (data.today_returns_count + ' ' + (num(data.today_returns_count) === 1 ? labels.refund_slip_one : labels.refund_slips)) : labels.no_returns"></span>
				<span x-show="num(data.today_returns) > 0" class="text-gray-400" x-text="' · ' + labels.deducted"></span>
			</div>
			<a href="<?=base_url()?>returnorder/return_report" class="mt-2 inline-block rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50"><?php echo $this->lang->line('return_order_report'); ?></a>
		</div>

		<?php if ($this->Constant_model->can('settings.suppliers')) { ?>
		<!-- What we still owe suppliers: the money to keep back when the next delivery lands. -->
		<div x-show="data.supplier" x-cloak class="rounded-xl border p-4 shadow-sm sm:p-5"
			:class="num(data.supplier ? data.supplier.total : 0) > 0 ? 'border-amber-200 bg-amber-50' : 'border-gray-200 bg-white'">
			<div class="flex items-start justify-between gap-2">
				<div class="text-[11px] font-medium uppercase leading-snug tracking-wide text-gray-500 sm:text-xs"><?php echo $this->lang->line('supplier_payable'); ?></div>
			</div>
			<div class="mt-1 break-words text-lg font-bold tabular-nums sm:text-2xl" :class="shown ? (num(data.supplier ? data.supplier.total : 0) > 0 ? 'text-amber-700' : 'text-green-700') : 'text-gray-400'">
				<span x-show="shown" x-text="data.currency"></span>
				<span x-text="shown ? money(data.supplier ? data.supplier.total : 0) : mask"></span>
			</div>
			<div class="mt-1 text-[11px] leading-tight text-gray-600">
				<span x-text="num(data.supplier ? data.supplier.count : 0) > 0 ? (data.supplier.count + ' ' + (num(data.supplier.count) === 1 ? labels.to_settle_one : labels.to_settle)) : labels.all_settled"></span>
				<span x-show="num(data.supplier ? data.supplier.advances : 0) > 0" class="text-sky-700"
					x-text="' · ' + labels.paid_ahead + ': ' + data.currency + money(data.supplier ? data.supplier.advances : 0)"></span>
			</div>
			<div x-show="data.supplier && data.supplier.last_amount" class="mt-1 text-[11px] leading-tight text-gray-500">
				<span x-text="labels.last_payment + ': '"></span>
				<span x-show="shown" x-text="data.currency"></span>
				<span class="font-medium text-gray-700" x-text="shown ? money(data.supplier ? data.supplier.last_amount : 0) : mask"></span>
				<span x-text="(data.supplier ? (data.supplier.last_supplier + ' · ' + data.supplier.last_date) : '')"></span>
			</div>
			<a href="<?=base_url()?>setting/suppliers" class="mt-2 inline-block rounded-lg bg-accent px-3 py-1.5 text-xs font-medium text-white hover:bg-accent-dark"><?php echo $this->lang->line('settle_suppliers'); ?></a>
		</div>
		<?php } ?>
	</div>

	<!-- Logged in today -->
	<div class="mt-6 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
		<h2 class="text-base font-semibold text-gray-900"><?php echo $this->lang->line('logged_in_today'); ?></h2>
		<ul class="mt-3 divide-y divide-gray-100 text-sm">
			<template x-for="u in data.logged_in" :key="u.user_id">
				<li class="flex items-start justify-between gap-3 py-2">
					<span class="min-w-0 break-words font-medium text-gray-900" x-text="u.fullname"></span>
					<span class="shrink-0 whitespace-nowrap text-xs text-gray-500" x-text="'In ' + fmtDt(u.first_login)"></span>
				</li>
			</template>
			<li x-show="data.logged_in.length === 0" class="py-2 text-gray-400"><?php echo $this->lang->line('no_records'); ?></li>
		</ul>
	</div>

	<!-- Middle row: Action Required — ONE card, three tabs.
	     Three separate cards spent a whole row on lists that are usually empty. Tabs
	     keep every figure in a fifth of the height, and each tab carries its own
	     count so nothing is hidden behind a click. -->
	<div class="mt-6 rounded-xl border border-gray-200 bg-white shadow-sm" x-data="{ stock: 'out' }">
		<div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-100 px-2 py-2 sm:px-3">
			<div class="flex min-w-0 flex-wrap gap-1" role="tablist">
				<button type="button" role="tab" @click="stock = 'out'"
					:class="stock === 'out' ? 'bg-accent-soft text-accent ring-1 ring-accent' : 'text-gray-600 hover:bg-gray-50'"
					:aria-selected="stock === 'out' ? 'true' : 'false'"
					class="inline-flex min-h-[44px] shrink-0 items-center gap-1.5 rounded-lg px-2 text-[13px] font-semibold sm:px-3 sm:text-sm md:min-h-[36px]">
					<?php echo $this->lang->line('out_of_stock'); ?>
					<span class="rounded-full bg-red-50 px-1.5 text-[11px] font-bold text-red-700 ring-1 ring-red-200" x-text="data.out_of_stock_count || 0"></span>
				</button>
				<button type="button" role="tab" @click="stock = 'low'"
					:class="stock === 'low' ? 'bg-accent-soft text-accent ring-1 ring-accent' : 'text-gray-600 hover:bg-gray-50'"
					:aria-selected="stock === 'low' ? 'true' : 'false'"
					class="inline-flex min-h-[44px] shrink-0 items-center gap-1.5 rounded-lg px-2 text-[13px] font-semibold sm:px-3 sm:text-sm md:min-h-[36px]">
					<?php echo $this->lang->line('low_stock_warning'); ?>
					<span class="rounded-full bg-amber-50 px-1.5 text-[11px] font-bold text-amber-700 ring-1 ring-amber-200" x-text="data.low_stock_count || 0"></span>
				</button>
				<button type="button" role="tab" @click="stock = 'exp'"
					:class="stock === 'exp' ? 'bg-accent-soft text-accent ring-1 ring-accent' : 'text-gray-600 hover:bg-gray-50'"
					:aria-selected="stock === 'exp' ? 'true' : 'false'"
					class="inline-flex min-h-[44px] shrink-0 items-center gap-1.5 rounded-lg px-2 text-[13px] font-semibold sm:px-3 sm:text-sm md:min-h-[36px]">
					<?php echo $this->lang->line('expiring_soon'); ?>
					<span class="rounded-full bg-gray-100 px-1.5 text-[11px] font-bold text-gray-700 ring-1 ring-gray-200" x-text="data.expiring_count || 0"></span>
				</button>
			</div>
			<a :href="stock === 'out' ? '<?=base_url()?>dashboard/out_of_stock' : (stock === 'low' ? '<?=base_url()?>dashboard/low_stock' : '<?=base_url()?>dashboard/expiring_soon')"
				class="shrink-0 whitespace-nowrap px-1 text-xs font-medium text-accent hover:text-accent-dark"><?php echo $this->lang->line('view_all'); ?> &rarr;</a>
		</div>

		<div class="p-3 sm:p-4">
			<ul x-show="stock === 'out'" class="divide-y divide-gray-100 text-sm">
				<template x-for="p in data.out_of_stock" :key="p.name">
					<li class="flex items-start justify-between gap-3 py-2"><span class="min-w-0 break-words text-gray-700" x-text="p.name"></span><span class="shrink-0 font-semibold text-red-600" x-text="p.qty"></span></li>
				</template>
				<li x-show="data.out_of_stock.length === 0" class="py-2 text-gray-400"><?php echo $this->lang->line('no_records'); ?></li>
			</ul>

			<ul x-show="stock === 'low'" x-cloak class="divide-y divide-gray-100 text-sm">
				<template x-for="p in data.low_stock" :key="p.name">
					<li class="flex items-start justify-between gap-3 py-2"><span class="min-w-0 break-words text-gray-700" x-text="p.name"></span><span class="shrink-0 font-semibold text-amber-600" x-text="p.qty"></span></li>
				</template>
				<li x-show="data.low_stock.length === 0" class="py-2 text-gray-400"><?php echo $this->lang->line('no_records'); ?></li>
			</ul>

			<ul x-show="stock === 'exp'" x-cloak class="divide-y divide-gray-100 text-sm">
				<template x-for="p in data.expiring" :key="p.name">
					<li class="flex items-start justify-between gap-3 py-2"><span class="min-w-0 break-words text-gray-700" x-text="p.name"></span><span class="shrink-0 whitespace-nowrap text-xs text-gray-500" x-text="p.exp_date"></span></li>
				</template>
				<li x-show="data.expiring.length === 0" class="py-2 text-gray-400"><?php echo $this->lang->line('no_records'); ?></li>
			</ul>
		</div>
	</div>


	<!-- Bottom row: Performance -->
	<div class="mt-6 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
		<div class="flex items-center justify-between gap-2">
			<h2 class="min-w-0 break-words text-base font-semibold text-gray-900"><?php echo $this->lang->line('top_performing_items'); ?></h2>
			<a href="<?=base_url()?>dashboard/top_performing" class="shrink-0 whitespace-nowrap text-xs font-medium text-accent hover:text-accent-dark"><?php echo $this->lang->line('view_all'); ?> &rarr;</a>
		</div>
		<div class="-mx-1 overflow-x-auto px-1">
		<table class="mt-3 w-full text-sm">
			<thead>
				<tr class="text-left text-gray-500">
					<th class="py-2 pe-3 font-medium"><?php echo $this->lang->line('product_name'); ?></th>
					<th class="py-2 text-right font-medium"><?php echo $this->lang->line('qty'); ?></th>
				</tr>
			</thead>
			<tbody class="divide-y divide-gray-100">
				<template x-for="t in data.top_items" :key="t.product_code">
					<tr>
						<td class="break-words py-2 pe-3 text-gray-900" x-text="t.name"></td>
						<td class="whitespace-nowrap py-2 text-right font-semibold text-gray-900" x-text="t.qty"></td>
					</tr>
				</template>
				<tr x-show="data.top_items.length === 0">
					<td colspan="2" class="py-4 text-center text-gray-400"><?php echo $this->lang->line('no_records'); ?></td>
				</tr>
			</tbody>
		</table>
		</div>
	</div>
</div>

<script>
	function dashApp() {
		return {
			data: {
				currency: '',
				today_sales: '0.00',
				today_returns: '0.00',
				today_returns_count: 0,
				today_net_sales: '0.00',
				today_margin: '0.00',
				today_margin_pct: 0,
				sales_scoped: 0,
				today_purchases: '0.00',
				today_expenses: '0.00',
				cash_flow: '0.00',
				supplier: { total: '0.00', count: 0, advances: '0.00', advanced_count: 0, last_amount: '', last_supplier: '', last_date: '' },
				out_of_stock: [],
				low_stock: [],
				expiring: [],
				top_items: [],
				logged_in: []
			},
			// ONE switch for every amount on this page. There used to be an eye on each
			// card — six buttons doing one job, and a cashier had to press three of them
			// because a customer walked up. Now it is one press either way.
			shown: <?php echo $shown_by_default; ?>,
			// Which of the four pulse cards the phone tab strip is showing.
			pulseTab: 'today_sales',
			mask: '\u2022\u2022\u2022\u2022\u2022\u2022',
			labels: {
				show: <?php echo json_encode($lang_show_value); ?>,
				hide: <?php echo json_encode($lang_hide_value); ?>,
				margin: <?php echo json_encode($this->lang->line('gross_margin')); ?>,
				returns: <?php echo json_encode($this->lang->line('returns')); ?>,
				gross: <?php echo json_encode($this->lang->line('gross_sales')); ?>,
				to_settle: <?php echo json_encode($this->lang->line('suppliers_to_settle')); ?>,
				to_settle_one: <?php echo json_encode($this->lang->line('supplier_to_settle')); ?>,
				all_settled: <?php echo json_encode($this->lang->line('all_suppliers_settled')); ?>,
				paid_ahead: <?php echo json_encode($this->lang->line('paid_ahead')); ?>,
				last_payment: <?php echo json_encode($this->lang->line('last_payment')); ?>,
				refund_slips: <?php echo json_encode($this->lang->line('refund_slips')); ?>,
				refund_slip_one: <?php echo json_encode($this->lang->line('refund_slip_one')); ?>,
				no_returns: <?php echo json_encode($this->lang->line('no_returns_today')); ?>,
				deducted: <?php echo json_encode($this->lang->line('deducted_from_sales')); ?>
			},
			// The payload carries formatted figures ("2,600.00") — Number() alone would
			// read those as NaN, so every comparison goes through here.
			num(v) {
				const n = Number(String(v === null || v === undefined ? 0 : v).replace(/,/g, ''));
				return isNaN(n) ? 0 : n;
			},
			toggleAll() {
				this.shown = !this.shown;
			},
			// Margin is green when it is profit and red when it is a loss; grey while masked.
			marginCls(v) {
				if (!this.shown) { return 'text-gray-500'; }
				const n = Number(String(v === null || v === undefined ? 0 : v).replace(/,/g, ''));
				return (isNaN(n) ? 0 : n) < 0 ? 'text-red-600' : 'text-green-600';
			},
			money(v) {
				const n = Number(String(v === null || v === undefined ? 0 : v).replace(/,/g, ''));
				return (isNaN(n) ? 0 : n).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
			},
			fmtDt(v) {
				if (!v) { return ''; }
				return new Date(v.replace(' ', 'T')).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
			},
			async load() {
				try {
					const res = await fetch('<?=base_url()?>dashboard/dashboard_data', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
					const d = await res.json();
					if (d.success) { this.data = d.data; }
				} catch (e) { /* silent */ }
			}
		};
	}
</script>

<?php
    require_once 'includes/tailwind_footer.php';
?>