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
   
   
    $unpaid_amt 		= 0;
    $total_paid_amt 	= 0;
    
    $orderPaymentResult	= $this->db->query("SELECT * FROM order_payments WHERE order_id = '$order_id' ");
    $orderPaymentData 	= $orderPaymentResult->result();
    for($opd = 0; $opd < count($orderPaymentData); $opd++) {
	    $total_paid_amt	+= $orderPaymentData[$opd]->payment_amount;
    }
    unset($orderPaymentData);
    unset($orderPaymentResult);
    
	
    $unpaid_amt 		= $total_paid_amt - $grandTotal;
	
    // The outstanding THIS receipt must show — the figure recorded when the sale was
    // made, so a reprint shows the balance as of that receipt and not today's.
    // Sales predating that figure fall back to the balance at the moment of the sale.
    $stored_balance = isset($orderData[0]->current_balance) ? trim((string) $orderData[0]->current_balance) : '';

    if ($stored_balance !== '') {
        $totalUnpaid_amt = (float) $stored_balance;
    } else {
        $parts = $this->Constant_model->customer_balance_parts($cust_id, $orderData[0]->ordered_datetime);
        $totalUnpaid_amt = (float) $parts['balance'];
    }
?>
<!doctype html>
<html>
	<head>
		<meta charset="utf-8" />
		 <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=2.0, user-scalable=yes">
		<title>Sale No : <?php echo $order_id; ?></title>
		<script src="<?=base_url()?>assets/js/jquery-1.7.2.min.js"></script>
		 <script src="<?=base_url()?>assets/js/html2canvas.min.js"></script>
		
<style type="text/css" media="all">
body { 
    max-width: 320px; 
    margin: 0 auto; 
    font-family: Arial, Helvetica, sans-serif; 
    font-size: 12px; 
    color: #000;
    background: #fff;
}

#wrapper { 
    padding: 10px;
}

/*
  80 mm thermal paper prints lighter than the screen: every glyph is dithered,
  so plain-weight text fades to a pale smudge. Everything printed on the slip is
  therefore forced to weight 900 in pure black, with a hair of text-stroke so the
  printer's dots land solid. The on-screen toolbar (#bkpos_wrp / Quick Share)
  keeps its own look — its colour and weight are inline styles, which win over
  this rule.
*/
#wrapper, #wrapper * { font-weight: 900; color: #000; }
#wrapper {
    -webkit-text-stroke: 0.35px #000;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
}
/* Toolbar only (hidden on paper): keep its own inline colour/weight and no stroke. */
#bkpos_wrp, #bkpos_wrp *, #convert-and-share-image { -webkit-text-stroke-width: 0; }

/* HEADER */
.header {
    text-align: center;
    border-bottom: 2px solid #000;
    padding-bottom: 6px;
    margin-bottom: 8px;
}

.header h2 {
    margin: 0;
    font-size: 18px;
}

/* INFO */
.info {
    font-size: 11px;
    line-height: 1.6;
    margin-bottom: 10px;
}

.info div {
    display: flex;
    justify-content: space-between;
}

/* TITLE */
.cash {
    text-align: center;
    font-weight: bold;
    border: 1px dashed #000;
    padding: 6px;
    margin: 10px 0;
    font-size: 13px;
}

/* TABLE */
.totals {
    width: 100%;
    border-collapse: collapse;
    margin-top: 10px;
}

.totals td {
    padding: 8px 5px;
    font-size: 12px;
}

.row-line {
    border-top: 1px solid #000;
}

.label {
    text-align: left;
}

.value {
    text-align: right;
    font-weight: bold;
}

/* BALANCE */
.balance {
    border-top: 2px solid #000;
    margin-top: 10px;
    padding-top: 8px;
    font-size: 13px;
    font-weight: bold;
    display: flex;
    justify-content: space-between;
}

/* SIGN */
.sign {
    margin-top: 30px;
    text-align: center;
    font-size: 11px;
}

/* FOOTER */
.footer {
    border-top: 1px solid #000;
    margin-top: 10px;
    padding-top: 5px;
    font-size: 11px;
    text-align: center;
}

/* BUTTONS */
.btn {
    width: 100%;
    padding: 10px;
    margin-top: 6px;
    border: none;
    font-weight: bold;
    cursor: pointer;
}

