<?php
/**
 * KYA-HI POS — admin business notifications modal.
 * Shown on the dashboard for admins (user_role 1 or 2).
 * Loads Tailwind (preflight off, so it does not disturb the legacy
 * Bootstrap layout) + Alpine, then fetches Dashboard::notifications().
 */
if ($user_role == '1' || $user_role == '2') {
    ?>
<div
	x-data="notificationsModal()"
	x-init="load()"
	x-show="open"
	x-cloak
	class="fixed inset-0 z-[9999] flex items-center justify-center p-4"
>
	<div class="absolute inset-0 bg-black/40" @click="open = false"></div>

	<div class="relative w-full max-w-2xl max-h-[85vh] overflow-y-auto rounded-xl bg-white shadow-xl">
		<div class="sticky top-0 flex items-center justify-between border-b border-gray-200 bg-white px-5 py-4">
			<h3 class="text-base font-semibold text-gray-900"><?php echo $this->lang->line('business_notifications'); ?></h3>
			<button type="button" @click="open = false" class="text-2xl leading-none text-gray-400 hover:text-gray-600">&times;</button>
		</div>

		<div class="space-y-5 p-5">
			<section>
				<h4 class="text-xs font-semibold uppercase tracking-wide text-gray-500"><?php echo $this->lang->line('today_sales'); ?></h4>
				<p class="text-2xl font-semibold text-gray-900" x-text="(currency ? currency + ' ' : '') + Number(data.today_sales || 0).toLocaleString()"></p>
			</section>

			<section>
				<h4 class="text-xs font-semibold uppercase tracking-wide text-gray-500"><?php echo $this->lang->line('low_stock'); ?></h4>
				<template x-if="data.low_stock.length">
					<ul class="mt-1 divide-y divide-gray-100 text-sm">
						<template x-for="p in data.low_stock" :key="p.id">
							<li class="flex items-center justify-between py-1.5">
								<span x-text="p.name"></span>
								<span class="text-red-600" x-text="p.item_qty"></span>
							</li>
						</template>
					</ul>
				</template>
				<p x-show="!data.low_stock.length" class="mt-1 text-sm text-gray-400"><?php echo $this->lang->line('no_records'); ?></p>
			</section>

			<section>
				<h4 class="text-xs font-semibold uppercase tracking-wide text-gray-500"><?php echo $this->lang->line('pending_purchase_orders'); ?></h4>
				<template x-if="data.pending_po.length">
					<ul class="mt-1 divide-y divide-gray-100 text-sm">
						<template x-for="po in data.pending_po" :key="po.id">
							<li class="flex items-center justify-between py-1.5">
								<span x-text="po.po_number + ' — ' + po.supplier_name"></span>
								<span x-text="Number(po.grandTotal || 0).toLocaleString()"></span>
							</li>
						</template>
					</ul>
				</template>
				<p x-show="!data.pending_po.length" class="mt-1 text-sm text-gray-400"><?php echo $this->lang->line('no_records'); ?></p>
			</section>

			<section>
				<h4 class="text-xs font-semibold uppercase tracking-wide text-gray-500"><?php echo $this->lang->line('outstanding_balances'); ?></h4>
				<template x-if="data.outstanding.length">
					<ul class="mt-1 divide-y divide-gray-100 text-sm">
						<template x-for="c in data.outstanding" :key="c.customer_id">
							<li class="flex items-center justify-between py-1.5">
								<span x-text="c.customer_name"></span>
								<span class="text-amber-600" x-text="Number(c.balance || 0).toLocaleString()"></span>
							</li>
						</template>
					</ul>
				</template>
				<p x-show="!data.outstanding.length" class="mt-1 text-sm text-gray-400"><?php echo $this->lang->line('no_records'); ?></p>
			</section>

			<section>
				<h4 class="text-xs font-semibold uppercase tracking-wide text-gray-500"><?php echo $this->lang->line('recent_activity'); ?></h4>
				<template x-if="data.recent_activity.length">
					<ul class="mt-1 divide-y divide-gray-100 text-sm">
						<template x-for="r in data.recent_activity" :key="r.id">
							<li class="flex items-center justify-between py-1.5">
								<span x-text="'#' + r.id + ' ' + r.customer_name"></span>
								<span x-text="Number(r.grandtotal || 0).toLocaleString()"></span>
							</li>
						</template>
					</ul>
				</template>
				<p x-show="!data.recent_activity.length" class="mt-1 text-sm text-gray-400"><?php echo $this->lang->line('no_records'); ?></p>
			</section>
		</div>
	</div>
</div>

<script>
	function notificationsModal() {
		return {
			open: false,
			currency: '',
			data: {
				today_sales: 0,
				low_stock: [],
				pending_po: [],
				outstanding: [],
				recent_activity: []
			},
			async load() {
				try {
					const res = await Kyahi.postJSON('<?=base_url()?>dashboard/notifications', {});
					if (res.success) {
						this.currency = res.data.currency || '';
						this.data = res.data;
						this.open = true;
					}
				} catch (e) {
					// Silent fail — never block the dashboard.
				}
			}
		};
	}
</script>
    <?php
}
?>
