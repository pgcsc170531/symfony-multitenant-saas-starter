<?php
    require_once 'includes/tailwind_header.php';
    require_once 'includes/alert.php';

    $poDtaData = $this->Constant_model->getDataOneColumn('purchase_order', 'id', $id);

    if (count($poDtaData) == 0) {
        redirect(base_url());
    }

    $po_numb        = $poDtaData[0]->po_number;
    $po_supplier_id = $poDtaData[0]->supplier_id;
    $po_outlet_id   = $poDtaData[0]->outlet_id;
    $po_date        = $poDtaData[0]->po_date;
    $po_note        = $poDtaData[0]->note;
    $po_status      = $poDtaData[0]->status;

    $lang_delete = $this->lang->line('delete');
    $lang_checked_by_audit = $this->lang->line('checked_by_audit');

    // Outlets (role-scoped, same as legacy view).
    if ($user_role == 1) {
        $outletData = $this->Constant_model->getDataOneColumnSortColumn('outlets', 'status', '1', 'name', 'ASC');
    } else {
        $outletData = $this->Constant_model->getDataOneColumn('outlets', 'id', "$user_outlet");
    }

    // Active suppliers.
    $supplierData = $this->Constant_model->getDataOneColumnSortColumn('suppliers', 'status', '1', 'name', 'ASC');

    // PO statuses (skip Received = 3).
    $poStatusData = $this->Constant_model->getDataAll('purchase_order_status', 'id', 'ASC');

    // Existing line items.
    $existing = array();
    $poItemData = $this->Constant_model->getDataOneColumnSortColumn('purchase_order_items', 'po_id', $id, 'id', 'ASC');
    foreach ($poItemData as $it) {
        $pname = $this->db->query("SELECT name FROM products WHERE code = '{$it->product_code}'")->row();
        $existing[] = array(
            'id'    => $it->id,
            'pcode' => $it->product_code,
            'name'  => $pname ? $pname->name : '',
            'qty'   => $it->ordered_qty,
        );
    }

    $po_date_display = $po_date;
    if (!empty($po_date) && strtotime($po_date) !== false) {
        $po_date_display = date($dateformat, strtotime($po_date));
    }
?>
<script>
	window.PO_EXISTING = <?php echo json_encode($existing); ?>;
	window.PO_CAN_EDIT = <?php echo ($po_status == '1' || $po_status == '2') ? 'true' : 'false'; ?>;
</script>

