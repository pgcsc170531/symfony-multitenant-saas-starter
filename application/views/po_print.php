<?php
    $settingResult = $this->db->get_where('site_setting');
    $settingData = $settingResult->row();
    $setting_site_name = $settingData->site_name;

    $poDtaData = $this->Constant_model->getDataOneColumn('purchase_order', 'id', $id);

    if (count($poDtaData) == 0) {
        redirect(base_url());
    }

    $po_numb          = $poDtaData[0]->po_number;
    $po_date          = $poDtaData[0]->po_date;
    $po_note          = $poDtaData[0]->note;
    $po_status        = $poDtaData[0]->status;
    $po_outlet_id     = $poDtaData[0]->outlet_id;

    $supplier_name    = $poDtaData[0]->supplier_name;
    $supplier_address = $poDtaData[0]->supplier_address;
    $supplier_email   = $poDtaData[0]->supplier_email;
    $supplier_tel     = $poDtaData[0]->supplier_tel;
    $supplier_fax     = $poDtaData[0]->supplier_fax;

    $outlet_name      = $poDtaData[0]->outlet_name;
    $outlet_address   = $poDtaData[0]->outlet_address;
    $outlet_contact   = $poDtaData[0]->outlet_contact;

    $discount         = $poDtaData[0]->discount_amount;
    $subTotal         = $poDtaData[0]->subTotal;
    $taxTotal         = $poDtaData[0]->tax;
    $grandTotal       = $poDtaData[0]->grandTotal;

    $user_id = $poDtaData[0]->received_user_id;
    $userData = $this->Constant_model->getDataOneColumn('users', 'id', $user_id);
    $received_name = (count($userData) > 0) ? $userData[0]->fullname : '';

    $po_date_display = $po_date;
    if (!empty($po_date) && strtotime($po_date) !== false) {
        $po_date_display = date($dateformat, strtotime($po_date));
    }

    $lang_each_price              = $this->lang->line('each_price');
    $lang_sales_value             = $this->lang->line('sales_value');
    $lang_gross_margin            = $this->lang->line('gross_margin');
    $lang_received_by             = $this->lang->line('received_by');
    $lang_purchase_order_received = $this->lang->line('purchase_order_received');

    if ($po_status == '1') {
        $status_label = $lang_created;
        $status_badge = 'bg-gray-100 text-gray-700';
    } elseif ($po_status == '2') {
        $status_label = $lang_sent_to_supplier;
        $status_badge = 'bg-amber-100 text-amber-700';
    } else {
        $status_label = $lang_received_from_supplier;
        $status_badge = 'bg-green-100 text-green-700';
    }
