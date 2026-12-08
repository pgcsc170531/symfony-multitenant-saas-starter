<?php
    $settingResult 				= $this->db->get_where('site_setting');
    $settingData 				= $settingResult->row();
    $setting_dateformat 		= $settingData->datetime_format;
    $setting_site_logo 			= $settingData->site_logo;

    $orderData 					= $this->Constant_model->getDataOneColumn('suspend', 'id', $sus_id);
    if (count($orderData) == 0) {
        $this->session->set_flashdata('alert_msg', array('success', 'Error', 'Something Wrong!'));
        redirect(base_url().'pos');
        die();
    }

    $ordered_dtm 				= date("$setting_dateformat H:i A", strtotime($orderData[0]->created_datetime));
    $cust_fullname 				= $orderData[0]->fullname;
	$cust_id	 				= $orderData[0]->customer_id;
	
    $cust_mobile 				= '';
    $outlet_id 					= $orderData[0]->outlet_id;
    $subTotal 					= $orderData[0]->subtotal;
    $dis_amt 					= $orderData[0]->discount_total;
    $tax_amt 					= $orderData[0]->tax;
    $grandTotal 				= $orderData[0]->grandtotal;
    $us_id 						= $orderData[0]->created_user_id;
	$bill_number 				= $orderData[0]->ref_number;
    $pay_method_id 				= '';
    $pay_method_name 			= '';
	
    $paid_amt 					= 0;
    $return_change 				= 0;
    $cheque_numb 				= '';
    $dis_percentage 			= '';
	$des_text					= $orderData[0]->des_text;

   
   
    $outlet_contact 			= '';
    $card_numb 					= '';

    $addi_card_numb 			= '';
 
    $receipt_header	 			= '';
	$receipt_footer 			= '';
	$staff_name = '';
	$outlet_name 				= '';
    
	$staffData = $this->Constant_model->getDataOneColumn('users', 'id', $us_id);
    $staff_name = count($staffData) > 0 ? $staffData[0]->fullname : '';

	$outletData = $this->Constant_model->getDataOneColumn('outlets', 'id', $outlet_id);

    $outlet_name = $outletData[0]->name;
	$outlet_address = $outletData[0]->address;

	$custData = $this->Constant_model->getDataOneColumn('customers', 'id', $cust_id);
    $customer_name = count($custData) > 0 ? $custData[0]->fullname : $orderData[0]->fullname;

    
    //if ( ($pay_method_id == '6') || ($pay_method_id == '7') ) {
    //if (($pay_method_id == '6')) {
      //  $unpaid_amt = $paid_amt - $grandTotal;
   // }
   
   
    $unpaid_amt 		= 0;
    $total_paid_amt 	= 0;
    
    $orderPaymentResult	= $this->db->query("SELECT * FROM order_payments WHERE order_id = '0' ");
    $orderPaymentData 	= $orderPaymentResult->result();
    for($opd = 0; $opd < count($orderPaymentData); $opd++) {
	    $total_paid_amt	+= $orderPaymentData[$opd]->payment_amount;
    }
    unset($orderPaymentData);
    unset($orderPaymentResult);
    
	
    $unpaid_amt 		= $total_paid_amt - $grandTotal;

    $cust_mobile    = count($custData) > 0 ? $custData[0]->mobile : $orderData[0]->mobile;

    // Outlet header/footer live on the outlet row (the hold row keeps no copy of them).
    $outlet_contact = count($outletData) > 0 ? $outletData[0]->contact_number : '';
    $receipt_footer = count($outletData) > 0 ? $outletData[0]->receipt_footer : '';

    // Receipt language (?lang=english|french|arabic) — reload the pack and re-assign labels
    // so the hold bill prints in the same language as the invoice receipt.
    $receipt_lang = $this->session->userdata('site_lang');
    if (isset($_GET['lang']) && in_array($_GET['lang'], array('english', 'french', 'arabic'))) {
        $receipt_lang = $_GET['lang'];
    }
    if (!in_array($receipt_lang, array('english', 'french', 'arabic'))) {
        $receipt_lang = 'english';
    }
    $this->lang->load('message', $receipt_lang);
    $lang_address = $this->lang->line('address');
    $lang_telephone = $this->lang->line('telephone');
    $lang_order_bill = $this->lang->line('order_bill');
    $lang_bill_number = $this->lang->line('bill_number');
    $lang_date = $this->lang->line('date');
    $lang_customer_name = $this->lang->line('customer_name');
    $lang_mobile = $this->lang->line('mobile');
    $lang_sales_person = $this->lang->line('sales_person');
    $lang_products = $this->lang->line('products');
    $lang_qty = $this->lang->line('qty');
    $lang_per_item = $this->lang->line('per_item');
    $lang_total = $this->lang->line('total');
    $lang_total_items = $this->lang->line('total_items');
    $lang_discount = $this->lang->line('discount');
    $lang_sub_total = $this->lang->line('sub_total');
    $lang_tax = $this->lang->line('tax');
    $lang_grand_total = $this->lang->line('grand_total');
    $lang_paid_amt = $this->lang->line('paid_amt');
    $lang_return_change = $this->lang->line('return_change');
    $lang_amount_to_pay = $this->lang->line('amount_to_pay');
    $lang_description = $this->lang->line('description');
    $lang_print_small_receipt = $this->lang->line('print_small_receipt');
    $lang_back_to_pos = $this->lang->line('back_to_pos');
    $lang_share = $this->lang->line('share');
	