<div class="w-full" x-data="poEdit()">
	<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
		<h1 class="text-2xl font-semibold text-gray-900"><?php echo ($po_status == '1') ? $lang_edit_po_before_sent : $lang_sent_to_supplier; ?></h1>
		<div class="flex gap-2">
			<?php if ($po_status != '1') { ?>
			<a href="<?=base_url()?>purchase_order/exportPurchaseOrder?id=<?php echo $id; ?>" target="_blank" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_print_purchase_order; ?></a>
			<?php } ?>
			<?php if ($po_status != '3') { ?>
			<a href="<?=base_url()?>purchase_order/receivepo?id=<?php echo $id; ?>" class="rounded-lg bg-green-700 px-4 py-2 text-sm font-medium text-white hover:bg-green-600"><?php echo $lang_receive; ?></a>
			<?php } ?>
			<a href="<?=base_url()?>purchase_order/po_view" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_back; ?></a>
		</div>
	</div>

	<form x-ref="poForm" action="<?=base_url()?>purchase_order/updatePO" method="post" @submit.prevent="submit()" class="space-y-4">
		<input type="hidden" name="id" value="<?php echo $id; ?>" />
		<input type="hidden" name="row_count" :value="added.length + 1" />

		<div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
			<div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_purchase_order_number; ?> <span class="text-red-600">*</span></label>
					<input type="text" name="po_number" maxlength="250" required value="<?php echo $po_numb; ?>"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_outlets; ?> <span class="text-red-600">*</span></label>
					<select name="outlet" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
						<option value=""><?php echo $lang_choose_outlet; ?></option>
						<?php foreach ($outletData as $o) { ?>
						<option value="<?php echo $o->id; ?>" <?php if ($po_outlet_id == $o->id) { echo 'selected="selected"'; } ?>><?php echo $o->name; ?></option>
						<?php } ?>
					</select>
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_suppliers; ?> <span class="text-red-600">*</span></label>
					<select name="supplier" required class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
						<option value=""><?php echo $lang_choose_supplier; ?></option>
						<?php foreach ($supplierData as $s) { ?>
						<option value="<?php echo $s->id; ?>" <?php if ($po_supplier_id == $s->id) { echo 'selected="selected"'; } ?>><?php echo $s->name; ?></option>
						<?php } ?>
					</select>
				</div>
				<div>
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_created_date; ?></label>
					<input type="text" value="<?php echo $po_date_display; ?>" readonly
						class="w-full rounded-lg border border-gray-300 bg-gray-100 px-3 py-2 text-sm focus:outline-none" />
				</div>
				<div class="sm:col-span-2">
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_note; ?></label>
					<textarea name="note" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400"><?php echo $po_note; ?></textarea>
				</div>
				<div class="sm:col-span-3">
					<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_purchase_order_status; ?></label>
					<select name="po_status" class="w-full max-w-xs rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400">
						<?php foreach ($poStatusData as $ps) {
                            if ($ps->id == '3') {
                                continue;
                            }
                            $ps_name = $ps->name;
                            if ($po_status == '1') {
                                if ($ps->id == '2') {
                                    $ps_name = $lang_checked_by_audit;
                                }
                                if ($ps->id == '1') {
                                    $ps_name = $lang_created;
                                }
                            } ?>
						<option value="<?php echo $ps->id; ?>" <?php if ($ps->id == $po_status) { echo 'selected="selected"'; } ?>><?php echo $ps_name; ?></option>
						<?php } ?>
					</select>
				</div>
			</div>
		</div>

		<!-- Searchable product picker (selecting a result adds it automatically) -->
		<div x-show="canEdit" x-cloak class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
			<div class="relative">
				<label class="mb-1 block text-sm font-medium text-gray-700"><?php echo $lang_search_product; ?></label>
				<input type="text" x-model="term" @input.debounce.300ms="search()" @focus="if(term) search()" placeholder="<?php echo $lang_search_product_by_namecode; ?>"
					class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-400" />
				<ul x-show="open && results.length" @click.outside="open = false" x-cloak
					class="absolute z-50 mt-1 max-h-56 w-full overflow-y-auto rounded-lg border border-gray-200 bg-white shadow-lg">
					<template x-for="p in results" :key="p.code">
						<li @click="addProduct(p)" class="cursor-pointer px-3 py-2 text-sm hover:bg-gray-100">
							<span class="font-medium text-gray-900" x-text="p.name"></span>
							<span class="ml-2 text-xs text-gray-500" x-text="'(' + p.code + ')'"></span>
						</li>
					</template>
				</ul>
			</div>
		</div>

		<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
			<div class="overflow-x-auto">
				<table class="min-w-full divide-y divide-gray-200 text-sm">
					<thead class="bg-gray-50 text-left">
						<tr>
							<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_product_code; ?></th>
							<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_product_name; ?></th>
							<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_order_qty; ?></th>
							<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_action; ?></th>
						</tr>
					</thead>
					<tbody class="divide-y divide-gray-100">
						<template x-for="item in existing" :key="item.id">
							<tr>
								<td class="px-4 py-3 text-gray-900" x-text="item.pcode"></td>
								<td class="px-4 py-3 text-gray-600" x-text="item.name"></td>
								<td class="px-4 py-3">
									<input type="number" step="1" min="1" :name="'existQty_' + item.id" x-model="item.qty" :readonly="!canEdit"
										class="w-24 rounded-lg border border-gray-300 px-3 py-1.5 text-sm focus:border-gray-500 focus:outline-none disabled:bg-gray-100" />
								</td>
								<td class="px-4 py-3">
									<template x-if="canEdit">
										<button type="button" @click="removeItem(item)" class="inline-flex items-center rounded-md border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50"><?php echo $lang_delete; ?></button>
									</template>
									<template x-if="!canEdit"><span class="text-gray-300">-</span></template>
								</td>
							</tr>
						</template>
						<template x-for="(a, ai) in added" :key="'new-' + ai">
							<tr>
								<td class="px-4 py-3 text-gray-900">
									<input type="hidden" :name="'pcode_' + (ai + 1)" :value="a.pcode" />
									<span x-text="a.pcode"></span>
								</td>
								<td class="px-4 py-3 text-gray-600" x-text="a.name"></td>
								<td class="px-4 py-3">
									<input type="number" step="1" min="1" :name="'qty_' + (ai + 1)" x-model="a.qty"
										class="w-24 rounded-lg border border-gray-300 px-3 py-1.5 text-sm focus:border-gray-500 focus:outline-none" />
								</td>
								<td class="px-4 py-3">
									<button type="button" @click="removeAdded(ai)" class="inline-flex items-center rounded-md border border-red-200 px-2 py-1 text-xs font-medium text-red-700 hover:bg-red-50"><?php echo $lang_delete; ?></button>
								</td>
							</tr>
						</template>
						<tr x-show="existing.length === 0 && added.length === 0">
							<td colspan="4" class="px-4 py-6 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
						</tr>
					</tbody>
				</table>
			</div>
		</div>

		<div x-show="canEdit" x-cloak class="flex justify-end">
			<button type="submit" :disabled="loading" class="rounded-lg bg-accent px-6 py-2.5 text-sm font-medium text-white hover:bg-accent-dark disabled:opacity-60">
				<span x-show="!loading"><?php echo $lang_update_purchase_order; ?></span>
				<span x-show="loading"><?php echo $this->lang->line('please_wait'); ?></span>
			</button>
		</div>
	</form>
