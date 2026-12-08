<?php
    $site_name = isset($site->site_name) ? $site->site_name : 'Business';
    $customer_name = isset($customer->fullname) ? $customer->fullname : '';

    // Receipt language (?lang=english|french|arabic).
    $receipt_lang = $this->session->userdata('site_lang');
    if (isset($_GET['lang']) && in_array($_GET['lang'], array('english', 'french', 'arabic'))) {
        $receipt_lang = $_GET['lang'];
    }
    if (!in_array($receipt_lang, array('english', 'french', 'arabic'))) {
        $receipt_lang = 'english';
    }
    $this->lang->load('message', $receipt_lang);
    $lang_payment_receipt = $this->lang->line('payment_receipt');
    $lang_receipt_no = $this->lang->line('receipt_no');
    $lang_date = $this->lang->line('date');
    $lang_received_from = $this->lang->line('received_from');
    $lang_payment_method = $this->lang->line('payment_method');
    $lang_received_by = $this->lang->line('received_by');
    $lang_amount_paid = $this->lang->line('amount_paid');
    $lang_account_balance = $this->lang->line('account_balance');
    $lang_outstanding_amount_due = $this->lang->line('outstanding_amount_due');
    $lang_deposit_credit_note = $this->lang->line('deposit_credit_note');
    $lang_note = $this->lang->line('note');
    $lang_thank_you_payment = $this->lang->line('thank_you_payment');
    $lang_print = $this->lang->line('print');
    $lang_share = $this->lang->line('share');
    $lang_close = $this->lang->line('close');
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<title>Payment Receipt — <?php echo $site_name; ?></title>
	<link rel="stylesheet" href="<?=base_url()?>assets/css/tailwind.build.css?v=<?php echo @filemtime(FCPATH.'assets/css/tailwind.build.css'); ?>">
	<script src="<?=base_url()?>assets/js/html2canvas.min.js"></script>
	<style>
		/* 80mm thermal receipt width (80mm ≈ 302px at 96dpi) */
		#receipt { width: 80mm; max-width: 100%; margin-left: auto; margin-right: auto; font-weight: 900; }
		/*
		  80 mm thermal paper prints lighter than the screen: every glyph is
		  dithered, so anything thin or coloured fades to a pale smudge. The whole
		  slip is therefore forced to weight 900 in pure black — that also flattens
		  the grey/amber/green Tailwind colours, which a monochrome head can only
		  dither to grey — and a hair of text-stroke thickens the glyphs so the
		  printer's dots land solid. The ID selector out-weighs the weight and
		  colour utilities the markup carries, so one rule settles the slip.
		*/
		#receipt, #receipt * { font-weight: 900; color: #000; }
		#receipt {
			-webkit-text-stroke: 0.35px #000;
			-webkit-print-color-adjust: exact;
			print-color-adjust: exact;
		}
		#receipt b, #receipt strong, #receipt .font-bold, #receipt .font-black { font-weight: 900; }
		@media print {
			@page { size: 80mm auto; margin: 0; }
			html, body {
				width: 80mm;
				margin: 0 !important;
				padding: 0 !important;
				background: #fff !important;
			}
			body * { visibility: hidden; }
			#receipt, #receipt * { visibility: visible; }
			#receipt {
				position: absolute;
				left: 0;
				top: 0;
				width: 80mm;
				border: none !important;
				border-radius: 0 !important;
				box-shadow: none !important;
				padding: 4mm !important;
				font-weight: 900;
			}
			.no-print { display: none !important; }
		}
	</style>
