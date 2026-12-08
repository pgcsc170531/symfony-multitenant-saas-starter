<?php
    /*
     * A4 SALE DOCUMENT — the same document as the 80 mm slip (print_invoice.php),
     * laid out for a sheet of paper instead of a thermal roll. It prints as a
     * PAYMENT RECEIPT when the sale was paid, and as a SALE INVOICE when the sale
     * was made on debit (credit).
     *
     * The data contract is unchanged: the same orders / order_items / order_payments
     * rows, the same figures, the same $total_paid_amt and $unpaid_amt arithmetic.
     * Only the presentation was rebuilt.
     */
    $settingResult      = $this->db->get_where('site_setting');
    $settingData        = $settingResult->row();
    $setting_dateformat = $settingData->datetime_format;
    $setting_site_logo  = $settingData->site_logo;
    $site_logo          = !empty($setting_site_logo) ? $setting_site_logo : 'logo.jpg';

    $orderData = $this->Constant_model->getDataOneColumn('orders', 'id', $order_id);
    if (count($orderData) == 0) {
        $this->session->set_flashdata('alert_msg', array('success', 'Error', 'Something Wrong!'));
        redirect(base_url().'pos');
        die();
    }

    $ordered_dtm        = date("$setting_dateformat H:i A", strtotime($orderData[0]->ordered_datetime));
    $cust_fullname      = $orderData[0]->customer_name;
    $cust_mobile        = $orderData[0]->customer_mobile;
    $outlet_id          = $orderData[0]->outlet_id;
    $subTotal           = $orderData[0]->subtotal;
    $dis_amt            = $orderData[0]->discount_total;
    $tax_amt            = $orderData[0]->tax;
    $grandTotal         = $orderData[0]->grandtotal;
    $us_id              = $orderData[0]->created_user_id;
    $pay_method_id      = $orderData[0]->payment_method;
    $pay_method_name    = $orderData[0]->payment_method_name;
    $paid_amt           = $orderData[0]->paid_amt;
    $return_change      = $orderData[0]->return_change;
    $cheque_numb        = $orderData[0]->cheque_number;
    $dis_percentage     = $orderData[0]->discount_percentage;
    $outlet_name        = $orderData[0]->outlet_name;
    $outlet_address     = $orderData[0]->outlet_address;
    $outlet_contact     = $orderData[0]->outlet_contact;
    $card_numb          = $orderData[0]->gift_card;
    $addi_card_numb     = $orderData[0]->card_number;
    $receipt_footer     = $orderData[0]->outlet_receipt_footer;

    $staffData  = $this->Constant_model->getDataOneColumn('users', 'id', $us_id);
    $staff_name = count($staffData) > 0 ? $staffData[0]->fullname : '';

    $unpaid_amt     = 0;
    $total_paid_amt = 0;

    // Every payment row is read ONCE: it is summed here and printed further down,
    // so the figure and the breakdown can never disagree.
    $orderPayments      = array();
    $orderPaymentResult = $this->db->query("SELECT * FROM order_payments WHERE order_id = '$order_id' ORDER BY id ");
    $orderPaymentData   = $orderPaymentResult->result();
    for ($opd = 0; $opd < count($orderPaymentData); $opd++) {
        $total_paid_amt += $orderPaymentData[$opd]->payment_amount;
        $orderPayments[] = $orderPaymentData[$opd];
    }
    unset($orderPaymentData);
    unset($orderPaymentResult);

    $unpaid_amt = $total_paid_amt - $grandTotal;

    // Labels the controller does not pass through (this view used to hardcode them).
    $lang_payment_receipt  = $this->lang->line('payment_receipt');
    $lang_sale_invoice     = $this->lang->line('sale_invoice');
    $lang_sales_person     = $this->lang->line('sales_person');
    $lang_generated_by     = $this->lang->line('generated_by');
    $lang_authorized_stamp = $this->lang->line('authorized_sign_stamp');

    // Same rule as the 80 mm slip: Debit (payment method 6) is a credit sale, so the
    // sheet is a SALE INVOICE; any other method means money was received and the sheet
    // is a PAYMENT RECEIPT.
    $doc_title = ((string) $pay_method_id === '6') ? $lang_sale_invoice : $lang_payment_receipt;