?>
<!doctype html>
<html>
	<head>
		<meta charset="utf-8" />
		<meta name="viewport" content="width=device-width, initial-scale=1" />
		<title>Bill No : <?php echo $bill_number; ?></title>
		<link rel="stylesheet" href="<?=base_url()?>assets/css/tailwind.build.css?v=<?php echo @filemtime(FCPATH.'assets/css/tailwind.build.css'); ?>">
		<script src="<?=base_url()?>assets/js/html2canvas.min.js"></script>
		<style>
			#receipt { width: 80mm; max-width: 100%; margin-left: auto; margin-right: auto; font-weight: 700; }
			/*
			  80 mm thermal paper prints lighter than the screen: every glyph is
			  dithered, so anything thin or coloured fades to a pale smudge. The whole
			  slip follows the same weight as print_invoice.php in pure black. The ID
			  selector out-weighs the weight and colour utilities the markup carries.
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
		<button type="button" onclick="window.print()" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700"><?php echo $lang_print_small_receipt; ?></button>
		<button type="button" onclick="shareReceipt()" class="rounded-lg bg-green-600 px-4 py-2 text-sm font-medium text-white hover:bg-green-500"><?php echo $lang_share; ?></button>
		<a href="<?=base_url()?>pos" class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-medium text-white hover:bg-blue-600"><?php echo $lang_back_to_pos; ?></a>
		<form method="get" action="<?=base_url()?>pos/view_hold" class="flex items-center">
			<input type="hidden" name="id" value="<?php echo $sus_id; ?>" />
			<select name="lang" onchange="this.form.submit()" class="rounded-lg border border-gray-300 bg-white px-2 py-2 text-sm text-gray-700">
				<option value="english" <?php echo $receipt_lang === 'english' ? 'selected' : ''; ?>>English</option>
				<option value="french" <?php echo $receipt_lang === 'french' ? 'selected' : ''; ?>>Français</option>
				<option value="arabic" <?php echo $receipt_lang === 'arabic' ? 'selected' : ''; ?>>العربية</option>
			</select>
		</form>
	</div>

	<div id="receipt" class="relative mx-auto w-full overflow-hidden rounded-2xl border border-gray-200 bg-white p-4 shadow-lg">
		<div class="relative">
			<!-- Header -->
			<div class="border-x border-t border-black">
				<div class="flex items-center justify-center gap-2 border-b border-black px-2 py-2">
					<img src="<?php echo $this->Constant_model->logo_url($setting_site_logo); ?>" alt="Logo" class="h-14 w-14 object-contain" />
					<h2 class="text-[14px] font-black leading-tight"><?php echo $outlet_name; ?></h2>
				</div>
				<div class="px-2 py-1 text-[10px] leading-snug">
					<div class="text-center"><?php echo $outlet_address; ?></div>
					<div class="text-center"><?php echo $outlet_contact; ?></div>
					<div class="text-left"><?php echo $lang_bill_number; ?> : <?php echo $bill_number; ?></div>
					<div class="text-left"><?php echo $lang_date; ?> : <?php echo $ordered_dtm; ?></div>
					<div class="text-left"><?php echo $lang_customer_name; ?> : <?php echo $customer_name; ?></div>
					<div class="text-left"><?php echo $lang_mobile; ?> : <?php echo empty($cust_mobile) ? '-' : $cust_mobile; ?></div>
					<div class="text-left"><?php echo $lang_sales_person; ?> : <?php echo $staff_name; ?></div>
				</div>
			</div>

			<!--
			  Document title — the twin of the PAYMENT RECEIPT banner on print_invoice.php:
			  this slip is a HELD BILL, not a sale, so it says ORDER BILL and carries the
			  bill number instead of a sale id.
			-->
			<div class="border-x border-black">
				<div class="border-y border-dashed border-black px-2 py-1 text-center text-[11px] font-black uppercase tracking-[0.25em]"><?php echo $lang_order_bill; ?></div>
			</div>

			<!-- Items -->
			<!--
			  table-layout:fixed + explicit colgroup: the five columns always appear.
			  Without it a long product name widened the table past the 80mm paper and
			  pushed Qty / price / total out of view. Long names now wrap inside the
			  product cell (overflow-wrap:anywhere copes with unbroken strings/codes).
			-->
			<table class="w-full border-collapse border border-black text-[10px]" style="table-layout:fixed;">
				<colgroup>
					<col style="width:8%;" />
					<col style="width:44%;" />
					<col style="width:12%;" />
					<col style="width:18%;" />
					<col style="width:18%;" />
				</colgroup>
				<thead>
					<tr class="uppercase">
						<th class="border border-black px-1 py-1 text-center">#</th>
						<th class="border border-black px-1 py-1 text-left"><?php echo $lang_products; ?></th>
						<th class="border border-black px-1 py-1 text-center"><?php echo $lang_qty; ?></th>
						<th class="border border-black px-1 py-1 text-center"><?php echo $lang_per_item; ?></th>
						<th class="border border-black px-1 py-1 text-right"><?php echo $lang_total; ?></th>
					</tr>
				</thead>
				<tbody>
		<?php
            $total_item_amt = 0;
            $total_item_qty = 0;

            // Product category labels (same lookup as the invoice receipt).
            $catNameMap = array();
            $catNameResult = $this->db->query("SELECT code, category_name FROM product_cat");
            foreach ($catNameResult->result() as $c) {
                $catNameMap[$c->code] = $c->category_name;
            }
            unset($catNameResult);

            $orderItemResult = $this->db->query("SELECT * FROM suspend_items WHERE suspend_id = '$sus_id' ORDER BY id ");
            $orderItemData = $orderItemResult->result();
            for ($i = 0; $i < count($orderItemData); ++$i) {
                $name = $orderItemData[$i]->product_name;
                $pcode = $orderItemData[$i]->product_code;
                $item_cat = isset($catNameMap[$pcode]) ? $catNameMap[$pcode] : '';
                $qty = $orderItemData[$i]->qty;
                $price = $orderItemData[$i]->product_price;

                $each_row_price = $qty * $price;
                $total_item_amt += $each_row_price; ?>
					<tr>
						<td class="border border-black px-1 py-1 text-center" style="word-break:break-word;"><?php echo $i + 1; ?></td>
						<td class="border border-black px-1 py-1 text-left" style="word-break:break-word; overflow-wrap:anywhere; white-space:normal;">
							<?php echo $name; ?>
							<?php if (!empty($item_cat)) { ?><br /><span class="text-[9px] text-gray-600"><?php echo $item_cat; ?></span><?php } ?>
						</td>
						<td class="border border-black px-1 py-1 text-center" style="word-break:break-word;"><?php echo qty_to_fraction($qty); ?></td>
						<td class="border border-black px-1 py-1 text-center" style="word-break:break-word;"><?php echo number_format($price, 0); ?></td>
						<td class="border border-black px-1 py-1 text-right font-bold" style="word-break:break-word;"><?php echo number_format($each_row_price, 0); ?></td>
					</tr>
		<?php
                $total_item_qty += $qty;
            }
            unset($orderItemResult);
            unset($orderItemData);
        ?>
				</tbody>
			</table>

			<!-- Totals -->
			<table class="w-full border-collapse border-x border-b border-black text-[10px]">
				<tbody>
					<tr>
						<td class="px-1 py-1 text-left"><?php echo $lang_total_items; ?></td>
						<td class="border-r border-black px-1 py-1 text-right font-bold"><?php echo qty_to_fraction($total_item_qty); ?></td>
						<td class="px-1 py-1 text-left"><?php echo $lang_total; ?></td>
						<td class="px-1 py-1 text-right font-bold"><?php echo number_format($total_item_amt, 0); ?></td>
					</tr>
					<?php if ($dis_amt > 0) { ?>
					<tr>
						<td class="px-1 py-1"></td>
						<td class="border-r border-black px-1 py-1"></td>
						<td class="px-1 py-1 text-left"><?php echo $lang_discount; ?><?php if (!empty($dis_percentage)) { echo ' ('.$dis_percentage.')'; } ?></td>
						<td class="px-1 py-1 text-right font-bold">-<?php echo number_format($dis_amt, 0); ?></td>
					</tr>
					<?php } ?>
					<tr>
						<td class="px-1 py-1">&nbsp;</td>
						<td class="border-r border-black px-1 py-1">&nbsp;</td>
						<td class="px-1 py-1 text-left"><?php echo $lang_sub_total; ?></td>
						<td class="px-1 py-1 text-right font-bold"><?php echo number_format($subTotal, 0); ?></td>
					</tr>
					<tr>
						<td class="px-1 py-1">&nbsp;</td>
						<td class="border-r border-black px-1 py-1">&nbsp;</td>
						<td class="px-1 py-1 text-left"><?php echo $lang_tax; ?></td>
						<td class="px-1 py-1 text-right font-bold"><?php echo number_format($tax_amt, 2); ?></td>
					</tr>
					<tr>
						<td colspan="2" class="border-t border-black px-1 py-1 text-left font-bold"><?php echo $lang_grand_total; ?></td>
						<td colspan="2" class="border-t border-black px-1 py-1 text-right font-bold"><?php echo number_format($grandTotal, 2); ?></td>
					</tr>
					<tr>
						<td colspan="2" class="px-1 py-1 text-left font-bold"><?php echo $lang_paid_amt; ?></td>
						<td colspan="2" class="px-1 py-1 text-right font-bold"><?php echo number_format($total_paid_amt, 2); ?></td>
					</tr>
					<?php if ($return_change > 0) { ?>
					<tr>
						<td colspan="2" class="px-1 py-1 text-left font-bold"><?php echo $lang_return_change; ?></td>
						<td colspan="2" class="px-1 py-1 text-right font-bold"><?php echo number_format($return_change, 2); ?></td>
					</tr>
					<?php } ?>
					<?php if ($unpaid_amt < 0) { ?>
					<tr>
						<td colspan="2" class="px-1 py-1 text-left font-bold"><?php echo $lang_amount_to_pay; ?></td>
						<td colspan="2" class="px-1 py-1 text-right font-bold"><?php echo number_format(abs($unpaid_amt), 2); ?></td>
					</tr>
					<?php } ?>
					<?php if (!empty($des_text)) { ?>
					<tr>
						<td colspan="4" class="border-t border-black px-1 py-1 text-left font-bold"><?php echo $lang_description; ?></td>
					</tr>
					<tr>
						<td colspan="4" class="px-1 py-1 text-left"><?php echo nl2br(htmlspecialchars($des_text)); ?></td>
					</tr>
					<?php } ?>
				</tbody>
			</table>

			<!-- Footer -->
			<div class="border-t border-black px-1 py-1 text-center text-[10px]"><?php echo $receipt_footer; ?></div>
			<div class="border-t border-black px-1 py-2 text-center text-[10px]"><img src="<?php echo base_url(); ?>assets/img/logo/favicon.svg" width="12" height="12" alt="<?php echo APP_BRAND; ?>" style="display:inline-block;vertical-align:-1px;margin-right:3px;-webkit-print-color-adjust:exact;print-color-adjust:exact;" /><?php echo APP_BRAND; ?>.ng | 08066620283</div>
		</div>
	</div>

<script>
	window.addEventListener('load', function () {
		window.print();
	});
	//window.onafterprint = function () {
	//	window.location.href = "<?=base_url()?>pos";
	//};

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
				var ref = '<?php echo $bill_number; ?>';
				var file = new File([blob], 'hold-bill-' + ref + '.png', { type: 'image/png' });
				if (navigator.canShare && navigator.canShare({ files: [file] })) {
					navigator.share({ files: [file], title: 'Hold Bill', text: 'Hold Bill #' + ref }).catch(function () {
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
		a.download = 'hold-bill-' + ref + '.png';
		document.body.appendChild(a);
		a.click();
		document.body.removeChild(a);
		URL.revokeObjectURL(url);
	}
</script>
</body>
</html>