</head>
<body class="bg-gray-100 text-gray-900">
	<div class="no-print mb-4 flex flex-wrap justify-center gap-2 px-4 pt-4">
		<button type="button" onclick="window.print()" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700"><?php echo $lang_print; ?></button>
		<button type="button" onclick="shareReceipt()" class="rounded-lg bg-green-600 px-4 py-2 text-sm font-medium text-white hover:bg-green-500"><?php echo $lang_share; ?></button>
		<button type="button" onclick="closeReceipt()" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_close; ?></button>
		<form method="get" action="<?=base_url()?>debit/print_receipt" class="flex items-center">
			<input type="hidden" name="id" value="<?php echo $entry->id; ?>" />
			<select name="lang" onchange="this.form.submit()" class="rounded-lg border border-gray-300 bg-white px-2 py-2 text-sm text-gray-700">
				<option value="english" <?php echo $receipt_lang === 'english' ? 'selected' : ''; ?>>English</option>
				<option value="french" <?php echo $receipt_lang === 'french' ? 'selected' : ''; ?>>Français</option>
				<option value="arabic" <?php echo $receipt_lang === 'arabic' ? 'selected' : ''; ?>>العربية</option>
			</select>
		</form>
	</div>

	<div id="receipt" class="relative mx-auto w-full overflow-hidden rounded-2xl border border-gray-200 bg-white p-4 shadow-lg">
		<!-- Watermark -->
		<div class="pointer-events-none absolute inset-0 flex items-start justify-start overflow-hidden">
			<span class="-rotate-45 select-none whitespace-nowrap text-7xl font-black uppercase tracking-widest text-gray-900" style="opacity: 0.05;"><?php echo $site_name; ?></span>
		</div>

		<div class="relative">
			<!-- Header -->
			<div class="border-b border-dashed border-gray-400 pb-3 text-center">
				<?php if (!empty($site->site_logo)) { ?>
				<img src="<?php echo $this->Constant_model->logo_url($site->site_logo); ?>" alt="Logo" class="mx-auto mb-1 h-14 w-14 object-contain" />
				<?php } ?>
				<div class="text-lg font-bold uppercase leading-tight"><?php echo $site_name; ?></div>
				<div class="mt-1 text-[10px] font-semibold uppercase tracking-[0.35em] text-gray-500"><?php echo $lang_payment_receipt; ?></div>
			</div>

			<!-- Meta -->
			<div class="space-y-1 border-b border-dashed border-gray-300 py-3 text-[11px] leading-snug">
				<div class="flex justify-between gap-2"><span class="text-gray-500"><?php echo $lang_receipt_no; ?></span><span class="font-semibold"><?php echo $entry->reference_id; ?></span></div>
				<div class="flex justify-between gap-2"><span class="text-gray-500"><?php echo $lang_date; ?></span><span class="font-semibold"><?php echo date('d M Y, h:i A', strtotime($entry->created_datetime)); ?></span></div>
				<div class="flex justify-between gap-2"><span class="text-gray-500"><?php echo $lang_received_from; ?></span><span class="text-right font-semibold"><?php echo $customer_name; ?></span></div>
				<div class="flex justify-between gap-2"><span class="text-gray-500"><?php echo $lang_payment_method; ?></span><span class="font-semibold"><?php echo $entry->payment_method_name ? $entry->payment_method_name : '—'; ?></span></div>
				<div class="flex justify-between gap-2"><span class="text-gray-500"><?php echo $lang_received_by; ?></span><span class="font-semibold"><?php echo $received_by; ?></span></div>
			</div>

			<!-- Amount Paid -->
			<div class="my-2 border-y border-dashed border-gray-300 py-3">
				<div class="flex items-end justify-between">
					<span class="text-gray-500"><?php echo $lang_amount_paid; ?></span>
					<span class="text-lg font-black"><?php echo $currency; ?> <?php echo number_format((float) $entry->amount, 2); ?></span>
				</div>
			</div>

			<!-- Account Balance -->
			<?php if ($balance != 0) { ?>
			<div class="mt-2 rounded-lg border border-dashed px-2 py-2 <?php echo $balance > 0 ? 'border-amber-400 bg-amber-50' : 'border-green-300 bg-green-50'; ?>">
				<div class="flex items-center justify-between text-[11px] font-bold">
					<span><?php echo $lang_account_balance; ?></span>
					<span class="<?php echo $balance > 0 ? 'text-amber-700' : 'text-green-700'; ?>"><?php echo $currency; ?> <?php echo number_format((float) $balance, 2); ?></span>
				</div>
				<div class="mt-1 text-[10px] font-medium <?php echo $balance > 0 ? 'text-amber-600' : 'text-green-600'; ?>">
					<?php echo $balance > 0 ? $lang_outstanding_amount_due : $lang_deposit_credit_note; ?>
				</div>
			</div>
			<?php } ?>

			<?php if (!empty($entry->note)) { ?>
			<div class="mt-2 flex justify-between gap-2 border-t border-dashed border-gray-300 pt-2 text-[11px]">
				<span class="text-gray-500"><?php echo $lang_note; ?></span>
				<span class="text-right font-semibold"><?php echo $entry->note; ?></span>
			</div>
			<?php } ?>

			<!-- Footer -->
			<div class="mt-2 border-t border-dashed border-gray-300 pt-2 text-center text-[10px] leading-snug text-gray-500">
				<p><?php echo $lang_thank_you_payment; ?></p>
				<p class="mt-1"><img src="<?php echo base_url(); ?>assets/img/logo/favicon.svg" width="11" height="11" alt="<?php echo APP_BRAND; ?>" style="display:inline-block;vertical-align:-1px;margin-right:3px;-webkit-print-color-adjust:exact;print-color-adjust:exact;" /><?php echo APP_BRAND; ?>.ng | 08066620283</p>
			</div>
		</div>
	</div>

	<script>
		function shareReceipt() {
			var el = document.getElementById('receipt');
			html2canvas(el, { scale: 2, backgroundColor: '#ffffff', useCORS: true, logging: false }).then(function (canvas) {
				canvas.toBlob(function (blob) {
					var ref = '<?php echo $entry->reference_id; ?>';
					var file = new File([blob], 'receipt-' + ref + '.png', { type: 'image/png' });
					if (navigator.canShare && navigator.canShare({ files: [file] })) {
						navigator.share({
							files: [file],
							title: 'Payment Receipt',
							text: 'Receipt ' + ref
						}).catch(function () {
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
			a.download = 'receipt-' + ref + '.png';
			document.body.appendChild(a);
			a.click();
			document.body.removeChild(a);
			URL.revokeObjectURL(url);
		}

		function closeReceipt() {
			if (window.history.length > 1) {
				window.history.back();
			} else {
				window.location.href = '<?php echo base_url(); ?>dashboard';
			}
		}
	</script>
</body>
</html>