?>
<!doctype html>
<html>
	<head>
		<meta charset="utf-8" />
		<meta name="viewport" content="width=device-width, initial-scale=1" />
		<title><?php echo $lang_sale_id; ?> : <?php echo $order_id; ?></title>
		<link rel="stylesheet" href="<?=base_url()?>assets/css/tailwind.build.css?v=<?php echo @filemtime(FCPATH.'assets/css/tailwind.build.css'); ?>">
		<!-- Local jQuery only: the head already had it and the Email button needs it.
		     (A second copy from a CDN stopped the button working offline.) -->
		<script src="<?=base_url()?>assets/js/jquery-1.7.2.min.js"></script>
		<style>
			/* The screen shows the A4 SHEET floating on grey, so the cashier sees
			   what the printer will produce. Print shows the sheet alone. */
			body { background: #f3f4f6; }
			#sheet { width: 210mm; min-height: 297mm; }
			.avoid-break { break-inside: avoid; page-break-inside: avoid; }
			@media print {
				@page { size: A4 portrait; margin: 12mm; }
				html, body { width: auto; margin: 0 !important; padding: 0 !important; background: #fff !important; }
				#sheet { width: auto; min-height: 0; margin: 0 !important; border: 0 !important; border-radius: 0 !important; box-shadow: none !important; }
				.no-print { display: none !important; }
				/* A long sale keeps the column headings on the next page. */
				thead { display: table-header-group; }
				body { text-transform: uppercase; }
				#sheet, #sheet * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
			}
		</style>
	</head>

<body>
	<!-- Screen-only toolbar (nothing here is printed) -->
	<div class="no-print mx-auto flex w-full max-w-[210mm] flex-wrap justify-center gap-2 px-4 py-4">
		<a href="<?=base_url()?>pos" class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-medium text-white hover:bg-blue-600"><?php echo $lang_back_to_pos; ?></a>
		<a href="<?=base_url()?>pos/view_invoice?id=<?php echo $order_id; ?>" class="rounded-lg bg-amber-500 px-4 py-2 text-sm font-medium text-white hover:bg-amber-600"><?php echo $lang_print_small_receipt; ?></a>
		<a href="#" id="email" class="rounded-lg bg-green-600 px-4 py-2 text-sm font-medium text-white hover:bg-green-500"><?php echo $lang_email; ?></a>
		<button type="button" onclick="window.print()" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700"><?php echo $lang_print_a4; ?></button>
	</div>

	<div id="sheet" class="mx-auto overflow-hidden rounded-lg border border-gray-200 bg-white text-gray-900 shadow-xl">

		<!-- Business identity + document title -->
		<header class="flex items-start justify-between gap-6 border-b-2 border-black px-8 py-6">
			<div class="flex items-center gap-4">
				<img src="<?php echo $this->Constant_model->logo_url($site_logo); ?>" alt="" class="h-16 w-16 shrink-0 object-contain" />
				<div>
					<h1 class="text-xl font-bold leading-tight"><?php echo $outlet_name; ?></h1>
					<?php if (!empty($outlet_address)) { ?>
					<p class="text-[11px] leading-snug text-gray-600"><?php echo $outlet_address; ?></p>
					<?php } ?>
					<?php if (!empty($outlet_contact)) { ?>
					<p class="text-[11px] leading-snug text-gray-600"><?php echo $lang_telephone; ?> : <?php echo $outlet_contact; ?></p>
					<?php } ?>
				</div>
			</div>
			<div class="shrink-0 text-right">
				<h2 class="text-lg font-black uppercase tracking-[0.18em]"><?php echo $doc_title; ?></h2>
				<p class="mt-1 text-[11px] font-bold"><?php echo $lang_sale_id; ?> : <?php echo $order_id; ?></p>
				<p class="text-[11px] text-gray-600"><?php echo $lang_date; ?> : <?php echo $ordered_dtm; ?></p>
			</div>
		</header>

		<!-- Who / by whom -->
		<section class="grid grid-cols-2 gap-x-10 gap-y-1 border-b border-gray-300 px-8 py-4 text-[12px]">
			<div class="flex justify-between gap-4"><span class="text-gray-500"><?php echo $lang_customer_name; ?></span><span class="font-semibold"><?php echo $cust_fullname; ?></span></div>
			<div class="flex justify-between gap-4"><span class="text-gray-500"><?php echo $lang_mobile; ?></span><span class="font-semibold"><?php echo empty($cust_mobile) ? '-' : $cust_mobile; ?></span></div>
			<div class="flex justify-between gap-4"><span class="text-gray-500"><?php echo $lang_sales_person; ?></span><span class="font-semibold"><?php echo $staff_name; ?></span></div>
			<div class="flex justify-between gap-4"><span class="text-gray-500"><?php echo $lang_paid_by; ?></span><span class="font-semibold"><?php echo $pay_method_name; ?></span></div>
		</section>

		<!-- Items -->
		<table class="w-full border-collapse text-[12px]">
			<thead>
				<tr class="bg-gray-100 text-[11px] uppercase tracking-wide">
					<th class="w-[8%] border-b border-black px-4 py-2 text-left">#</th>
					<th class="border-b border-black px-4 py-2 text-left"><?php echo $lang_products; ?></th>
					<th class="w-[12%] border-b border-black px-4 py-2 text-center"><?php echo $lang_qty; ?></th>
					<th class="w-[16%] border-b border-black px-4 py-2 text-right"><?php echo $lang_per_item; ?></th>
					<th class="w-[18%] border-b border-black px-4 py-2 text-right"><?php echo $lang_total; ?></th>
				</tr>
			</thead>
			<tbody>
		<?php
            $total_item_amt = 0;
            $total_item_qty = 0;

            $orderItemResult = $this->db->query("SELECT * FROM order_items WHERE order_id = '$order_id' ORDER BY id ");
            $orderItemData   = $orderItemResult->result();
            for ($i = 0; $i < count($orderItemData); ++$i) {
                $name  = $orderItemData[$i]->product_name;
                $qty   = $orderItemData[$i]->qty;
                $price = $orderItemData[$i]->price;

                $each_row_price = $qty * $price;

                $total_item_amt += $each_row_price;
                $total_item_qty += $qty;
        ?>
				<tr class="border-b border-gray-200">
					<td class="px-4 py-2 align-top text-gray-500"><?php echo $i + 1; ?></td>
					<td class="px-4 py-2 align-top font-medium"><?php echo $name; ?></td>
					<td class="px-4 py-2 text-center align-top"><?php echo qty_to_fraction($qty); ?></td>
					<td class="px-4 py-2 text-right align-top"><?php echo number_format($price, 2); ?></td>
					<td class="px-4 py-2 text-right align-top font-semibold"><?php echo number_format($each_row_price, 2); ?></td>
				</tr>
		<?php
                unset($name);
                unset($qty);
                unset($price);
            }
            unset($orderItemResult);
            unset($orderItemData);
        ?>
			</tbody>
		</table>

		<!-- Totals + how it was paid -->
		<section class="avoid-break flex justify-end border-t border-gray-300 px-8 py-5">
			<table class="w-[95mm] text-[12px]">
				<tbody>
					<tr>
						<td class="py-1 text-gray-600"><?php echo $lang_total_items; ?></td>
						<td class="py-1 text-right font-semibold"><?php echo qty_to_fraction($total_item_qty); ?></td>
						<td class="py-1 pl-6 text-gray-600"><?php echo $lang_total; ?></td>
						<td class="py-1 text-right font-semibold"><?php echo number_format($total_item_amt, 2); ?></td>
					</tr>
					<?php if ($dis_amt > 0) { ?>
					<tr>
						<td class="py-1"></td>
						<td class="py-1"></td>
						<td class="py-1 pl-6 text-gray-600"><?php echo $lang_discount; ?><?php if (!empty($dis_percentage)) { echo ' (' . $dis_percentage . ')'; } ?></td>
						<td class="py-1 text-right font-semibold">-<?php echo number_format($dis_amt, 2); ?></td>
					</tr>
					<?php } ?>
					<tr>
						<td class="py-1"></td>
						<td class="py-1"></td>
						<td class="py-1 pl-6 text-gray-600"><?php echo $lang_sub_total; ?></td>
						<td class="py-1 text-right font-semibold"><?php echo number_format($subTotal, 2); ?></td>
					</tr>
					<tr>
						<td class="py-1"></td>
						<td class="py-1"></td>
						<td class="py-1 pl-6 text-gray-600"><?php echo $lang_tax; ?></td>
						<td class="py-1 text-right font-semibold"><?php echo number_format($tax_amt, 2); ?></td>
					</tr>
					<tr class="border-t border-black">
						<td class="py-2" colspan="2"></td>
						<td class="py-2 pl-6 font-bold"><?php echo $lang_grand_total; ?></td>
						<td class="py-2 text-right text-[13px] font-black"><?php echo number_format($grandTotal, 2); ?></td>
					</tr>
					<tr>
						<td class="py-1"></td>
						<td class="py-1"></td>
						<td class="py-1 pl-6 text-gray-600"><?php echo $lang_paid_amt; ?></td>
						<td class="py-1 text-right font-semibold"><?php echo number_format($total_paid_amt, 2); ?></td>
					</tr>
					<?php
                        foreach ($orderPayments as $opRow) {
                            $op_amt = (float) $opRow->payment_amount;
                            if ($op_amt <= 0) {
                                continue;
                            }
                            $op_number = (string) $opRow->number;
                            $op_date   = date("$setting_dateformat", strtotime($opRow->created_datetime));
                    ?>
					<tr>
						<td class="py-1"></td>
						<td class="py-1"></td>
						<td class="py-1 pl-6 text-gray-600"><?php echo $lang_paid_by; ?> : <?php echo $opRow->payment_method_name; ?> [<?php echo $op_date; ?>]<?php if ($op_number !== '') { echo ' [' . $op_number . ']'; } ?></td>
						<td class="py-1 text-right font-semibold"><?php echo number_format($op_amt, 2); ?></td>
					</tr>
					<?php
                            unset($op_amt);
                            unset($op_number);
                            unset($op_date);
                        }
                    ?>
					<?php if ($return_change > 0) { ?>
					<tr>
						<td class="py-1"></td>
						<td class="py-1"></td>
						<td class="py-1 pl-6 text-gray-600"><?php echo $lang_return_change; ?></td>
						<td class="py-1 text-right font-semibold"><?php echo number_format($return_change, 2); ?></td>
					</tr>
					<?php } ?>
					<?php if ($unpaid_amt < 0) { ?>
					<tr class="border-t border-black">
						<td class="py-2"></td>
						<td class="py-2"></td>
						<td class="py-2 pl-6 font-bold"><?php echo $lang_unpaid_amount; ?></td>
						<td class="py-2 text-right font-bold"><?php echo number_format(abs($unpaid_amt), 2); ?></td>
					</tr>
					<?php } ?>
				</tbody>
			</table>
		</section>

		<!-- Signatures -->
		<section class="avoid-break grid grid-cols-2 gap-12 border-t border-gray-300 px-8 py-8 text-[12px]">
			<div>
				<p class="text-gray-500"><?php echo $lang_generated_by; ?></p>
				<p class="mt-10 border-t border-gray-400 pt-1 font-semibold"><?php echo $staff_name; ?></p>
			</div>
			<div>
				<p class="text-gray-500"><?php echo $lang_authorized_stamp; ?></p>
				<p class="mt-10 border-t border-gray-400 pt-1">&nbsp;</p>
			</div>
		</section>

		<!-- Footer -->
		<footer class="border-t-2 border-black px-8 py-4 text-center text-[11px]">
			<?php if (trim((string) $receipt_footer) !== '') { ?>
			<p class="mb-1"><?php echo $receipt_footer; ?></p>
			<?php } ?>
			<p><img src="<?=base_url()?>assets/img/logo/favicon.svg" width="14" height="14" alt="<?php echo APP_BRAND; ?>" class="mr-1 inline-block align-[-2px]" /><?php echo APP_BRAND; ?>.ng | 08066620283</p>
		</footer>
	</div>

	<input type="hidden" id="id" value="<?php echo $order_id; ?>" />

	<script type="text/javascript">
		// Email the receipt: unchanged, except that this page no longer pulls a
		// SECOND jQuery from a CDN (the local one in <head> is enough), which is
		// what stopped the button working on a till with no internet.
		$(document).ready(function () {
			$('#email').click(function () {
				var email = prompt("Please enter email address", "test@mail.com");
				if (!email) { return false; }

				var id = document.getElementById("id").value;

				$.ajax({
					type: "POST",
					url: "<?=base_url()?>pos/send_invoice",
					data: { email: email, id: id }
				}).done(function (msg) {
					alert("Successfully Sent Receipt to " + email);
				});

				return false;
			});
		});
	</script>
</body>
</html>
