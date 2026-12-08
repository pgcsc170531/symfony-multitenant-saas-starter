<?php require_once 'partials/head.php'; ?>

<main class="mx-auto w-full max-w-6xl flex-1 px-4 py-6" x-data="portal()" x-init="init()">

	<!-- Profile / guest bar -->
	<div class="mb-6 flex flex-col gap-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:flex-row sm:items-center sm:justify-between">
		<?php if (!empty($customer)) { ?>
			<div>
				<p class="text-lg font-semibold text-gray-900"><?php echo htmlspecialchars($customer->fullname); ?></p>
				<p class="text-sm text-gray-500"><?php echo htmlspecialchars($customer->mobile); ?></p>
			</div>
			<div class="flex items-center gap-4">
				<div class="rounded-lg bg-gray-100 px-4 py-2 text-center">
					<p class="text-xs text-gray-500">Outstanding balance</p>
					<p class="text-lg font-semibold text-gray-900"><?php echo $currency; ?><?php echo number_format($outstanding, 2); ?></p>
				</div>
				<a href="<?=base_url()?>shop/logout" class="rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-600 transition hover:bg-gray-100">Logout</a>
			</div>
		<?php } else { ?>
			<div>
				<p class="text-lg font-semibold text-gray-900">Welcome</p>
				<p class="text-sm text-gray-500">Browse our products and order online.</p>
			</div>
			<a href="<?=base_url()?>shop/login" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-gray-700">Login / Request access</a>
		<?php } ?>
	</div>

	<!-- Tabs -->
	<div class="mb-6 flex gap-2">
		<button type="button" @click="tab = 'shop'" class="rounded-lg px-4 py-2 text-sm font-medium transition"
			:class="tab === 'shop' ? 'bg-gray-900 text-white' : 'border border-gray-300 bg-white text-gray-700 hover:bg-gray-50'">Shop</button>
		<button type="button" @click="tab = 'orders'" class="rounded-lg px-4 py-2 text-sm font-medium transition"
			:class="tab === 'orders' ? 'bg-gray-900 text-white' : 'border border-gray-300 bg-white text-gray-700 hover:bg-gray-50'">My Orders</button>
	</div>

	<div x-show="tab === 'shop'">
	<div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
		<!-- Catalog -->
		<div class="lg:col-span-2">
			<!-- Best sellers -->
			<?php if (!empty($best_sellers)) { ?>
			<div class="mb-6">
				<h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-gray-500">Popular</h2>
				<div class="flex gap-3 overflow-x-auto pb-2">
					<?php foreach ($best_sellers as $b) { ?>
					<button type="button" @click="addToCart(<?php echo $b->id; ?>, '<?php echo addslashes($b->name); ?>', <?php echo (float) $b->selling_price; ?>, '<?php echo addslashes($b->code); ?>')"
						class="min-w-[160px] rounded-xl border border-gray-200 bg-white p-3 text-left shadow-sm transition hover:border-gray-300">
						<p class="truncate text-sm font-medium text-gray-900"><?php echo htmlspecialchars($b->name); ?></p>
						<p class="mt-1 text-sm font-semibold text-gray-900"><?php echo $currency; ?><?php echo number_format($b->selling_price, 2); ?></p>
						<p class="mt-1 text-xs text-gray-500"><?php echo $b->availability; ?></p>
					</button>
					<?php } ?>
				</div>
			</div>
			<?php } ?>

			<!-- Search + categories -->
			<div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
				<input type="search" x-model="search" @input.debounce.400ms="loadCatalog()" placeholder="Search products..."
					class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400 sm:max-w-xs" />
				<div class="flex flex-wrap gap-2">
					<button @click="category = 0; loadCatalog()" class="rounded-full border px-3 py-1 text-xs transition"
						:class="category === 0 ? 'border-gray-900 bg-gray-900 text-white' : 'border-gray-300 text-gray-600 hover:bg-gray-100'">All</button>
					<?php foreach ($categories as $cat) { ?>
					<button @click="category = <?php echo $cat->id; ?>; loadCatalog()" class="rounded-full border px-3 py-1 text-xs transition"
						:class="category === <?php echo $cat->id; ?> ? 'border-gray-900 bg-gray-900 text-white' : 'border-gray-300 text-gray-600 hover:bg-gray-100'"><?php echo htmlspecialchars($cat->name); ?></button>
					<?php } ?>
				</div>
			</div>

			<!-- Product grid -->
			<div class="grid grid-cols-2 gap-4 sm:grid-cols-3">
				<template x-for="p in products" :key="p.id">
					<div class="flex flex-col rounded-xl border border-gray-200 bg-white p-3 shadow-sm">
						<div class="mb-2 flex h-28 items-center justify-center overflow-hidden rounded-lg bg-gray-100">
							<img x-show="showImages && p.thumbnail" :src="'<?=base_url()?>assets/upload/products/' + p.thumbnail" class="h-full w-full object-cover" />
							<svg x-show="!showImages || !p.thumbnail" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-10 w-10 text-gray-300">
								<path stroke-linecap="round" stroke-linejoin="round" d="M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 0 0-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 0 0-16.536-1.84M7.5 14.25 5.106 5.272M6 20.25a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Zm12.75 0a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Z" />
							</svg>
						</div>
						<p class="truncate text-sm font-medium text-gray-900" x-text="p.name"></p>
						<p class="mt-1 text-sm font-semibold text-gray-900" x-text="'<?php echo $currency; ?>' + Number(p.selling_price).toFixed(2)"></p>
						<p class="mt-1 text-xs" :class="p.availability === 'out_of_stock' ? 'text-red-600' : 'text-gray-500'" x-text="p.availability"></p>
						<button @click="addToCart(p.id, p.name, p.selling_price, p.code)"
							:disabled="p.availability === 'out_of_stock'"
							class="mt-3 rounded-lg bg-gray-900 px-3 py-2 text-xs font-medium text-white transition hover:bg-gray-700 disabled:cursor-not-allowed disabled:opacity-40">Add to cart</button>
					</div>
				</template>
			</div>
			<p x-show="loadingCatalog" class="py-6 text-center text-sm text-gray-500">Loading...</p>
			<p x-show="!loadingCatalog && products.length === 0" class="py-6 text-center text-sm text-gray-500">No products found.</p>
		</div>

		<!-- Cart -->
		<div class="lg:col-span-1">
			<div class="sticky top-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
				<h2 class="mb-4 text-base font-semibold text-gray-900">Your cart</h2>

				<template x-if="cart.length === 0">
					<p class="text-sm text-gray-500">Your cart is empty.</p>
				</template>

				<div class="space-y-3">
					<template x-for="(item, idx) in cart" :key="idx">
						<div class="rounded-lg border border-gray-100 p-3" :class="item.blocked ? 'border-red-200 bg-red-50' : ''">
							<div class="flex items-start justify-between gap-2">
								<p class="text-sm font-medium text-gray-900" x-text="item.name"></p>
								<button @click="removeFromCart(idx)" class="text-gray-400 hover:text-red-500">&times;</button>
							</div>
							<p x-show="item.blocked" class="mt-1 text-xs text-red-600" x-text="'Only ' + item.available + ' available'"></p>
							<div class="mt-2 flex items-center justify-between">
								<input type="number" min="1" x-model.number="item.qty" @change="persistCart()" class="w-16 rounded-lg border border-gray-300 px-2 py-1 text-sm" />
								<p class="text-sm font-semibold text-gray-900" x-text="'<?php echo $currency; ?>' + Number(item.price * item.qty).toFixed(2)"></p>
							</div>
						</div>
					</template>
				</div>

				<template x-if="cart.length > 0">
					<div class="mt-5 space-y-4 border-t border-gray-100 pt-4">
						<div>
							<label class="mb-1 block text-sm font-medium text-gray-700">Fulfillment</label>
							<select x-model="fulfillment" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
								<option value="pickup">Pickup at store</option>
								<option value="delivery">Delivery (shipper will contact you)</option>
							</select>
						</div>

						<div x-show="fulfillment === 'delivery'" x-cloak class="space-y-3">
							<div>
								<label class="mb-1 block text-sm font-medium text-gray-700">Delivery address</label>
								<textarea x-model="address" rows="2" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"></textarea>
							</div>
							<div>
								<label class="mb-1 block text-sm font-medium text-gray-700">City</label>
								<input type="text" x-model="city" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" />
							</div>
						</div>

						<div>
							<label class="mb-1 block text-sm font-medium text-gray-700">Payment</label>
							<select x-model="payment_mode" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
								<option value="bank_transfer">Bank transfer</option>
								<option value="cod">Pay on pickup/delivery</option>
							</select>
						</div>

						<div x-show="payment_mode === 'bank_transfer'" x-cloak class="space-y-1 rounded-lg border border-gray-200 bg-gray-50 p-3 text-sm">
							<p class="font-medium text-gray-900">Bank transfer details</p>
							<?php $bank = shop_payment_bank_details(); ?>
							<?php if (!empty($bank['bank_name'])) { ?>
							<p><span class="text-gray-500">Bank:</span> <span class="font-medium text-gray-900"><?php echo htmlspecialchars($bank['bank_name']); ?></span></p>
							<?php } ?>
							<?php if (!empty($bank['account_name'])) { ?>
							<p><span class="text-gray-500">Account name:</span> <span class="font-medium text-gray-900"><?php echo htmlspecialchars($bank['account_name']); ?></span></p>
							<?php } ?>
							<?php if (!empty($bank['account_number'])) { ?>
							<p><span class="text-gray-500">Account number:</span> <span class="font-medium text-gray-900"><?php echo htmlspecialchars($bank['account_number']); ?></span></p>
							<?php } ?>
							<?php if (!shop_payment_has_bank()) { ?>
							<p class="text-xs text-gray-400">Bank details coming soon — please contact the shop.</p>
							<?php } else { ?>
							<p class="mt-1 text-xs text-gray-400">After placing your order, send your payment proof on WhatsApp using the button on your order page.</p>
							<?php } ?>
						</div>

						<div class="flex items-center justify-between text-sm">
							<span class="text-gray-600">Total</span>
							<span class="text-base font-semibold text-gray-900" x-text="'<?php echo $currency; ?>' + Number(cartTotal()).toFixed(2)"></span>
						</div>

						<button @click="placeOrder()" :disabled="placing"
							class="w-full rounded-lg bg-gray-900 px-4 py-2.5 text-sm font-medium text-white transition hover:bg-gray-700 disabled:opacity-60">
							<span x-show="!placing">Place order</span>
							<span x-show="placing">Placing order...</span>
						</button>
					</div>
				</template>
			</div>
		</div>
	</div>
	</div>

	<!-- My Orders tab -->
	<div x-show="tab === 'orders'" x-cloak>
		<h2 class="mb-4 text-lg font-semibold text-gray-900">My orders</h2>
		<?php if (empty($customer)) { ?>
			<p class="text-sm text-gray-500">Please <a href="<?=base_url()?>shop/login" class="font-medium text-gray-900 underline">login</a> to see your orders.</p>
		<?php } elseif (empty($orders)) { ?>
			<p class="text-sm text-gray-500">You have no online orders yet.</p>
		<?php } else { ?>
			<div class="space-y-2">
				<?php foreach ($orders as $o) { ?>
				<a href="<?=base_url()?>shop/order/<?php echo $o->id; ?>" class="flex items-center justify-between rounded-lg border border-gray-200 bg-white px-4 py-3 text-sm shadow-sm transition hover:border-gray-300">
					<div>
						<p class="font-medium text-gray-900"><?php echo $o->order_number; ?></p>
						<p class="text-xs text-gray-500"><?php echo $o->created_datetime; ?> · <?php echo $o->fulfillment; ?> · <?php echo $o->payment_mode; ?></p>
					</div>
					<div class="text-right">
						<p class="font-semibold text-gray-900"><?php echo $currency; ?><?php echo number_format($o->grandtotal, 2); ?></p>
						<p class="text-xs text-gray-500"><?php echo $o->status; ?></p>
					</div>
				</a>
				<?php } ?>
			</div>
		<?php } ?>
	</div>

	<!-- Blocked items modal -->
	<div x-show="blockedModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 px-4" @click.self="blockedModal = false">
		<div class="w-full max-w-md rounded-xl bg-white p-6 shadow-xl">
			<h3 class="text-base font-semibold text-gray-900">Some items are no longer available</h3>
			<p class="mt-1 text-sm text-gray-500">Please adjust the quantities below or remove them, then place the order again.</p>
			<div class="mt-4 space-y-2">
				<template x-for="b in blockedItems" :key="b.product_id">
					<div class="flex items-center justify-between rounded-lg bg-red-50 px-3 py-2 text-sm">
						<span class="font-medium text-gray-900" x-text="b.name"></span>
						<span class="text-xs text-red-600" x-text="'Requested ' + b.requested + ' · Available ' + b.available"></span>
					</div>
				</template>
			</div>
			<button @click="blockedModal = false" class="mt-5 w-full rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700">OK, I'll adjust</button>
		</div>
	</div>

	<!-- Force change PIN modal -->
	<div x-show="changePinOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 px-4">
		<div class="w-full max-w-md rounded-xl bg-white p-6 shadow-xl">
			<h3 class="text-base font-semibold text-gray-900">Set a new PIN</h3>
			<p class="mt-1 text-sm text-gray-500">You must choose your own PIN before continuing.</p>
			<form @submit.prevent="changePassword()" class="mt-4 space-y-3">
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700">New PIN</label>
					<input type="password" x-model="newPin" required inputmode="numeric" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" />
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700">Confirm PIN</label>
					<input type="password" x-model="newPin2" required inputmode="numeric" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" />
				</div>
				<button type="submit" class="w-full rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700">Save PIN</button>
			</form>
		</div>
	</div>
