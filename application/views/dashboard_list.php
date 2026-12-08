<?php
    require_once 'includes/tailwind_header.php';
    require_once 'includes/alert.php';

    // Optional: parallel array of product codes, one per row. When present (and
    // the user may edit products) each row opens the shared product edit modal.
    $row_codes  = isset($row_codes) ? $row_codes : array();
    $can_edit   = isset($can_edit) ? $can_edit : false;
    $click_hint = isset($lang_click_to_edit) ? $lang_click_to_edit : '';
    $editable   = ($can_edit && !empty($row_codes));

    // Zip the server-rendered rows with their codes so Alpine can search them
    // client-side without another round trip. `key` is unique AND stable (the
    // row's code) — never derive an x-for key from the loop index.
    $list = array();
    foreach ($rows as $i => $row) {
        $code = isset($row_codes[$i]) ? (string) $row_codes[$i] : '';
        $list[] = array(
            'key'   => ($code !== '') ? $code : ('row-' . $i),
            'code'  => $code,
            'cells' => array_values($row),
        );
    }

    $lang_search = $this->lang->line('search');
    $lang_reset  = $this->lang->line('reset');
?>
<div class="w-full"
	x-data="dashList(<?php echo htmlspecialchars(json_encode($list), ENT_QUOTES, 'UTF-8'); ?>, <?php echo $editable ? 'true' : 'false'; ?>)"
	@product-saved.window="setTimeout(function () { window.location.reload(); }, 2000)">
	<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
		<div>
			<h1 class="text-2xl font-semibold text-gray-900"><?php echo $title; ?></h1>
			<?php if ($editable && $click_hint !== '') { ?>
			<p class="mt-1 text-sm text-gray-500"><?php echo $click_hint; ?></p>
			<?php } ?>
		</div>
		<a href="<?=base_url()?>dashboard" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $this->lang->line('back'); ?></a>
	</div>

	<div class="mb-4 flex flex-wrap items-center gap-2">
		<input type="text" x-model="term" @focus="$event.target.select()" placeholder="<?php echo $lang_search; ?>..."
			class="w-full max-w-xs rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
		<button type="button" x-show="term !== ''" x-cloak @click="term = ''"
			class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_reset; ?></button>
		<span class="text-xs text-gray-500" x-show="term !== ''" x-cloak>
			<span x-text="filtered().length"></span> / <span x-text="rows.length"></span>
		</span>
	</div>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<div class="overflow-x-auto">
			<table class="min-w-full divide-y divide-gray-200 text-sm">
				<thead class="bg-gray-50 text-left">
					<tr>
					<?php foreach ($headers as $h) { ?>
						<th class="px-4 py-3 font-medium text-gray-600"><?php echo $h; ?></th>
					<?php } ?>
					</tr>
				</thead>
				<tbody class="divide-y divide-gray-100">
					<template x-for="r in filtered()" :key="r.key">
						<tr :class="clickable(r) ? 'cursor-pointer hover:bg-sky-50' : ''"
							:tabindex="clickable(r) ? 0 : -1"
							@click="open(r)"
							@keydown.enter="open(r)">
							<template x-for="(cell, ci) in r.cells" :key="r.key + '-c' + ci">
								<td class="px-4 py-3 text-gray-900" x-text="cell"></td>
							</template>
						</tr>
					</template>
					<tr x-show="filtered().length === 0">
						<td colspan="<?php echo count($headers); ?>" class="px-4 py-8 text-center text-gray-400"><?php echo $this->lang->line('no_match_found'); ?></td>
					</tr>
				</tbody>
			</table>
		</div>
	</div>

	<?php if ($editable) { require_once 'includes/product_edit_modal.php'; } ?>
</div>

<script>
	// Client-side search over the rows the controller already rendered.
	// Every whitespace-separated word must appear somewhere in the row
	// (product name, quantity, expiry date, code, ...).
	function dashList(rows, editable) {
		return {
			rows: rows || [],
			editable: !!editable,
			term: '',
			matches(row) {
				const t = String(this.term || '').toLowerCase().trim();
				if (!t) { return true; }
				const hay = (String(row.code || '') + ' ' + (row.cells || []).join(' ')).toLowerCase();
				const tokens = t.split(/\s+/);
				for (let i = 0; i < tokens.length; i++) {
					if (tokens[i] && hay.indexOf(tokens[i]) === -1) { return false; }
				}
				return true;
			},
			filtered() {
				const self = this;
				return this.rows.filter(function (r) { return self.matches(r); });
			},
			clickable(row) {
				return this.editable && row && row.code;
			},
			open(row) {
				if (this.clickable(row)) { openProductEdit(row.code); }
			}
		};
	}
</script>

<?php
    require_once 'includes/tailwind_footer.php';
?>