.btn-share { background: #e96d24; color: #fff; }
.btn-primary { background: #005b8a; color: #fff; }
.btn-warning { background: #FFA93C; color: #000; }
.btn-success { background: #4FA950; color: #fff; }

/* ALERT */
.alert {
    display: none;
    padding: 10px;
    margin-bottom: 10px;
    border-radius: 4px;
    background: #dff0d8;
}

/* PRINT */
@media print {
    #bkpos_wrp,
    #convert-and-share-image {
        display: none !important;
    }

    body {
        font-size: 11px;
    }
}
</style>
</head>


<body>
<div id="wrapper">
     <div class="alert alert-success" id="share-success-alert">
        <strong>Success!</strong> Image shared successfully.
    </div>
<div class="header">
    <?php if (!empty($setting_site_logo)) { ?>
    <img src="<?php echo $this->Constant_model->logo_url($setting_site_logo); ?>" alt="Logo" style="width: 70px; margin-bottom: 6px;" />
    <?php } ?>
    <h2><?php echo $outlet_name; ?></h2>
</div>

<div class="info">
    <div><span><?php echo $lang_address; ?>:</span><span><?php echo $outlet_address; ?></span></div>
    <div><span><?php echo $lang_telephone; ?>:</span><span><?php echo $outlet_contact; ?></span></div>
    <div><span><?php echo $lang_customer_name; ?>:</span><span><?php echo $cust_fullname; ?></span></div>
    <div><span><?php echo $lang_mobile; ?>:</span><span><?php echo empty($cust_mobile) ? '-' : $cust_mobile; ?></span></div>
    <div><span>Received by:</span><span><?php echo $staff_name; ?></span></div>
</div>

<div class="cash">CASH DEPOSIT SLIP</div>
   
	
	    
	<div style="clear:both;"></div>
    

	
    
    <table class="totals" cellspacing="0" border="0" style="margin-bottom:5px; border-top: 1px solid #000; border-collapse: collapse;">
    	<tbody>
			
			<?php
				$ordPayResult 		= $this->db->query("SELECT * FROM order_payments WHERE order_id = '$order_id' ORDER BY id DESC LIMIT 1");
				$ordPayData 		= $ordPayResult->result();
				for($op = 0; $op < count($ordPayData); $op++) {
					$ordPay_key 	= $ordPayData[$op]->payment_method_id;
					$ordPay_name 	= $ordPayData[$op]->payment_method_name;
					$ordPay_amt 	= $ordPayData[$op]->payment_amount;
					$ordPay_number 	= $ordPayData[$op]->number;
					$ordPay_date 	= date("$setting_dateformat", strtotime($ordPayData[$op]->created_datetime));
					
					$display_card_numb 		= "";
					if( ($ordPay_key == "3") || ($ordPay_key == "4") ) {
						$display_card_numb 	= "Card Number : $ordPay_number";
					} else if ($ordPay_key == "5") {
						$display_card_numb 	= "Cheque Number : $ordPay_number";
					} else if ($ordPay_key == "7") {
						$display_card_numb 	= "Gift Card Number : $ordPay_number";
					}
			?>
			<tr>
			<tr class="row-line">
    <td class="label" colspan="3">
        <b><?php echo $ordPay_name; ?> [<?php echo $ordPay_date; ?>]</b>
        <?php if(strlen($display_card_numb) > 0){ echo "<br>[$display_card_numb]"; } ?>
    </td>
    <td class="value">
        <?php echo number_format($ordPay_amt, 2); ?>
    </td>
</tr>
				
				<tr class="row-line">
				<td class="label" colspan="3" >
				<?php
                	 if ($totalUnpaid_amt > 0 ) {
                        echo "Out standing Balance";
                        } else {
                      echo "Account Balance";
                                    } ?>
				</td>
				
				
				<td class="value">
					<b><?php echo number_format($totalUnpaid_amt, 2); ?></b>

				</td>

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
    <div class="sign">
    	<br><br>
		<?php
            echo "Sign & Company Stamp";
        ?>    
    </div>
    <div style="border-top:1px solid #000; padding-top:0px;">
    	<?php
            echo $receipt_footer;
        ?>    
    </div>
	<div style="border-top:1px solid #000; padding-top:10px;">
    	
		<img src="<?php echo base_url(); ?>assets/img/logo/favicon.svg" width="14" height="14" alt="<?php echo APP_BRAND; ?>" style="display:inline-block;vertical-align:-2px;margin-right:3px;-webkit-print-color-adjust:exact;print-color-adjust:exact;" /><?php echo APP_BRAND; ?>.ng | 08066620283	 
          
    </div>
<!--
        <div id="buttons" style="padding-top:10px; text-transform:uppercase;">
    <span class="left"><a href="#" style="width:90%; display:block; font-size:12px; text-decoration: none; text-align:center; color:#000; background-color:#4FA950; border:2px solid #4FA950; padding: 10px 1px; font-weight:bold;" id="email">Email</a></span>
    <span class="right"><button type="button" onClick="window.print();return false;" style="width:100%; cursor:pointer; font-size:12px; background-color:#FFA93C; color:#000; text-align: center; border:1px solid #FFA93C; padding: 10px 1px; font-weight:bold;">Print</button></span>
    <div style="clear:both;"></div>
-->
     <button id="convert-and-share-image" style="width:100%; display:block; font-size:12px; text-decoration: none; text-align:center; color:#FFF; background-color:#e96d24; border:0px solid #007FFF; padding: 10px 1px; margin: 5px auto 10px auto; font-weight:bold;"> Quick Share</button>
    <div id="bkpos_wrp">
    	<a href="<?=base_url()?>pos" style="width:100%; display:block; font-size:12px; text-decoration: none; text-align:center; color:#FFF; background-color:#005b8a; border:0px solid #007FFF; padding: 10px 1px; margin: 5px auto 10px auto; font-weight:bold;"><?php echo $lang_back_to_pos; ?></a>
    </div>
    
    <div id="bkpos_wrp">
    	<button type="button" onClick="window.print();return false;" style="width:101%; cursor:pointer; font-size:12px; background-color:#FFA93C; color:#000; text-align: center; border:1px solid #FFA93C; padding: 10px 0px; font-weight:bold;"><?php echo $lang_print_small_receipt; ?></button>
    </div>
    
	<div id="bkpos_wrp" style="margin-top: 8px;">
    	<span class="left"><a href="#" style="width:100%; display:block; font-size:12px; text-decoration: none; text-align:center; color:#000; background-color:#4FA950; border:2px solid #4FA950; padding: 10px 0px; font-weight:bold;" id="email"><?php echo $lang_email; ?></a></span>
    </div>
    
    <div id="bkpos_wrp">
    	<span class="left">
    		<a href="<?=base_url()?>pos/view_invoice_a4?id=<?php echo $order_id; ?>" style="width:100%; display:block; font-size:12px; text-decoration: none; text-align:center; color:#000; background-color:#4FA950; border:2px solid #4FA950; padding: 10px 0px; font-weight:bold; margin-top: 6px;">
	    		<?php echo $lang_print_a4; ?>
	    	</a>
	    </span>
    </div>
    
    <input type="hidden" id="id" value="<?php echo $order_id; ?>" />
    
</div>
<script src="<?=base_url()?>assets/js/jquery-1.10.2.js"></script>
<script type="text/javascript">



	
	
        async function shareFile(blob, fileName) {
            const file = new File([blob], fileName, { type: blob.type });
            const filesArray = [file];
            if (navigator.canShare && navigator.canShare({ files: filesArray })) {
                try {
                    await navigator.share({
                        files: filesArray,
                        title: 'Shared Content',
                        text: 'Check out this content!',
                    });
                    console.log('Sharing successful');
                    
                   // Show success message
                    document.getElementById('share-success-alert').style.display = 'block';
                    
                     // Hide success message after 2 seconds
                    setTimeout(function() {
                        document.getElementById('share-success-alert').style.display = 'none';
                        document.getElementById('share-success-alert').style.display = 'block';
                    }, 5000); // 2000 milliseconds = 2 seconds 
                } catch (error) {
                    console.log('Sharing failed', error);
                }
            } else {
                console.log('Sharing not supported');
            }
        }

        document.getElementById('convert-and-share-image').addEventListener('click', function () {

    // hide share button itself
    this.style.display = 'none';

    // ✅ hide ALL bkpos_wrp elements (not just one)
    document.querySelectorAll('#bkpos_wrp').forEach(function(el){
        el.style.display = 'none';
    });

    const content = document.getElementById('wrapper');

    html2canvas(content).then(canvas => {
        canvas.toBlob(blob => {
            shareFile(blob, 'content.png');

            // ✅ restore after capture
            document.getElementById('convert-and-share-image').style.display = 'block';

            document.querySelectorAll('#bkpos_wrp').forEach(function(el){
                el.style.display = 'block';
            });

        }, 'image/png');
    });
});
        
    

function isMobileDevice() {
            return /Android|iPhone|iPad|iPod|Opera Mini|IEMobile|WPDesktop/i.test(navigator.userAgent);
        }

        // Check if the device is not a mobile device
        if (!isMobileDevice()) {
            // Trigger the print functionality
            window.onload = function() {
                window.print();
            };
        }
</script>





</body>
</html>
