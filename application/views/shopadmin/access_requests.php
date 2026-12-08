<?php $current = 'access'; require_once 'partials/head.php'; ?>

<h1 class="mb-4 text-xl font-semibold text-gray-900">Access requests</h1>
<p class="mb-4 text-sm text-gray-500">Review customer requests, link them to an existing customer (or create one), then activate to issue a PIN.</p>

<div class="space-y-3">
	<?php if (empty($requests)) { ?>
		<p class="text-sm text-gray-500">No access requests.</p>
	<?php } ?>

	<?php foreach ($requests as $r) { ?>
	<div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm" x-data="accessRow(<?php echo $r->id; ?>)">
		<div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
			<div>
				<p class="font-medium text-gray-900"><?php echo htmlspecialchars($r->fullname); ?></p>
				<p class="text-sm text-gray-500"><?php echo htmlspecialchars($r->mobile); ?></p>
				<p class="mt-1 text-xs text-gray-400">Requested <?php echo $r->created_datetime; ?> · <span class="font-medium"><?php echo $r->status; ?></span></p>
			</div>

			<?php if ($r->status === 'pending') { ?>
			<div class="w-full sm:w-96">
				<div class="relative">
					<input type="text" x-model="q" @input.debounce.400ms="search()" placeholder="Search existing customer (name or phone)..."
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" />
					<div x-show="results.length > 0" x-cloak class="absolute z-10 mt-1 w-full rounded-lg border border-gray-200 bg-white shadow-lg">
						<template x-for="c in results" :key="c.id">
							<button type="button" @click="select(c)" class="block w-full px-3 py-2 text-left text-sm hover:bg-gray-100">
								<span x-text="c.fullname + ' — ' + c.mobile"></span>
							</button>
						</template>
					</div>
				</div>
				<p class="mt-1 text-xs text-gray-400">Selected: <span x-text="selectedName || '(none — a new customer will be created)'"></span></p>
				<div class="mt-2 flex gap-2">
					<button @click="activate()" :disabled="busy" class="rounded-lg bg-gray-900 px-3 py-2 text-xs font-medium text-white hover:bg-gray-700 disabled:opacity-60">Activate</button>
					<button @click="reject()" :disabled="busy" class="rounded-lg border border-gray-300 px-3 py-2 text-xs text-gray-700 hover:bg-gray-100 disabled:opacity-60">Reject</button>
				</div>
				<p x-show="pinIssued" x-cloak class="mt-2 rounded-lg bg-green-50 px-3 py-2 text-xs font-medium text-green-700">
					PIN issued: <span x-text="pin"></span> — relay this to the customer.
				</p>
			</div>
			<?php } ?>
		</div>
	</div>
	<?php } ?>
</div>

<script>
	function accessRow(requestId) {
		return {
			request_id: requestId,
			q: '',
			results: [],
			selectedId: 0,
			selectedName: '',
			busy: false,
			pinIssued: false,
			pin: '',

			async search() {
				if (!this.q) { this.results = []; return; }
				try {
					const res = await Kyahi.postJSON('<?=base_url()?>shopadmin/search_customers_json', { q: this.q });
					this.results = (res.success && res.data) ? res.data.customers : [];
				} catch (e) {
					this.results = [];
				}
			},

			select(c) {
				this.selectedId = c.id;
				this.selectedName = c.fullname;
				this.results = [];
			},

			async activate() {
				this.busy = true;
				try {
					const res = await Kyahi.postJSON('<?=base_url()?>shopadmin/activate', {
						request_id: this.request_id,
						customer_id: this.selectedId
					});
					if (res.success) {
						this.pin = res.data.pin;
						this.pinIssued = true;
						Kyahi.alert('success', 'Access activated.');
					} else {
						Kyahi.alert('error', res.message || Kyahi.msg('unknown'));
					}
				} catch (e) { Kyahi.netError(e); } finally {
					this.busy = false;
				}
			},

			async reject() {
				this.busy = true;
				try {
					const res = await Kyahi.postJSON('<?=base_url()?>shopadmin/reject_request', { request_id: this.request_id });
					if (res.success) {
						Kyahi.alert('success', res.message);
						setTimeout(function () { window.location.reload(); }, 2000);
					} else {
						Kyahi.alert('error', res.message || Kyahi.msg('unknown'));
					}
				} catch (e) { Kyahi.netError(e); } finally {
					this.busy = false;
				}
			}
		};
	}
</script>

<?php require_once 'partials/foot.php'; ?>
