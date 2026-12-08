<?php
/**
 * Pending sync — pos/offline_queue  (§4.2)
 * ============================================================================
 * This screen answers one question for the cashier: "are we in sync?"
 *
 * The queue lives ON THIS DEVICE (IndexedDB), never on the server, so the whole
 * list is rendered by assets/js/pos-offline.js. That also means this page works
 * with no network at all.
 * ============================================================================
 */
    require_once 'includes/pos_tw_header.php';

    $lang_pending_title = $this->lang->line('offline_queue_title');
    $lang_ref           = $this->lang->line('offline_reference');
    $lang_time          = $this->lang->line('date');
    $lang_customer      = $this->lang->line('customer_name');
    $lang_total         = $this->lang->line('total');
    $lang_status        = $this->lang->line('status');
    $lang_waiting       = $this->lang->line('offline_waiting');
    $lang_failed        = $this->lang->line('offline_failed');
    $lang_retry         = $this->lang->line('offline_retry');
    $lang_export        = $this->lang->line('offline_export_queue');
    $lang_print_again   = $this->lang->line('offline_print_receipt');
    $lang_sync_now      = $this->lang->line('offline_sync_now');
    $lang_empty         = $this->lang->line('offline_queue_empty');
    $lang_warn          = $this->lang->line('offline_queue_warning');
?>

<div class="min-h-0 flex-1 overflow-y-auto p-3 sm:p-5" x-data="offlineQueue()" x-cloak>
	<div class="mx-auto w-full max-w-4xl">

		<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
			<h1 class="text-xl font-semibold text-gray-900 sm:text-2xl"><?php echo $lang_pending_title; ?></h1>
			<div class="flex flex-wrap items-center gap-2">
				<button type="button" @click="syncNow()" :disabled="busy"
					class="rounded-lg bg-accent px-4 py-2 text-sm font-medium text-white hover:bg-accent-dark disabled:opacity-50">
					<?php echo $lang_sync_now; ?>
				</button>
				<button type="button" @click="exportQueue()" x-show="rows.length > 0"
					class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
					<?php echo $lang_export; ?>
				</button>
				<a href="<?=base_url()?>pos" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
					<?php echo $this->lang->line('back_to_pos'); ?>
				</a>
			</div>
		</div>

		<!-- The single biggest risk of a browser-based till (§10 #14): clearing
		     site data wipes this queue. Say so, plainly, once, where it matters. -->
		<div class="mb-4 rounded-lg border border-amber-300 bg-amber-50 px-3 py-2 text-xs leading-relaxed text-amber-900">
			<?php echo $lang_warn; ?>
		</div>

		<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
			<div class="overflow-x-auto">
				<table class="min-w-full divide-y divide-gray-200 text-sm">
					<thead class="bg-gray-50 text-left">
						<tr>
							<th class="px-3 py-3 font-medium text-gray-600"><?php echo $lang_ref; ?></th>
							<th class="px-3 py-3 font-medium text-gray-600"><?php echo $lang_time; ?></th>
							<th class="hidden px-3 py-3 font-medium text-gray-600 sm:table-cell"><?php echo $lang_customer; ?></th>
							<th class="px-3 py-3 text-right font-medium text-gray-600"><?php echo $lang_total; ?></th>
							<th class="px-3 py-3 font-medium text-gray-600"><?php echo $lang_status; ?></th>
							<th class="px-3 py-3 font-medium text-gray-600"></th>
						</tr>
					</thead>
					<tbody class="divide-y divide-gray-100">
						<template x-for="r in rows" :key="r.offline_ref">
							<tr class="align-top">
								<td class="px-3 py-3">
									<span class="break-all font-mono text-xs text-gray-700" x-text="r.offline_ref"></span>
								</td>
								<td class="whitespace-nowrap px-3 py-3 text-gray-600" x-text="r.created_datetime"></td>
								<td class="hidden px-3 py-3 text-gray-700 sm:table-cell"
									x-text="r.customer_name || r.walk_in_name || '-'"></td>
								<td class="whitespace-nowrap px-3 py-3 text-right font-semibold text-gray-900"
									x-text="money(r.grandtotal)"></td>
								<td class="px-3 py-3">
									<span class="rounded-full px-2 py-0.5 text-xs font-semibold"
										:class="r.status === 'failed' ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-800'"
										x-text="r.status === 'failed' ? '<?php echo $lang_failed; ?>' : '<?php echo $lang_waiting; ?>'"></span>
									<div x-show="r.error" x-cloak class="mt-1 max-w-xs text-xs text-red-600" x-text="r.error"></div>
								</td>
								<td class="whitespace-nowrap px-3 py-3 text-right">
									<button type="button" @click="printOne(r)"
										class="rounded border border-gray-300 px-2 py-1 text-xs text-gray-700 hover:bg-gray-50"><?php echo $lang_print_again; ?></button>
								</td>
							</tr>
						</template>
					</tbody>
				</table>
			</div>

			<div x-show="rows.length === 0 && !loading" x-cloak class="px-4 py-10 text-center text-sm text-gray-500">
				<?php echo $lang_empty; ?>
			</div>
			<div x-show="loading" class="px-4 py-10 text-center text-sm text-gray-400">&hellip;</div>
		</div>
	</div>
</div>

<script>
	function offlineQueue() {
		return {
			rows: [],
			loading: true,
			busy: false,

			init() {
				if (!window.PosOffline) { this.loading = false; return; }
				window.PosOffline.on('queue', () => this.refresh());
				window.PosOffline.on('ready', () => this.refresh());
				window.PosOffline.start().then(() => this.refresh());
			},

			async refresh() {
				if (!window.PosOffline) { this.loading = false; return; }
				this.rows = await window.PosOffline.allQueued();
				this.loading = false;
			},

			money(n) { return window.PosOffline ? window.PosOffline.money(n) : n; },

			async syncNow() {
				if (!window.PosOffline) { return; }
				this.busy = true;
				await window.PosOffline.syncNow();
				await this.refresh();
				this.busy = false;
			},

			printOne(r) {
				if (!window.PosOffline) { return; }
				window.PosOffline.printHtml(window.PosOffline.receiptHtml(r));
			},

			/* A plain JSON file the manager can keep if the machine dies (§11 #13). */
			exportQueue() {
				const blob = new Blob([JSON.stringify(this.rows, null, 2)], { type: 'application/json' });
				const a = document.createElement('a');
				a.href = URL.createObjectURL(blob);
				a.download = 'offline-queue-' + new Date().toISOString().slice(0, 19).replace(/[:T]/g, '-') + '.json';
				document.body.appendChild(a);
				a.click();
				a.remove();
			}
		};
	}
</script>
