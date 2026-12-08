<?php
    /*
     * SUPPLIER PAYMENT RECEIPT — the slip handed over (or filed) when the shop pays
     * a supplier. Same 80 mm slip family as the sale receipt and the order bill, so
     * every document the shop prints looks like it came from the same system.
     *
     * The balance printed here is supplier_ledger.balance_after — the figure frozen
     * on THAT row — so reprinting an old receipt can never show today's balance.
     */
    $entry    = isset($entry) ? $entry : null;
    $supplier = isset($supplier) ? $supplier : null;

    $supplier_name = $supplier ? $supplier->name : '';
    $supplier_tel  = $supplier ? $supplier->tel : '';
    $supplier_mail = $supplier ? $supplier->email : '';

    // The date printed on the slip is the day the MONEY MOVED (payment_date), which
    // may be earlier than the day the row was typed in. Rows posted before
    // db_upgrade_036 have no payment_date and fall back to created_datetime.
    $paid_dtm = date($dateformat, strtotime($this->Constant_model->ledger_row_date($entry)));
?>
<!doctype html>
<html>
	<head>
		<meta charset="utf-8" />
		<meta name="viewport" content="width=device-width, initial-scale=1" />
		<title><?php echo $lang_pay_supplier; ?> : <?php echo $entry->reference_id; ?></title>
		<link rel="stylesheet" href="<?=base_url()?>assets/css/tailwind.build.css?v=<?php echo @filemtime(FCPATH.'assets/css/tailwind.build.css'); ?>">
		<script src="<?=base_url()?>assets/js/html2canvas.min.js"></script>
		<style>
			#receipt { width: 80mm; max-width: 100%; margin-left: auto; margin-right: auto; font-weight: 700; }
			/*
			  80 mm thermal paper prints lighter than the screen, so the whole slip is
			  forced to bold in pure black — that also flattens the Tailwind colours,
			  which a monochrome head can only dither to grey. Weight and size mirror
			  print_invoice so every slip from the system reads the same.
			*/
			#receipt, #receipt * { font-weight: 700; color: #000; }
			#receipt {
				-webkit-print-color-adjust: exact;
				print-color-adjust: exact;
			}
			#receipt b, #receipt strong, #receipt .font-bold, #receipt .font-black { font-weight: 700; }
			@media print {
				@page { size: 80mm auto; margin: 0; }
				html, body { width: 80mm; margin: 0 !important; padding: 0 !important; background: #fff !important; }
				body * { visibility: hidden; }
				#receipt, #receipt * { visibility: visible; }
				#receipt { position: absolute; left: 0; top: 0; width: 80mm; border: none !important; border-radius: 0 !important; box-shadow: none !important; padding: 4mm !important; font-size: 10px; font-weight: 700; text-transform: uppercase; }
				.no-print { display: none !important; }
			}
		</style>
	</head>

<body class="bg-gray-100 text-gray-900">
	<div class="no-print mb-4 flex flex-wrap justify-center gap-2 px-4 pt-4">
		<button type="button" onclick="window.print()" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700"><?php echo $lang_print; ?></button>
		<button type="button" onclick="shareReceipt()" class="rounded-lg bg-green-600 px-4 py-2 text-sm font-medium text-white hover:bg-green-500"><?php echo $lang_share; ?></button>
		<a href="<?=base_url()?>setting/supplier_ledger?id=<?php echo (int) $entry->supplier_id; ?>" class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-medium text-white hover:bg-blue-600"><?php echo $lang_back; ?></a>
	</div>

	<div id="receipt" class="relative mx-auto w-full overflow-hidden rounded-2xl border border-gray-200 bg-white p-4 shadow-lg">
		<div class="relative">
			<!-- Header -->
			<div class="border-x border-t border-black">
				<div class="flex items-center justify-center gap-2 border-b border-black px-2 py-2">
					<img src="<?php echo $this->Constant_model->logo_url($site_logo); ?>" alt="Logo" class="h-14 w-14 object-contain" />
					<h2 class="text-[14px] font-black leading-tight"><?php echo $site_name; ?></h2>
				</div>
				<div class="px-2 py-1 text-[10px] leading-snug">
					<div class="text-left"><?php echo $lang_suppliers; ?> : <?php echo htmlspecialchars($supplier_name); ?></div>
					<?php if (!empty($supplier_tel)) { ?>
					<div class="text-left"><?php echo $this->lang->line('telephone'); ?> : <?php echo htmlspecialchars($supplier_tel); ?></div>
					<?php } ?>
					<div class="text-left"><?php echo $lang_reference; ?> : <?php echo $entry->reference_id; ?></div>
					<div class="text-left"><?php echo $lang_date; ?> : <?php echo $paid_dtm; ?></div>
				</div>
			</div>

			<!-- Document title -->
			<div class="border-x border-black">
				<div class="border-y border-dashed border-black px-2 py-1 text-center text-[11px] font-black uppercase tracking-[0.25em]"><?php echo $lang_pay_supplier; ?></div>
			</div>

			<!-- Amount -->
			<table class="w-full border-collapse border border-black text-[10px]">
				<tbody>
					<tr>
						<td class="border border-black px-1 py-1 text-left"><?php echo $lang_amount; ?></td>
						<td class="border border-black px-1 py-1 text-right font-bold"><?php echo $currency; ?> <?php echo number_format((float) $entry->amount, 2); ?></td>
					</tr>
					<tr>
						<td class="border border-black px-1 py-1 text-left"><?php echo $lang_payment_method; ?></td>
						<td class="border border-black px-1 py-1 text-right"><?php echo empty($entry->payment_method_name) ? '&mdash;' : htmlspecialchars($entry->payment_method_name); ?></td>
					</tr>
					<tr>
						<td class="border border-black px-1 py-1 text-left"><?php echo $lang_outstanding_balance; ?></td>
						<td class="border border-black px-1 py-1 text-right font-bold"><?php echo $currency; ?> <?php echo number_format((float) $entry->balance_after, 2); ?></td>
					</tr>
					<?php if (!empty($entry->note)) { ?>
					<tr>
						<td colspan="2" class="border border-black px-1 py-1 text-left">
							<span class="font-bold"><?php echo $lang_note; ?> :</span> <?php echo nl2br(htmlspecialchars($entry->note)); ?>
						</td>
					</tr>
					<?php } ?>
					<?php if (!empty($paid_by)) { ?>
					<tr>
						<td colspan="2" class="border border-black px-1 py-1 text-left"><?php echo $this->lang->line('prepared_by'); ?> : <?php echo htmlspecialchars($paid_by); ?></td>
					</tr>
					<?php } ?>
				</tbody>
			</table>

			<!-- Footer -->
			<div class="border-t border-black px-1 py-2 text-center text-[10px]"><img src="<?=base_url()?>assets/img/logo/favicon.svg" width="12" height="12" alt="<?php echo APP_BRAND; ?>" style="display:inline-block;vertical-align:-1px;margin-right:3px;-webkit-print-color-adjust:exact;print-color-adjust:exact;" /><?php echo APP_BRAND; ?>.ng | 08066620283</div>
		</div>
	</div>

<script>
	window.addEventListener('load', function () {
		window.print();
	});

	document.addEventListener('keydown', function (event) {
		if ((event.ctrlKey || event.metaKey) && (event.key === "p" || event.keyCode === 80)) {
			event.preventDefault();
			return false;
		}
		if (event.key === "F5" || event.keyCode === 116) {
			event.preventDefault();
			return false;
		}
		if ((event.ctrlKey || event.metaKey) && (event.key === "r" || event.keyCode === 82)) {
			event.preventDefault();
			return false;
		}
	});

	function shareReceipt() {
		var el = document.getElementById('receipt');
		html2canvas(el, { scale: 2, backgroundColor: '#ffffff', useCORS: true, logging: false }).then(function (canvas) {
			canvas.toBlob(function (blob) {
				var ref = '<?php echo $entry->reference_id; ?>';
				var file = new File([blob], 'supplier-payment-' + ref + '.png', { type: 'image/png' });
				if (navigator.canShare && navigator.canShare({ files: [file] })) {
					navigator.share({ files: [file], title: 'Supplier Payment', text: 'Supplier payment ' + ref }).catch(function () {
						downloadReceipt(blob, ref);
					});
				} else {
					downloadReceipt(blob, ref);
				}
			}, 'image/png');
		});
	}

	function downloadReceipt(blob, ref) {
		var url = URL.createObjectURL(blob);
		var a = document.createElement('a');
		a.href = url;
		a.download = 'supplier-payment-' + ref + '.png';
		document.body.appendChild(a);
		a.click();
		document.body.removeChild(a);
		URL.revokeObjectURL(url);
	}
</script>
</body>
</html>
