<?php require_once 'partials/head.php'; ?>

<main class="mx-auto w-full max-w-5xl flex-1 px-4 py-12">
	<div class="grid grid-cols-1 items-center gap-10 lg:grid-cols-2">

		<!-- Hero / advertisement -->
		<div>
			<div class="mb-5 flex h-14 w-14 items-center justify-center rounded-2xl bg-gray-900 text-white">
				<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-7 w-7">
					<path stroke-linecap="round" stroke-linejoin="round" d="M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 0 0-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 0 0-16.536-1.84M7.5 14.25 5.106 5.272M6 20.25a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Zm12.75 0a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Z" />
				</svg>
			</div>

			<h1 class="text-3xl font-bold leading-tight text-gray-900"><?php echo !empty($welcome_title) ? htmlspecialchars($welcome_title) : $site_name; ?></h1>

			<?php if (!empty($welcome_message)) { ?>
				<p class="mt-3 text-base text-gray-600"><?php echo htmlspecialchars($welcome_message); ?></p>
			<?php } else { ?>
				<p class="mt-3 text-base text-gray-600">Log in to check what is available and place your order — no phone calls, no trips to the shop.</p>
			<?php } ?>

			<div class="mt-6 grid grid-cols-1 gap-3 sm:grid-cols-3">
				<div class="rounded-xl border border-gray-200 bg-white p-4 text-center shadow-sm">
					<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="mx-auto h-6 w-6 text-gray-700">
						<path stroke-linecap="round" stroke-linejoin="round" d="M15.75 10.5V6a3.75 3.75 0 1 0-7.5 0v4.5m11.356-1.993 1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 0 1-1.12-1.243l1.264-12A1.125 1.125 0 0 1 5.513 7.5h12.974c.576 0 1.059.435 1.119 1.007ZM8.625 10.5a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm7.5 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z" />
					</svg>
					<p class="mt-2 text-xs font-medium text-gray-700"><?php echo $this->lang->line('shop_benefit_order'); ?></p>
				</div>

				<div class="rounded-xl border border-gray-200 bg-white p-4 text-center shadow-sm">
					<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="mx-auto h-6 w-6 text-gray-700">
						<path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
					</svg>
					<p class="mt-2 text-xs font-medium text-gray-700"><?php echo $this->lang->line('shop_benefit_stock'); ?></p>
				</div>

				<div class="rounded-xl border border-gray-200 bg-white p-4 text-center shadow-sm">
					<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="mx-auto h-6 w-6 text-gray-700">
						<path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 0 0 2.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 0 1-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 0 0-1.091-.852H4.5A2.25 2.25 0 0 0 2.25 4.5v2.25Z" />
					</svg>
					<p class="mt-2 text-xs font-medium text-gray-700"><?php echo $this->lang->line('shop_benefit_nocall'); ?></p>
				</div>
			</div>
		</div>

		<!-- Login / request card -->
		<div class="rounded-xl border border-gray-200 bg-white p-8 shadow-sm" x-data="shopLogin()">
			<h2 class="mb-4 text-lg font-semibold text-gray-900"><?php echo $this->lang->line('login'); ?></h2>

		<!-- Step 1: phone -->
		<div x-show="step === 'phone'">
			<form @submit.prevent="checkPhone()" class="space-y-4">
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700">Phone number</label>
					<input type="tel" x-model="mobile" required autofocus
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
				</div>
				<button type="submit" :disabled="loading"
					class="w-full rounded-lg bg-gray-900 px-4 py-2.5 text-sm font-medium text-white transition hover:bg-gray-700 disabled:opacity-60">
					<span x-show="!loading">Continue</span>
					<span x-show="loading">Please wait...</span>
				</button>
			</form>
		</div>

		<!-- Step 2: PIN -->
		<div x-show="step === 'pin'" x-cloak>
			<form @submit.prevent="login()" class="space-y-4">
				<p class="text-sm text-gray-600">Enter your PIN for <span class="font-medium" x-text="mobile"></span></p>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700">PIN</label>
					<input type="password" x-model="pin" required inputmode="numeric" autofocus
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
				</div>
				<button type="submit" :disabled="loading"
					class="w-full rounded-lg bg-gray-900 px-4 py-2.5 text-sm font-medium text-white transition hover:bg-gray-700 disabled:opacity-60">
					<span x-show="!loading">Login</span>
					<span x-show="loading">Please wait...</span>
				</button>
				<button type="button" @click="step = 'phone'" class="w-full text-center text-sm text-gray-500 hover:text-gray-700">Back</button>
			</form>
		</div>

		<!-- Step 3: request access -->
		<div x-show="step === 'request'" x-cloak>
			<form @submit.prevent="requestAccess()" class="space-y-4">
				<p class="text-sm text-gray-600">This number is not set up for online access yet. Request access and the shop will contact you with your PIN.</p>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700">Full name</label>
					<input type="text" x-model="fullname" required
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700">Phone number</label>
					<input type="tel" x-model="mobile" required
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
				</div>
				<button type="submit" :disabled="loading"
					class="w-full rounded-lg bg-gray-900 px-4 py-2.5 text-sm font-medium text-white transition hover:bg-gray-700 disabled:opacity-60">
					<span x-show="!loading">Request access</span>
					<span x-show="loading">Please wait...</span>
				</button>
				<button type="button" @click="step = 'phone'" class="w-full text-center text-sm text-gray-500 hover:text-gray-700">Back</button>
			</form>
		</div>

		<!-- Step 4: done -->
		<div x-show="step === 'done'" x-cloak class="text-center">
			<p class="text-sm text-gray-600">Your request has been received. The shop will contact you with your PIN.</p>
			<button type="button" @click="step = 'phone'; fullname = ''" class="mt-4 text-sm font-medium text-gray-900 underline">Start over</button>
		</div>
	</div>
	</div>
</main>

<script>
	function shopLogin() {
		return {
			step: 'phone',
			mobile: '',
			pin: '',
			fullname: '',
			loading: false,

			async checkPhone() {
				this.loading = true;
				try {
					const res = await Kyahi.postJSON('<?=base_url()?>shop/check_phone', { mobile: this.mobile });
					if (res.success) {
						if (res.data && res.data.status === 'pin') {
							this.step = 'pin';
						} else {
							this.step = 'request';
						}
					} else {
						Kyahi.alert('error', res.message || Kyahi.msg('unknown'));
					}
				} catch (e) { Kyahi.netError(e); } finally {
					this.loading = false;
				}
			},

			async login() {
				this.loading = true;
				try {
					const res = await Kyahi.postJSON('<?=base_url()?>shop/attempt_login', {
						mobile: this.mobile,
						pin: this.pin
					});
					if (res.success) {
						window.location.href = res.redirect || '<?=base_url()?>shop';
					} else {
						Kyahi.alert('error', res.message || 'Login failed.');
					}
				} catch (e) { Kyahi.netError(e); } finally {
					this.loading = false;
				}
			},

			async requestAccess() {
				this.loading = true;
				try {
					const res = await Kyahi.postJSON('<?=base_url()?>shop/request_access', {
						fullname: this.fullname,
						mobile: this.mobile
					});
					if (res.success) {
						this.step = 'done';
					} else {
						Kyahi.alert('error', res.message || Kyahi.msg('unknown'));
					}
				} catch (e) { Kyahi.netError(e); } finally {
					this.loading = false;
				}
			}
		};
	}
</script>

<?php require_once 'partials/foot.php'; ?>
