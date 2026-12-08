<?php
    $current = 'customers';
    require_once 'partials/head.php';

    $list = array();
    foreach ($customers as $c) {
        $list[] = array(
            'id'         => (int) $c->id,
            'fullname'   => $c->fullname,
            'mobile'     => $c->mobile,
            'email'      => isset($c->email) ? $c->email : '',
            'balance'    => number_format((float) $c->current_balance, 2),
            'active'     => ($c->shop_access_status === 'active'),
            'temp'       => (isset($c->shop_password_is_temp) && $c->shop_password_is_temp == '1'),
            'price_mode' => (isset($c->shop_price_mode) && $c->shop_price_mode === 'wholesale') ? 'wholesale' : 'retail',
            'busy'       => false,
        );
    }
?>

<h1 class="mb-4 text-xl font-semibold text-gray-900">Store customers</h1>
<p class="mb-4 text-sm text-gray-500">Customers who registered for the online store (requested a PIN from the storefront). You can enable/disable their online access and override the price they see.</p>

<div x-data="storeCustomers(<?php echo htmlspecialchars(json_encode($list), ENT_QUOTES, 'UTF-8'); ?>)">
	<div class="mb-4">
		<input type="search" x-model="search" placeholder="Search by name or phone..."
			class="w-full max-w-sm rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
	</div>

	<div class="space-y-3">
		<template x-for="c in filtered()" :key="c.id">
			<div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
				<div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
					<div>
						<p class="font-medium text-gray-900" x-text="c.fullname"></p>
						<p class="text-sm text-gray-500"><span x-text="c.mobile"></span><span x-show="c.email" x-text="' · ' + c.email"></span></p>
						<p class="mt-1 text-xs text-gray-400">
							Balance: <span class="font-medium" x-text="c.balance"></span>
							<span x-show="c.temp" class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-xs font-medium text-amber-700">Temporary PIN</span>
						</p>
					</div>

					<div class="flex flex-col items-start gap-2 sm:items-end">
						<div class="flex items-center gap-2">
							<span class="rounded-full px-2.5 py-1 text-xs font-semibold"
								:class="c.active ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'"
								x-text="c.active ? 'Active' : 'Disabled'"></span>
							<span class="rounded-full px-2.5 py-1 text-xs font-semibold"
								:class="c.price_mode === 'wholesale' ? 'bg-purple-100 text-purple-700' : 'bg-gray-100 text-gray-600'"
								x-text="c.price_mode === 'wholesale' ? 'Wholesale prices' : 'Retail prices'"></span>
						</div>
						<div class="flex gap-2">
							<button type="button" @click="toggleAccess(c)" :disabled="c.busy"
								class="rounded-lg border border-gray-300 px-3 py-2 text-xs font-medium text-gray-700 hover:bg-gray-100 disabled:opacity-60"
								x-text="c.busy ? 'Saving…' : (c.active ? 'Disable access' : 'Enable access')"></button>
							<button type="button" @click="togglePrice(c)" :disabled="c.busy"
								class="rounded-lg border border-gray-300 px-3 py-2 text-xs font-medium text-gray-700 hover:bg-gray-100 disabled:opacity-60"
								x-text="c.busy ? 'Saving…' : (c.price_mode === 'wholesale' ? 'Switch to retail' : 'Switch to wholesale')"></button>
							<button type="button" @click="resetPin(c)" :disabled="c.busy"
								class="rounded-lg border border-gray-300 px-3 py-2 text-xs font-medium text-gray-700 hover:bg-gray-100 disabled:opacity-60">Reset PIN</button>
						</div>
						<p x-show="c.pin" x-cloak class="rounded-lg bg-green-50 px-3 py-2 text-xs font-medium text-green-700">
							New PIN: <span x-text="c.pin"></span> — share this with the customer.
						</p>
					</div>
				</div>
			</div>
		</template>

		<p x-show="filtered().length === 0" class="text-sm text-gray-500">No customers found.</p>
	</div>
</div>

<script>
	function storeCustomers(initial) {
		return {
			search: '',
			customers: initial || [],

			filtered() {
				const term = (this.search || '').trim().toLowerCase();
				if (!term) { return this.customers; }
				return this.customers.filter(function (c) {
					return (c.fullname || '').toLowerCase().indexOf(term) !== -1
						|| (c.mobile || '').toLowerCase().indexOf(term) !== -1
						|| (c.email || '').toLowerCase().indexOf(term) !== -1;
				});
			},

			async toggleAccess(c) {
				c.busy = true;
				const next = c.active ? 'disabled' : 'active';
				try {
					const res = await Kyahi.postJSON('<?=base_url()?>shopadmin/toggle_customer_access', {
						customer_id: c.id, status: next
					});
					if (res.success) { c.active = (next === 'active'); Kyahi.alert('success', res.message || 'Updated.'); }
					else { Kyahi.alert('error', res.message || Kyahi.msg('unknown')); }
				} catch (e) { Kyahi.netError(e); }
				finally { c.busy = false; }
			},

			async togglePrice(c) {
				c.busy = true;
				const next = c.price_mode === 'wholesale' ? 'retail' : 'wholesale';
				try {
					const res = await Kyahi.postJSON('<?=base_url()?>shopadmin/toggle_customer_price', {
						customer_id: c.id, mode: next
					});
					if (res.success) { c.price_mode = next; Kyahi.alert('success', res.message || 'Updated.'); }
					else { Kyahi.alert('error', res.message || Kyahi.msg('unknown')); }
				} catch (e) { Kyahi.netError(e); }
				finally { c.busy = false; }
			},

			async resetPin(c) {
				if (!confirm('Reset the PIN for ' + (c.fullname || 'this customer') + '?')) { return; }
				c.busy = true;
				try {
					const res = await Kyahi.postJSON('<?=base_url()?>shopadmin/reset_customer_pin', {
						customer_id: c.id
					});
					if (res.success) {
						c.pin = res.data.pin;
						Kyahi.alert('success', res.message || 'PIN reset.');
					} else {
						Kyahi.alert('error', res.message || Kyahi.msg('unknown'));
					}
				} catch (e) { Kyahi.netError(e); }
				finally { c.busy = false; }
			}
		};
	}
</script>

<?php require_once 'partials/foot.php'; ?>
