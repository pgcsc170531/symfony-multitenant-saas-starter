<?php
    require_once 'includes/tailwind_header.php';

    $prodArr = array();
    foreach ($products as $prod) {
        $is_counted = isset($counted[$prod->code]);
        if ($is_counted) {
            $ci = $counted[$prod->code];
            $prodArr[] = array(
                'code' => $prod->code,
                'name' => $prod->name,
                'current_qty' => (float) $ci->system_qty,
                'counted_qty' => (float) $ci->counted_qty,
                'variance' => (float) $ci->variance,
                'status' => 'taken',
            );
        } else {
            $prodArr[] = array(
                'code' => $prod->code,
                'name' => $prod->name,
                'current_qty' => (float) $prod->current_qty,
                'counted_qty' => null,
                'variance' => null,
                'status' => 'pending',
            );
        }
    }
?>

<div class="w-full" x-data="stockCount()">
	<div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $this->lang->line('physical_stock_count'); ?></h1>
		<form action="<?=base_url()?>stock_take/apply_inventory" method="post" onsubmit="return confirm('<?php echo addslashes($this->lang->line('apply_confirm')); ?>');">
			<input type="hidden" name="stock_take_id" value="<?php echo $stock_take_id; ?>" />
			<button type="submit" class="rounded-lg bg-red-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-red-500"><?php echo $this->lang->line('finish_apply'); ?></button>
		</form>
	</div>

	<?php if ($is_admin) { ?>
	<div class="mb-6 rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
		<form method="get" action="<?=base_url()?>stock_take/count_interface" class="flex items-center gap-3">
			<input type="hidden" name="id" value="<?php echo $stock_take_id; ?>" />
			<label class="text-sm font-medium text-gray-700"><?php echo $this->lang->line('choose_outlet'); ?>:</label>
			<select name="outlet" onchange="this.form.submit()"
				class="rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
				<?php foreach ($outlets as $o) { ?>
					<option value="<?php echo $o->id; ?>" <?php if ((int) $o->id === (int) $active_outlet) { echo 'selected="selected"'; } ?>><?php echo $o->name; ?></option>
				<?php } ?>
			</select>
		</form>
	</div>
	<?php } ?>

	<div class="mb-6 rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-800">
		<?php echo $this->lang->line('stock_take_instructions'); ?>
	</div>

	<div class="mb-6">
		<input type="text" x-model="search" placeholder="<?php echo $this->lang->line('scan_barcode'); ?>" autofocus
			class="w-full max-w-md rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gray-500 focus:outline-none" />
	</div>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_product_code; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $lang_product_name; ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('current_qty'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('counted_qty'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('variance'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('status'); ?></th>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $this->lang->line('action'); ?></th>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<template x-for="p in filtered" :key="p.code">
						<tr>
							<td class="px-4 py-3 font-medium text-gray-900" x-text="p.code"></td>
							<td class="px-4 py-3 text-gray-900" x-text="p.name"></td>
							<td class="px-4 py-3 text-gray-900" x-text="p.current_qty"></td>
							<td class="px-4 py-3">
								<input x-show="p.status === 'pending'" type="number" step="any" x-model.number="p.counted_qty" placeholder="<?php echo $this->lang->line('counted_qty'); ?>" class="w-28 rounded-lg border border-gray-300 px-2 py-1.5 text-sm focus:border-gray-500 focus:outline-none" />
								<span x-show="p.status === 'taken'" class="font-medium text-gray-900" x-text="p.counted_qty"></span>
							</td>
							<td class="px-4 py-3">
								<span x-show="p.status === 'taken'" class="font-semibold" :class="p.variance < 0 ? 'text-red-600' : (p.variance > 0 ? 'text-green-600' : 'text-gray-500')" x-text="(p.variance > 0 ? '+' : '') + p.variance"></span>
								<span x-show="p.status === 'pending'">-</span>
							</td>
							<td class="px-4 py-3">
								<span x-show="p.status === 'taken'" class="rounded bg-green-100 px-2 py-0.5 text-xs font-semibold text-green-700"><?php echo $this->lang->line('stock_taken'); ?></span>
								<span x-show="p.status === 'pending'" class="rounded bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-700"><?php echo $this->lang->line('pending'); ?></span>
							</td>
							<td class="px-4 py-3">
								<button x-show="p.status === 'pending'" type="button" @click="confirm(p)" class="rounded-md bg-accent px-3 py-1.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $this->lang->line('confirm'); ?></button>
								<span x-show="p.status === 'taken'" class="text-sm font-medium text-green-600"><?php echo $this->lang->line('saved'); ?></span>
							</td>
						</tr>
					</template>
					<tr x-show="filtered.length === 0">
						<td colspan="7" class="px-4 py-8 text-center text-gray-400"><?php echo $lang_no_match_found; ?></td>
					</tr>
				</tbody>
			</table>
		</div>
	</div>
</div>

<script>
	window.ST_PRODUCTS = <?php echo json_encode($prodArr); ?>;

	function stockCount() {
		return {
			stock_take_id: '<?php echo $stock_take_id; ?>',
			products: window.ST_PRODUCTS || [],
			search: '',
			get filtered() {
				const q = this.search.trim().toLowerCase();
				if (!q) return this.products;
				return this.products.filter(function (p) {
					return String(p.code).toLowerCase().indexOf(q) !== -1 || String(p.name).toLowerCase().indexOf(q) !== -1;
				});
			},
			async confirm(p) {
				if (p.counted_qty === null || p.counted_qty === '' || p.counted_qty === undefined) {
					Kyahi.alert('error', '<?php echo $this->lang->line('enter_counted_qty'); ?>');
					return;
				}
				try {
					const res = await fetch('<?=base_url()?>stock_take/save_count', {
						method: 'POST',
						body: new URLSearchParams({ stock_take_id: this.stock_take_id, product_code: p.code, counted_qty: p.counted_qty }),
						headers: { 'X-Requested-With': 'XMLHttpRequest' }
					});
					const data = await res.json();
					if (data.success) {
						p.variance = data.data.variance;
						p.current_qty = data.data.system_qty;
						p.status = 'taken';
						this.search = '';
					} else {
						Kyahi.alert('error', data.message || Kyahi.msg('unknown'));
					}
				} catch (e) { Kyahi.netError(e); }
			}
		};
	}
</script>

<?php
    require_once 'includes/alert.php';
    require_once 'includes/tailwind_footer.php';
?>