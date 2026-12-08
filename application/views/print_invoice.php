<?php
    $settingResult 				= $this->db->get_where('site_setting');
    $settingData 				= $settingResult->row();
    $setting_dateformat 		= $settingData->datetime_format;
    $setting_site_logo 			= $settingData->site_logo;

    $orderData 					= $this->Constant_model->getDataOneColumn('orders', 'id', $order_id);
    if (count($orderData) == 0) {
        $this->session->set_flashdata('alert_msg', array('success', 'Error', 'Something Wrong!'));
        redirect(base_url().'pos');
        die();
    }

    $ordered_dtm 				= date("$setting_dateformat H:i A", strtotime($orderData[0]->ordered_datetime));
    $cust_fullname 				= $orderData[0]->customer_name;
	$cust_id	 				= $orderData[0]->customer_id;
	
    $cust_mobile 				= $orderData[0]->customer_mobile;
    $outlet_id 					= $orderData[0]->outlet_id;
    $subTotal 					= $orderData[0]->subtotal;
    $dis_amt 					= $orderData[0]->discount_total;
    $tax_amt 					= $orderData[0]->tax;
    $grandTotal 				= $orderData[0]->grandtotal;
    $us_id 						= $orderData[0]->created_user_id;
    $pay_method_id 				= $orderData[0]->payment_method;
    $pay_method_name 			= $orderData[0]->payment_method_name;
    $paid_amt 					= $orderData[0]->paid_amt;
    $return_change 				= $orderData[0]->return_change;
    $cheque_numb 				= $orderData[0]->cheque_number;
    $dis_percentage 			= $orderData[0]->discount_percentage;

    $outlet_name 				= $orderData[0]->outlet_name;
    $outlet_address 			= $orderData[0]->outlet_address;
    $outlet_contact 			= $orderData[0]->outlet_contact;
    $card_numb 					= $orderData[0]->gift_card;

    $addi_card_numb 			= $orderData[0]->card_number;

    $receipt_header	 			= '';
	$receipt_footer 			= $orderData[0]->outlet_receipt_footer;
	$staff_name = '';
    $staffData = $this->Constant_model->getDataOneColumn('users', 'id', $us_id);

    $staff_name = $staffData[0]->fullname;
    
    //if ( ($pay_method_id == '6') || ($pay_method_id == '7') ) {
    //if (($pay_method_id == '6')) {
      //  $unpaid_amt = $paid_amt - $grandTotal;
   // }
   
   
    // Was this sale edited? If so, the last audit row tells us HOW the difference
    // was settled, so the re-issued receipt can state it explicitly.
    $edit_settle_mode = '';
    $edit_diff = 0.0;

    if ($this->db->table_exists('sale_edits')) {
        $editSetResult = $this->db->query("SELECT * FROM sale_edits WHERE order_id = '$order_id' ORDER BY id DESC LIMIT 1");
        if ($editSetResult && $editSetResult->num_rows() > 0) {
            $editSetRow = $editSetResult->row();
            $edit_diff = round((float) $editSetRow->new_grandtotal - (float) $editSetRow->old_grandtotal, 2);
            if (isset($editSetRow->settle_mode) && $editSetRow->settle_mode !== null && $editSetRow->settle_mode !== '') {
                $edit_settle_mode = (string) $editSetRow->settle_mode;
            } else {
                // Fall back to the free-text note (rows written before the settle_mode column existed).
                $note_txt = strtolower((string) $editSetRow->note);
                if (strpos($note_txt, 'refunded') !== false) {
                    $edit_settle_mode = 'refund';
                } elseif (strpos($note_txt, 'credit') !== false) {
                    $edit_settle_mode = 'credit';
                } elseif (strpos($note_txt, 'collected') !== false) {
                    $edit_settle_mode = 'collect';
                } elseif (strpos($note_txt, 'balance') !== false) {
                    $edit_settle_mode = 'account';
                }
            }
            unset($editSetRow);
        }
        unset($editSetResult);
    }

    $unpaid_amt 		= 0;
    $total_paid_amt 	= 0;
    
    $orderPaymentResult	= $this->db->query("SELECT * FROM order_payments WHERE order_id = '$order_id' ");
    $orderPaymentData 	= $orderPaymentResult->result();
    for($opd = 0; $opd < count($orderPaymentData); $opd++) {
	    $total_paid_amt	+= $orderPaymentData[$opd]->payment_amount;
    }
    unset($orderPaymentData);
    unset($orderPaymentResult);

    // A cash refund reduces the money kept for this sale, but the order_payments rows
    // still hold what was originally received — so we show both, plus the net.
    $refund_amt = 0;
    if ($edit_settle_mode === 'refund' && $edit_diff < 0) {
        $refund_amt = abs($edit_diff);
    }
    $net_paid_amt = round($total_paid_amt - $refund_amt, 2);

    $unpaid_amt 		= $net_paid_amt - $grandTotal;

    // What is still payable on THIS sale (drives the "Amount to pay" line).
    $sale_balance = round((float) $grandTotal - $net_paid_amt, 2);
	
    // The outstanding THIS receipt must show. It is the figure recorded when the sale
    // was made (`orders.current_balance`), so a reprint of an old receipt always shows
    // the balance as of that sale — credit or debit — and never today's balance.
    // Sales made before that figure was stored fall back to the balance as it stood at
    // the moment of the sale; both come from the one ledger rule.
    $stored_balance = isset($orderData[0]->current_balance) ? trim((string) $orderData[0]->current_balance) : '';

    if ($stored_balance !== '') {
        $totalUnpaid_amt = (float) $stored_balance;
    } else {
        $parts = $this->Constant_model->customer_balance_parts($cust_id, $orderData[0]->ordered_datetime);
        $totalUnpaid_amt = (float) $parts['balance'];
    }

    $currency = $this->Constant_model->currency_symbol(isset($settingData->currency) ? $settingData->currency : '');

    // Receipt language (?lang=english|french|arabic) — reload pack and re-assign labels.
    $receipt_lang = $this->session->userdata('site_lang');
    if (isset($_GET['lang']) && in_array($_GET['lang'], array('english', 'french', 'arabic'))) {
        $receipt_lang = $_GET['lang'];
    }
    if (!in_array($receipt_lang, array('english', 'french', 'arabic'))) {
        $receipt_lang = 'english';
    }
    $this->lang->load('message', $receipt_lang);
    $lang_address = $this->lang->line('address');
    $lang_tel = $this->lang->line('telephone');
    $lang_sale_id = $this->lang->line('sale_id');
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
    $lang_unpaid_amount = $this->lang->line('unpaid_amount');
    $lang_paid_by = $this->lang->line('paid_by');
    $lang_payment_receipt = $this->lang->line('payment_receipt');
    $lang_sale_invoice = $this->lang->line('sale_invoice');
    $lang_share = $this->lang->line('share');
    $lang_thank_you = $this->lang->line('thank_you');
    $lang_print_small_receipt = $this->lang->line('print_small_receipt');
    $lang_back_to_pos = $this->lang->line('back_to_pos');
    $lang_print_a4 = $this->lang->line('print_a4');
    $lang_outstanding_balance = $this->lang->line('outstanding_balance');
    $lang_account_balance = $this->lang->line('account_balance');
    $lang_outstanding_amount_due = $this->lang->line('outstanding_amount_due');
    $lang_deposit_credit_note = $this->lang->line('deposit_credit_note');
    $lang_sale_adjusted_note = $this->lang->line('sale_adjusted_note');
    $lang_difference_collected = $this->lang->line('difference_collected');
    $lang_credited_to_account = $this->lang->line('credited_to_account');
    $lang_refunded_to_customer = $this->lang->line('refunded_to_customer');
    $lang_added_to_account = $this->lang->line('added_to_account');
    $lang_amount_to_pay = $this->lang->line('amount_to_pay');
    $lang_net_paid = $this->lang->line('net_paid');

    // Debit (payment method 6) is a credit sale — nothing has been received yet — so
    // the printed document is a SALE INVOICE. Every other method means money was taken
    // (cash, transfer, card, gift card), so the document is a PAYMENT RECEIPT.
    $doc_title = ((string) $pay_method_id === '6') ? $lang_sale_invoice : $lang_payment_receipt;