</div>

<script>
	function poEdit() {
		return {
			existing: window.PO_EXISTING,
			added: [],
			term: '',
			results: [],
			open: false,
			searching: false,
			loading: false,
			canEdit: window.PO_CAN_EDIT,
			async search() {
				if (!this.term || this.term.length < 1) { this.results = []; this.open = false; return; }
				this.searching = true;
				try {
					const res = await Kyahi.postJSON('<?=base_url()?>purchase_order/search_products_ajax', { term: this.term });
					this.results = (res.success && res.data && res.data.products) ? res.data.products : [];
					this.open = this.results.length > 0;
				} catch (e) {
					this.results = [];
					this.open = false;
				}
				this.searching = false;
			},
			addProduct(p) {
				if (!p || !p.code) { return; }
				if (this.added.some(function (a) { return a.pcode === p.code; })) {
					Kyahi.alert('error', 'Product already added.');
					return;
				}
				this.added.push({ pcode: p.code, name: p.name, qty: 1 });
				this.term = '';
				this.results = [];
				this.open = false;
			},
			removeAdded(i) {
				this.added.splice(i, 1);
			},
			async removeItem(item) {
				if (!confirm('<?php echo $lang_delete; ?>?')) { return; }
				try {
					const res = await fetch('<?=base_url()?>purchase_order/deletePOItem?po_item_id=' + item.id + '&po_id=<?php echo $id; ?>', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
					const data = await res.json();
					if (data.success) {
						Kyahi.alert('success', data.message);
						this.existing = this.existing.filter(function (e) { return e.id !== item.id; });
					} else {
						Kyahi.alert('error', data.message || Kyahi.msg('unknown'));
					}
				} catch (e) { Kyahi.netError(e); }
			},
			async submit() {
				this.loading = true;
				const form = this.$refs.poForm;
				const fd = new URLSearchParams(new FormData(form));
				try {
					const res = await fetch(form.action, { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } });
					const data = await res.json();
					if (data.success) {
						Kyahi.alert('success', data.message);
						setTimeout(function () { window.location.href = '<?=base_url()?>purchase_order/po_view'; }, 2000);
					} else {
						Kyahi.alert('error', data.message);
					}
				} catch (e) { Kyahi.netError(e); }
				this.loading = false;
			}
		};
	}
</script>

<?php
    require_once 'includes/tailwind_footer.php';
?>