?>
<!doctype html>
<html lang="en">
<head>
	<meta charset="utf-8" />
	<title><?php echo $lang_purchase_order_received; ?></title>
	<link rel="stylesheet" href="<?=base_url()?>assets/css/tailwind.build.css?v=<?php echo @filemtime(FCPATH.'assets/css/tailwind.build.css'); ?>">
	<style>
		@media print {
			.no-print { display: none !important; }
			body { background: #fff !important; }
		}
	</style>
</head>
<body class="bg-gray-100 text-gray-900 antialiased">
	<div class="mx-auto my-8 max-w-4xl bg-white p-8 shadow-sm print:my-0 print:max-w-none print:p-0 print:shadow-none">
		<!-- Header -->
		<div class="flex items-start justify-between border-b-2 border-gray-900 pb-4">
			<div>
				<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $setting_site_name; ?></h1>
				<p class="mt-1 text-sm font-medium uppercase text-gray-500"><?php echo $lang_purchase_order_received; ?></p>
			</div>
			<span class="rounded-full px-3 py-1 text-xs font-medium <?php echo $status_badge; ?>"><?php echo $status_label; ?></span>
		</div>

		<!-- Supplier + PO info -->
		<div class="grid grid-cols-2 gap-6 border-b border-gray-200 py-5">
			<div>
				<h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-gray-500"><?php echo $lang_suppliers; ?></h2>
				<div class="space-y-1 text-sm">
					<p class="font-semibold text-gray-900"><?php echo $supplier_name; ?></p>
					<p class="text-gray-600"><?php echo $supplier_address; ?></p>
					<p class="text-gray-600"><?php echo $supplier_email; ?></p>
					<p class="text-gray-600"><?php echo $lang_telephone; ?>: <?php echo $supplier_tel; ?></p>
					<p class="text-gray-600"><?php echo $lang_fax; ?>: <?php echo $supplier_fax; ?></p>
				</div>
			</div>
			<div class="text-right">
				<div class="mb-1">
					<span class="text-sm text-gray-500"><?php echo $lang_purchase_order_number; ?>:</span>
					<span class="text-sm font-semibold text-gray-900"><?php echo $po_numb; ?></span>
				</div>
				<div>
					<span class="text-sm text-gray-500"><?php echo $lang_created_date; ?>:</span>
					<span class="text-sm font-semibold text-gray-900"><?php echo $po_date_display; ?></span>
				</div>
			</div>
		</div>

		<!-- Ship To -->
		<div class="border-b border-gray-200 py-5">
			<h2 class="mb-2 text-sm font-semibold uppercase tracking-wide text-gray-500"><?php echo $lang_ship_to; ?></h2>
			<div class="space-y-1 text-sm">
				<p class="font-semibold text-gray-900"><?php echo $outlet_name; ?></p>
				<p class="text-gray-600"><?php echo $outlet_address; ?></p>
				<p class="text-gray-600"><?php echo $lang_telephone; ?>: <?php echo $outlet_contact; ?></p>
			</div>
		</div>

		<?php if (!empty($po_note)) { ?>
		<div class="border-b border-gray-200 py-4">
			<span class="text-sm text-gray-500"><?php echo $lang_note; ?>:</span>
			<span class="text-sm text-gray-700"><?php echo $po_note; ?></span>
		</div>
		<?php } ?>

		<!-- Items -->
		<table class="mt-5 w-full text-sm">
			<thead>
				<tr class="bg-gray-900 text-left text-white">
					<th class="px-3 py-2.5 font-semibold"><?php echo $lang_product_code; ?></th>
					<th class="px-3 py-2.5 font-semibold"><?php echo $lang_product_name; ?></th>
					<th class="px-3 py-2.5 text-center font-semibold"><?php echo $lang_ordered_quantity; ?></th>
					<th class="px-3 py-2.5 text-center font-semibold"><?php echo $lang_received_quantity; ?></th>
					<th class="px-3 py-2.5 text-right font-semibold"><?php echo $lang_each_cost; ?> (<?php echo $currency; ?>)</th>
					<th class="px-3 py-2.5 text-right font-semibold"><?php echo $lang_each_price; ?> (<?php echo $currency; ?>)</th>
				</tr>
			</thead>
			<tbody>
				<?php
                    $tpvalue = 0;
                    $poItemData = $this->Constant_model->getDataOneColumnSortColumn('purchase_order_items', 'po_id', $id, 'id', 'ASC');
                    foreach ($poItemData as $it) {
                        $po_item_pcode = $it->product_code;
                        $po_item_qty   = $it->ordered_qty;
                        $po_rec_qty    = $it->received_qty;
                        $po_rec_cost   = $it->cost;
                        $po_rec_price  = $it->price;
                        $tpvalue      += ((float) $po_rec_qty * (float) $po_rec_price);

                        $poNameResult = $this->db->query("SELECT name FROM products WHERE code = '$po_item_pcode'");
                        $po_name = ($poNameResult->num_rows() > 0) ? $poNameResult->row()->name : ''; ?>
				<tr class="border-b border-gray-200">
					<td class="px-3 py-2.5 font-medium text-gray-900"><?php echo $po_item_pcode; ?></td>
					<td class="px-3 py-2.5 text-gray-700"><?php echo $po_name; ?></td>
					<td class="px-3 py-2.5 text-center text-gray-700"><?php echo $po_item_qty; ?></td>
					<td class="px-3 py-2.5 text-center text-gray-700"><?php echo $po_rec_qty; ?></td>
					<td class="px-3 py-2.5 text-right text-gray-700"><?php echo number_format($po_rec_cost, 2, '.', ''); ?></td>
					<td class="px-3 py-2.5 text-right text-gray-700"><?php echo number_format($po_rec_price, 2, '.', ''); ?></td>
				</tr>
				<?php } ?>
			</tbody>
		</table>

		<!-- Totals -->
		<div class="mt-5 flex justify-end">
			<table class="w-72 text-sm">
				<tr class="border-b border-gray-200">
					<td class="py-2 text-gray-600"><?php echo $lang_discount_amount; ?> (<?php echo $currency; ?>)</td>
					<td class="py-2 text-right font-medium text-gray-900"><?php echo number_format($discount, 2, '.', ''); ?></td>
				</tr>
				<tr class="border-b border-gray-200">
					<td class="py-2 text-gray-600"><?php echo $lang_total; ?> (<?php echo $currency; ?>)</td>
					<td class="py-2 text-right font-medium text-gray-900"><?php echo number_format($subTotal, 2, '.', ''); ?></td>
				</tr>
				<tr class="border-b border-gray-200">
					<td class="py-2 text-gray-600"><?php echo $lang_tax; ?> (<?php echo $tax; ?>%) (<?php echo $currency; ?>)</td>
					<td class="py-2 text-right font-medium text-gray-900"><?php echo number_format($taxTotal, 2, '.', ''); ?></td>
				</tr>
				<tr class="border-b border-gray-200">
					<td class="py-2 font-semibold text-gray-900"><?php echo $lang_totat_payable; ?> (<?php echo $currency; ?>)</td>
					<td class="py-2 text-right font-semibold text-gray-900"><?php echo number_format($grandTotal, 2, '.', ''); ?></td>
				</tr>
				<tr class="border-b border-gray-200">
					<td class="py-2 text-gray-600"><?php echo $lang_sales_value; ?> (<?php echo $currency; ?>)</td>
					<td class="py-2 text-right font-medium text-gray-900"><?php echo number_format($tpvalue, 2, '.', ''); ?></td>
				</tr>
				<tr>
					<td class="py-2 font-semibold text-gray-900"><?php echo $lang_gross_margin; ?> (<?php echo $currency; ?>)</td>
					<td class="py-2 text-right font-semibold text-gray-900"><?php echo number_format(($tpvalue - $grandTotal), 2, '.', ''); ?></td>
				</tr>
			</table>
		</div>

		<!-- Signatures -->
		<div class="mt-12 grid grid-cols-2 gap-8">
			<div>
				<p class="text-sm text-gray-500"><?php echo $lang_received_by; ?></p>
				<p class="mt-1 border-b border-gray-400 pt-6 font-medium text-gray-900"><?php echo $received_name; ?></p>
			</div>
			<div>
				<p class="text-sm text-gray-500"><?php echo $lang_authorized_by; ?></p>
				<p class="mt-1 border-b border-gray-400 pt-6">&nbsp;</p>
			</div>
			<div>
				<p class="text-sm text-gray-500"><?php echo $lang_signature; ?></p>
				<p class="mt-1 border-b border-gray-400 pt-6">&nbsp;</p>
			</div>
		</div>

		<!-- Print action -->
		<div class="no-print mt-8 flex justify-end">
			<button type="button" onclick="window.print()" class="rounded-lg bg-accent px-5 py-2.5 text-sm font-medium text-white hover:bg-accent-dark"><?php echo $this->lang->line('print'); ?></button>
		</div>
	</div>

	<script>
		window.addEventListener('load', function () { window.print(); });
	</script>
</body>
</html>