</main>

<script>
	function portal() {
		return {
			search: '',
			category: 0,
			products: [],
			loadingCatalog: false,
			isLoggedIn: <?php echo empty($customer) ? 'false' : 'true'; ?>,
			showImages: <?php echo $show_images ? 'true' : 'false'; ?>,
			tab: 'shop',
			cart: [],
			fulfillment: 'pickup',
			address: '',
			city: '',
			payment_mode: 'bank_transfer',
			placing: false,
			blockedModal: false,
			blockedItems: [],
			changePinOpen: <?php echo $must_change_password ? 'true' : 'false'; ?>,
			newPin: '',
			newPin2: '',

			init() {
				try {
					this.cart = JSON.parse(localStorage.getItem('kyahi_shop_cart') || '[]');
				} catch (e) {
					this.cart = [];
				}
				this.loadCatalog();
			},

			async loadCatalog() {
				this.loadingCatalog = true;
				try {
					const res = await Kyahi.postJSON('<?=base_url()?>shop/catalog_json', {
						search: this.search,
						category: this.category,
						offset: 0,
						limit: 200
					});
					this.products = (res.success && res.data) ? res.data.items : [];
				} catch (e) {
					this.products = [];
				} finally {
					this.loadingCatalog = false;
				}
			},

			addToCart(id, name, price, code) {
				const existing = this.cart.find(function (i) { return i.product_id === id; });
				if (existing) {
					existing.qty += 1;
				} else {
					this.cart.push({ product_id: id, name: name, price: Number(price), code: code, qty: 1, blocked: false, available: null });
				}
				this.persistCart();
				Kyahi.alert('success', 'Added to cart');
			},

			removeFromCart(idx) {
				this.cart.splice(idx, 1);
				this.persistCart();
			},

			persistCart() {
				localStorage.setItem('kyahi_shop_cart', JSON.stringify(this.cart));
			},

			cartTotal() {
				return this.cart.reduce(function (sum, i) { return sum + (i.price * i.qty); }, 0);
			},

			async placeOrder() {
				if (!this.isLoggedIn) {
					Kyahi.alert('error', 'Please login to place an order.');
					window.location.href = '<?=base_url()?>shop/login';
					return;
				}
				if (this.fulfillment === 'delivery' && (!this.address || !this.city)) {
					Kyahi.alert('error', 'Please enter a delivery address and city.');
					return;
				}
				this.placing = true;
				try {
					const items = this.cart.map(function (i) {
						return { product_id: i.product_id, qty: i.qty };
					});
					const res = await Kyahi.postJSON('<?=base_url()?>shop/checkout', {
						items: items,
						fulfillment: this.fulfillment,
						delivery_address: this.address,
						delivery_city: this.city,
						payment_mode: this.payment_mode
					});
					if (res.success) {
						localStorage.removeItem('kyahi_shop_cart');
						window.location.href = res.redirect || '<?=base_url()?>shop';
					} else {
						const blocked = res.data && res.data.blocked ? res.data.blocked : null;
						if (blocked && blocked.length) {
							this.blockedItems = blocked;
							blocked.forEach(function (b) {
								const item = this.cart.find(function (i) { return i.product_id === b.product_id; });
								if (item) {
									item.blocked = true;
									item.available = b.available;
								}
							}.bind(this));
							this.blockedModal = true;
						}
						Kyahi.alert('error', res.message || 'Could not place order.');
					}
				} catch (e) { Kyahi.netError(e); } finally {
					this.placing = false;
				}
			},

			async changePassword() {
				try {
					const res = await Kyahi.postJSON('<?=base_url()?>shop/change_password', {
						pin: this.newPin,
						pin2: this.newPin2
					});
					if (res.success) {
						this.changePinOpen = false;
						Kyahi.alert('success', 'PIN updated.');
					} else {
						Kyahi.alert('error', res.message || 'Could not update PIN.');
					}
				} catch (e) { Kyahi.netError(e); }
			}
		};
	}
</script>

<?php require_once 'partials/foot.php'; ?>