?>
<!doctype html>
<html>
	<head>
		<meta charset="utf-8" />
		<meta name="viewport" content="width=device-width, initial-scale=1" />
		<title>Sale No : <?php echo $order_id; ?></title>
		<link rel="stylesheet" href="<?=base_url()?>assets/css/tailwind.build.css?v=<?php echo @filemtime(FCPATH.'assets/css/tailwind.build.css'); ?>">
		<script src="<?=base_url()?>assets/js/html2canvas.min.js"></script>
		<style>
			#receipt { width: 90mm; max-width: 100%; margin-left: auto; margin-right: auto; font-weight: 700; }
			/*
			  90 mm thermal paper prints lighter than the screen, so the whole slip is
			  forced to bold in pure black — that also flattens the grey/amber/green
			  Tailwind colours, which a monochrome head can only dither to grey. No
			  text-stroke: the extra hairline bled the glyphs together and read as a
			  shadow. The ID selector out-weighs the weight and colour utilities the
			  markup carries, so one rule settles the slip.
			*/
			#receipt, #receipt * { font-weight: 700; color: #000; }
			#receipt {
				-webkit-print-color-adjust: exact;
				print-color-adjust: exact;
			}
			#receipt b, #receipt strong, #receipt .font-bold, #receipt .font-black { font-weight: 700; }
			@media print {
				@page { size: 90mm auto; margin: 0; }
				html, body { width: 90mm; margin: 0 !important; padding: 0 !important; background: #fff !important; }
				body * { visibility: hidden; }
				#receipt, #receipt * { visibility: visible; }
				#receipt { position: absolute; left: 0; top: 0; width: 90mm; border: none !important; border-radius: 0 !important; box-shadow: none !important; padding: 4mm !important; font-size: 10px; font-weight: 700; text-transform: uppercase; }
				.no-print { display: none !important; }
			}
		</style>
	</head>

<body class="bg-gray-100 text-gray-900">
	<div class="no-print mb-4 flex flex-wrap justify-center gap-2 px-4 pt-4">
		<button type="button" onclick="printReceipt()" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700"><?php echo $lang_print_small_receipt; ?></button>
		<button type="button" onclick="shareReceipt()" class="rounded-lg bg-green-600 px-4 py-2 text-sm font-medium text-white hover:bg-green-500"><?php echo $lang_share; ?></button>
		<a href="<?=base_url()?>pos" class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-medium text-white hover:bg-blue-600"><?php echo $lang_back_to_pos; ?></a>
		<?php if ($this->session->userdata('user_role') == '1') { ?>
		<a href="<?=base_url()?>pos/edit_sale?id=<?php echo $order_id; ?>" class="rounded-lg bg-amber-500 px-4 py-2 text-sm font-medium text-white hover:bg-amber-600"><?php echo $this->lang->line('edit'); ?> <?php echo $this->lang->line('sale_id'); ?></a>
		<?php } ?>
		<a href="<?=base_url()?>pos/view_invoice_a4?id=<?php echo $order_id; ?>" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $lang_print_a4; ?></a>
		<form method="get" action="<?=base_url()?>pos/view_invoice" class="flex items-center">
			<input type="hidden" name="id" value="<?php echo $order_id; ?>" />
			<select name="lang" onchange="this.form.submit()" class="rounded-lg border border-gray-300 bg-white px-2 py-2 text-sm text-gray-700">
				<option value="english" <?php echo $receipt_lang === 'english' ? 'selected' : ''; ?>>English</option>
				<option value="french" <?php echo $receipt_lang === 'french' ? 'selected' : ''; ?>>Français</option>
				<option value="arabic" <?php echo $receipt_lang === 'arabic' ? 'selected' : ''; ?>>العربية</option>
			</select>
		</form>
	</div>

	<div id="receipt" class="relative mx-auto w-full overflow-hidden rounded-2xl border border-gray-200 bg-white p-4 shadow-lg">
		<div class="relative">
			<!-- Header (layout kept identical to the legacy root receipt) -->
			<div class="border-x border-t border-black">
				<div class="flex items-center justify-center gap-2 border-b border-black px-2 py-2">
					
					<?php if (!empty($setting_site_logo)) { ?><img src="<?php echo $this->Constant_model->logo_url($setting_site_logo); ?>" alt="Logo" style="height:44px;width:44px;object-fit:contain;-webkit-print-color-adjust:exact;print-color-adjust:exact;" /><?php } ?><h2 class="text-[14px] font-black leading-tight"><?php echo $outlet_name; ?></h2>
				</div>
				<div class="px-2 py-1 text-[10px] leading-snug">
					<div class="text-center"><?php echo $outlet_address; ?></div>
					<div class="text-center"><?php echo $outlet_contact; ?></div>
					<div class="flex items-baseline justify-between gap-1">
						<span class="whitespace-nowrap"><?php echo $lang_sale_id; ?> : <?php echo $order_id; ?></span>
						<span class="text-right"><?php echo $lang_date; ?> : <?php echo $ordered_dtm; ?></span>
					</div>
					<div class="text-left"><?php echo $lang_customer_name; ?> : <?php echo $cust_fullname; ?></div>
					<div class="text-left"><?php echo $lang_mobile; ?> : <?php echo empty($cust_mobile) ? '-' : $cust_mobile; ?></div>
					<div class="text-left"><?php echo $lang_sales_person; ?> : <?php echo $staff_name; ?></div>
				</div>
			</div>

			<!--
			  Document title. The difference is not cosmetic: a sale paid by cash /
			  transfer / card prints as a PAYMENT RECEIPT, a debit (credit) sale prints
			  as a SALE INVOICE, and a bill still being held prints as an ORDER BILL
			  (see print_hold.php). One slip layout, three documents.
			-->
			<div class="border-x border-black">
				<div class="border-y border-dashed border-black px-2 py-1 text-center text-[11px] font-black uppercase tracking-[0.25em]"><?php echo $doc_title; ?></div>
			</div>

			<!-- Items (grouped by product code, same as the legacy receipt) -->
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

            $catNameMap = array();
            $catNameResult = $this->db->query("SELECT code, category_name FROM product_cat");
            foreach ($catNameResult->result() as $c) {
                $catNameMap[$c->code] = $c->category_name;
            }
            unset($catNameResult);

            $orderItemResult = $this->db->query("SELECT * FROM order_items WHERE order_id = '$order_id' ORDER BY product_code ");
            $orderItemData = $orderItemResult->result();

            $groupedItems = array();
            foreach ($orderItemData as $item) {
                $pcode = $item->product_code;
                if (isset($groupedItems[$pcode])) {
                    $groupedItems[$pcode]['qty'] += $item->qty;
                } else {
                    $groupedItems[$pcode] = array(
                        'product_name' => $item->product_name,
                        'category' => isset($catNameMap[$pcode]) ? $catNameMap[$pcode] : '',
                        'qty' => $item->qty,
                        'price' => $item->price
                    );
                }
            }

            $item_counter = 1;
            foreach ($groupedItems as $pcode => $item) {
                $each_row_price = $item['qty'] * $item['price'];
                $total_item_amt += $each_row_price; ?>
					<tr>
						<td class="border border-black px-1 py-1 text-center" style="word-break:break-word;"><?php echo $item_counter; ?></td>
						<td class="border border-black px-1 py-1 text-left" style="word-break:break-word; overflow-wrap:anywhere; white-space:normal;">
							<?php echo $item['product_name']; ?>
							
						</td>
						<td class="border border-black px-1 py-1 text-center" style="word-break:break-word;"><?php echo qty_to_fraction($item['qty']); ?></td>
						<td class="border border-black px-1 py-1 text-center" style="word-break:break-word;"><?php echo number_format($item['price'], 0); ?></td>
						<td class="border border-black px-1 py-1 text-right font-bold" style="word-break:break-word;"><?php echo number_format($each_row_price, 0); ?></td>
					</tr>
		<?php
                $total_item_qty += $item['qty'];
                $item_counter++;
            }
            unset($orderItemResult);
            unset($orderItemData);
            unset($groupedItems);
        ?>
				</tbody>
			</table>

			<!-- Totals (4-column layout identical to the legacy receipt) -->
			<table class="w-full border-collapse border-x border-b border-black text-[10px]">
				<tbody>
					<tr>
						<td class="px-1 py-1 text-left"><?php echo $lang_total_items; ?></td>
						<td class="border-r border-black px-1 py-1 text-right font-bold"><?php echo qty_to_fraction($total_item_qty); ?></td>
						<td class="px-1 py-1 text-left"><?php echo $lang_total; ?></td>
						<td class="px-1 py-1 text-right font-bold"><?php echo number_format($total_item_amt, 2); ?></td>
					</tr>
					<?php if ($dis_amt > 0) { ?>
					<tr>
						<td class="px-1 py-1"></td>
						<td class="border-r border-black px-1 py-1"></td>
						<td class="px-1 py-1 text-left"><?php echo $lang_discount; ?><?php if (!empty($dis_percentage)) { echo ' ('.$dis_percentage.')'; } ?></td>
						<td class="px-1 py-1 text-right font-bold">-<?php echo number_format($dis_amt, 2); ?></td>
					</tr>
					<?php } ?>
					<tr>
						<td class="px-1 py-1">&nbsp;</td>
						<td class="border-r border-black px-1 py-1">&nbsp;</td>
						<td class="px-1 py-1 text-left"><?php echo $lang_sub_total; ?></td>
						<td class="px-1 py-1 text-right font-bold"><?php echo number_format($subTotal, 2); ?></td>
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
					<?php if ($refund_amt > 0) { ?>
					<tr>
						<td colspan="2" class="px-1 py-1 text-left font-bold"><?php echo $lang_refunded_to_customer; ?></td>
						<td colspan="2" class="px-1 py-1 text-right font-bold">-<?php echo number_format($refund_amt, 2); ?></td>
					</tr>
					<tr>
						<td colspan="2" class="border-t border-black px-1 py-1 text-left font-bold"><?php echo $lang_net_paid; ?></td>
						<td colspan="2" class="border-t border-black px-1 py-1 text-right font-bold"><?php echo number_format($net_paid_amt, 2); ?></td>
					</tr>
					<?php } ?>
					<?php if ($return_change > 0) { ?>
					<tr>
						<td colspan="2" class="px-1 py-1 text-left font-bold"><?php echo $lang_return_change; ?></td>
						<td colspan="2" class="px-1 py-1 text-right font-bold"><?php echo number_format($return_change, 2); ?></td>
					</tr>
					<?php } ?>
					<?php if ($sale_balance > 0) { ?>
					<tr>
						<td colspan="2" class="px-1 py-1 text-left font-bold"><?php echo $lang_unpaid_amount; ?></td>
						<!--
						  What is still owed on THIS sale, as a positive figure. `$unpaid_amt`
						  is paid − total, so an unpaid credit sale printed "Unpaid Amount
						  -1,500.00" — a negative debt, which reads as the shop owing the
						  customer. The customer-facing figure is total − paid.
						-->
						<td colspan="2" class="px-1 py-1 text-right font-bold"><?php echo number_format($sale_balance, 2); ?></td>
					</tr>
					<?php } ?>
					<?php
						$ordPayResult = $this->db->query("SELECT * FROM order_payments WHERE order_id = '$order_id' ORDER BY id ");
						$ordPayData = $ordPayResult->result();
						for ($op = 0; $op < count($ordPayData); $op++) {
							$ordPay_key = $ordPayData[$op]->payment_method_id;
							$ordPay_name = $ordPayData[$op]->payment_method_name;
							$ordPay_amt = $ordPayData[$op]->payment_amount;
							$ordPay_number = $ordPayData[$op]->number;
							$ordPay_date = date("$setting_dateformat", strtotime($ordPayData[$op]->created_datetime));

							if ((float) $ordPay_amt <= 0) {
								continue;
							}

							$display_card_numb = "";
							if (($ordPay_key == "3") || ($ordPay_key == "4")) {
								$display_card_numb = "Card Number : $ordPay_number";
							} elseif ($ordPay_key == "5") {
								$display_card_numb = "Cheque Number : $ordPay_number";
							} elseif ($ordPay_key == "7") {
								$display_card_numb = "Gift Card Number : $ordPay_number";
							}
					?>
					<tr>
						<td colspan="3" class="border-t border-black px-1 py-1 text-left font-bold"><?php echo $lang_paid_by; ?> : <?php echo $ordPay_name; ?> [<?php echo $ordPay_date; ?>]<?php if (strlen($display_card_numb) > 0) { echo ' ['.$display_card_numb.']'; } ?></td>
						<td class="border-t border-black px-1 py-1 text-right font-bold"><?php echo number_format($ordPay_amt, 2); ?></td>
					</tr>
					<?php
							unset($ordPay_date);
							unset($ordPay_number);
							unset($ordPay_amt);
							unset($ordPay_name);
							unset($ordPay_key);
						}
						unset($ordPayData);
						unset($ordPayResult);
					?>
				</tbody>
			</table>

			<!-- Sale edit / settlement notice — tells the cashier and the customer exactly what happened -->
			<?php
				$settle_label = '';
				$settle_amount = 0;
				$settle_caption = '';
				if ($edit_settle_mode === 'collect' && $edit_diff > 0) {
					$settle_label = $lang_difference_collected;
					$settle_amount = $edit_diff;
				} elseif ($edit_settle_mode === 'credit' && $edit_diff < 0) {
					$settle_label = $lang_credited_to_account;
					$settle_amount = abs($edit_diff);
				} elseif ($edit_settle_mode === 'refund' && $edit_diff < 0) {
					$settle_label = $lang_refunded_to_customer;
					$settle_amount = abs($edit_diff);
				} elseif ($sale_balance > 0) {
					// Covers the 'account' settlement and any sale that still has a balance.
					$settle_label = $lang_amount_to_pay;
					$settle_amount = $sale_balance;
					if ($edit_settle_mode === 'account') {
						$settle_caption = $lang_added_to_account;
					}
				}
			?>
			<?php if ($settle_label !== '') { ?>
			<div class="mt-2 rounded-lg border border-black px-2 py-2 text-[10px]">
				<?php if ($edit_settle_mode !== '') { ?>
				<div class="mb-1 text-center text-[9px] font-bold"><?php echo $lang_sale_adjusted_note; ?></div>
				<?php } ?>
				<div class="flex items-center justify-between font-bold">
					<span><?php echo $settle_label; ?></span>
					<span><?php echo $currency; ?> <?php echo number_format($settle_amount, 2); ?></span>
				</div>
				<?php if ($settle_caption !== '') { ?>
				<div class="mt-1 text-center text-[9px] font-bold"><?php echo $settle_caption; ?></div>
				<?php } ?>
			</div>
			<?php } ?>

			<!-- Account Balance (matches ledger receipt: deposit vs outstanding) -->
			<?php if ($totalUnpaid_amt != 0) { ?>
			<div class="mt-2 rounded-lg border border-dashed px-2 py-2 <?php echo $totalUnpaid_amt > 0 ? 'border-amber-400 bg-amber-50' : 'border-green-300 bg-green-50'; ?>">
				<div class="flex items-center justify-between text-[10px] font-bold">
					<span><?php echo $lang_account_balance; ?></span>
					<span class="<?php echo $totalUnpaid_amt > 0 ? 'text-amber-700' : 'text-green-700'; ?>"><?php echo $currency; ?> <?php echo number_format((float) $totalUnpaid_amt, 2); ?></span>
				</div>
				<div class="mt-1 text-[10px] font-medium <?php echo $totalUnpaid_amt > 0 ? 'text-amber-600' : 'text-green-600'; ?>">
					<?php echo $totalUnpaid_amt > 0 ? $lang_outstanding_amount_due : $lang_deposit_credit_note; ?>
				</div>
			</div>
			<?php } ?>

			<!-- Footer -->
			<div class="border-t border-black px-1 py-1 text-center text-[10px]"><?php echo $receipt_footer; ?></div>
			<div class="border-t border-black px-1 py-2 text-center text-[10px]"><img src="<?php echo base_url(); ?>assets/img/logo/favicon.svg" width="12" height="12" alt="<?php echo APP_BRAND; ?>" style="display:inline-block;vertical-align:-1px;margin-right:3px;-webkit-print-color-adjust:exact;print-color-adjust:exact;" /><?php echo APP_BRAND; ?>.ng | 08066620283</div>
		</div>
	</div>

	<input type="hidden" id="id" value="<?php echo $order_id; ?>" />

<script>
	// The receipt is the end of the sale, so this page takes the cashier back to
	// the till by itself - there is nothing left to click.
	//
	// Two triggers, because browsers differ:
	//   • 'afterprint' fires when the print dialog closes (or the receipt is handed
	//     to the printer) in every browser that shows one;
	//   • in Chrome/Firefox window.print() BLOCKS until the dialog is gone, so the
	//     redirect right after it is already safe - and it covers browsers that
	//     never fire afterprint. The elapsed time tells the two apart: an instant
	//     return means print() was asynchronous (Safari), where redirecting now
	//     could close the print sheet, so that case waits for 'afterprint'.
	function backToPos() {
		if (window.__posReturning) { return; }
		window.__posReturning = true;
		window.location.href = "<?=base_url()?>pos";
	}
	function printReceipt() {
		const started = Date.now();
		window.print();
		if (Date.now() - started > 200) { backToPos(); }
	}
	window.addEventListener('afterprint', backToPos);
	window.addEventListener('load', function () {
		printReceipt();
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
				var ref = '<?php echo $order_id; ?>';
				var file = new File([blob], 'sale-' + ref + '.png', { type: 'image/png' });
				if (navigator.canShare && navigator.canShare({ files: [file] })) {
					navigator.share({ files: [file], title: 'Sale Receipt', text: 'Sale #' + ref }).catch(function () {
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
		a.download = 'sale-' + ref + '.png';
		document.body.appendChild(a);
		a.click();
		document.body.removeChild(a);
		URL.revokeObjectURL(url);
	}
</script>




</body>
</html>
