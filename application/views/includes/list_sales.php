<?php
    require_once 'includes/header.php';
?>
<script type="text/javascript" src="<?=base_url()?>assets/js/datatables/jquery.datatables.min.js"></script>
<link href="<?=base_url()?>assets/js/datatables/jquery.datatables.min.css" rel="stylesheet">
<script type="text/javascript">
	$(document).ready(function() {
	    $('#example').DataTable();
	} );
</script>
<style>

.dataTables_wrapper .dataTables_length, .dataTables_wrapper .dataTables_filter {
    float: none;
    text-align: right;
}
.ciniki { 
	border: solid 1px #5cb85c;
    padding: 4px 4px 4px 4px;
	
} 
@media print {
	.sidebar-collapse {
    display: none;
  }
  .example_filter{
	display: none;
  }
  #hide{
	  display: none;
	  }
}

</style>

<div class="col-sm-9 col-sm-offset-3 col-lg-10 col-lg-offset-2 main">
	<div class="row">
		<div class="col-lg-12">
			<h1 class="page-header"><?php echo $lang_today_sales; ?></h1>
		</div>
	</div><!--/.row-->

<script type="text/javascript">
	function openReceipt(ele){
		var myWindow = window.open(ele, "", "width=380, height=550");
	}	
</script>
	
	<div class="row">
		<div class="col-md-12">
			<div class="panel panel-default">
				<div class="panel-body">
					
					<?php
                        if (!empty($alert_msg)) {
                            $flash_status = $alert_msg[0];
                            $flash_header = $alert_msg[1];
                            $flash_desc = $alert_msg[2];

                            if ($flash_status == 'failure') {
                                ?>
							<div class="row" id="notificationWrp">
								<div class="col-md-12">
									<div class="alert bg-warning" role="alert">
										<i class="icono-exclamationCircle" style="color: #FFF;"></i> 
										<?php echo $flash_desc; ?> <i class="icono-cross" id="closeAlert" style="cursor: pointer; color: #FFF; float: right;"></i>
									</div>
								</div>
							</div>
					<?php	
                            }
                            if ($flash_status == 'success') {
                                ?>
							<div class="row" id="notificationWrp">
								<div class="col-md-12">
									<div class="alert bg-success" role="alert">
										<i class="icono-check" style="color: #FFF;"></i> 
										<?php echo $flash_desc; ?> <i class="icono-cross" id="closeAlert" style="cursor: pointer; color: #FFF; float: right;"></i>
									</div>
								</div>
							</div>
					<?php

                            }
                        }
                    ?>
					
					
					<div class="row" style="margin-top: 10px;">
						<div class="col-md-12">
							
							<div class="">
								<table id="example" cellspacing="0" width="100%" class="table table-bordered">
									<thead>
										<tr>
									    	<th width="14%"><?php echo $lang_date; ?></th>
									    	<th  class="hidden-xs"width="7%"><?php echo $lang_sale_id; ?></th>
									    	<th class="hidden-xs" width="6%"><?php echo $lang_type; ?></th>
									    	<th  width="12%" class="hidden-xs"><?php echo $lang_outlets; ?></th>
										    <th width="13%"><?php echo $lang_customer; ?></th>
										    <th class="hidden-xs"width="7%"><?php echo $lang_items; ?></th>
										    <th class="hidden-xs"width="9%"><?php echo $lang_sub_total; ?></th>
										    <th  class="hidden-xs"width="9%"><?php echo $lang_tax; ?></th>
										    <th width="9%"><?php echo $lang_grand_total; ?></th>
										    <th width="10%"><?php echo $lang_action; ?></th>
										</tr>
									</thead>
									<tbody>
<?php
    $today_start = date('Y-m-d 00:00:00', time());
    $today_end = date('Y-m-d 23:59:59', time());
	$alltotal = 0;	
	$currentTime = time();
    if ($user_role < 3) {
        $orderResult = $this->db->query("SELECT * FROM orders WHERE ordered_datetime >= '$today_start' AND ordered_datetime <= '$today_end' ORDER BY id DESC ");
    } else {
        $orderResult = $this->db->query("SELECT * FROM orders WHERE ordered_datetime >= '$today_start' AND ordered_datetime <= '$today_end' AND outlet_id= '$user_outlet' ORDER BY id DESC ");
    }
    $orderRows = $orderResult->num_rows();
    $dis_total=0;
    if ($orderRows > 0) {
        $orderData = $orderResult->result();

        foreach ($orderData as $data) {
            $order_id = $data->id;
            $cust_fn = $data->customer_name;
            $ordered_dtm = date("$setting_dateformat H:i A", strtotime($data->ordered_datetime));
            $ordered_date = $data->ordered_datetime;
           
            $outlet_id = $data->outlet_id;
            $subTotal = $data->subtotal;
            $discountTotal = $data->discount_total;
            $taxTotal = $data->tax;
			$grandTotal = $data->grandtotal;
			$alltotal += $grandTotal;
            $total_items = $data->total_items;
            $payment_method = $data->payment_method;
            $status = $data->status;
            $outlet_name = $data->outlet_name;
            $order_type = $data->status;
            $created_user_id = $data->created_user_id;
            $dis_total += $discountTotal;
            ?>
			<tr>
				<td><?php echo $ordered_dtm; ?></td>
				<td class="hidden-xs"><?php echo $order_id; ?></td>
				<td class="hidden-xs" style="font-weight: bold;">
				<?php
                    if ($order_type == '1') {
                        echo 'Sale';
                    } elseif ($order_type == '2') {
                        echo 'Return';
                    } ?>
				</td>
				<td class="hidden-xs"><?php echo $outlet_name; ?></td>
				<td ><?php echo $cust_fn; ?></td>
				<td class="hidden-xs"><?php echo $total_items; ?></td>
				<td class="hidden-xs"><?php echo $subTotal; ?></td>
				<td class="hidden-xs"><?php echo $taxTotal; ?></td>
				<td><?php echo number_format($grandTotal,2); ?></td>
				
				<td>
<?php
    if ($order_type == '1') {
        ?>
<a  id="hide" onclick="openReceipt('<?=base_url()?>pos/view_invoice?id=<?php echo $order_id; ?>')" style="text-decoration: none; cursor: pointer;" title="Print Receipt">
	<i class="icono-list" style="color: #005b8a;"></i>
</a>
<?php

    }
            if ($order_type == '2') {
                ?>
<a id="hide" onclick="openReceipt('<?=base_url()?>returnorder/printReturn?return_id=<?php echo $order_id; ?>')" style="text-decoration: none; cursor: pointer;" title="Print Receipt">
	<i class="icono-list" style="color: #005b8a;"></i>
</a>

<?php

            } ?>
			<?php
			
     $ordered_unix = strtotime($ordered_date);
     $time_diff_second = abs($currentTime - $ordered_unix);
     $time_diff_minute = $time_diff_second / 60;
     
if ($user_role < 2 ){
						?>

<a id="hide" href="<?=base_url()?>sales/deleteSale?id=<?php echo $order_id; ?>" style="text-decoration: none; margin-left: 5px;" title="Delete" onclick="return confirm('Are you confirm to delete this Sale?')">
<i class="icono-crossCircle" style="color: #F00"></i>
</a>
<?php
					}
					?>
				</td>
			</tr>
		
<?php

        }
        unset($orderData);
	}
	
?>
<?php 
            $grillTotal = 0;
            
            $orderResult 		= $this->db->query("SELECT * FROM orders WHERE ordered_datetime >= '$today_start' AND ordered_datetime <= '$today_end' AND outlet_id= '2' ORDER BY id DESC ");
            $orderRows 			= $orderResult->num_rows();


                $orderData = $orderResult->result();
                for ($od = 0; $od < count($orderData); ++$od) {
                    $OrderPayment = $orderData[$od]->grandtotal;

                    $grillTotal += $OrderPayment;
                }
                

?>

<?php 
            $hallTotal = 0;
            
            $orderResult 		= $this->db->query("SELECT * FROM orders WHERE ordered_datetime >= '$today_start' AND ordered_datetime <= '$today_end' AND outlet_id= '3' ORDER BY id DESC ");
            $orderRows 			= $orderResult->num_rows();


                $orderData = $orderResult->result();
                for ($od = 0; $od < count($orderData); ++$od) {
                    $OrderPayment = $orderData[$od]->grandtotal;

                    $hallTotal += $OrderPayment;
                }
                

?>
<?php 
            $cashTotal = 0;
            
            $orderResult 		= $this->db->query("SELECT * FROM order_payment_outlet WHERE  payment_method_id ='1' AND outlet_id ='2' AND created_datetime >= '$today_start' AND created_datetime <= '$today_end' AND status = '1'");
            $orderRows 			= $orderResult->num_rows();


                $orderData = $orderResult->result();
                for ($od = 0; $od < count($orderData); ++$od) {
                    $OrderPayment = $orderData[$od]->payment_amount;

                    $cashTotal += $OrderPayment;
                }
                

?>
<?php 
            $transferTotal = 0;
            
            $orderResult 		= $this->db->query("SELECT * FROM order_payments WHERE  payment_method_id ='8'  AND created_datetime >= '$today_start' AND created_datetime <= '$today_end' AND status = '1'");
            $orderRows 			= $orderResult->num_rows();


                $orderData = $orderResult->result();
                for ($od = 0; $od < count($orderData); ++$od) {
                    $OrderPayment = $orderData[$od]->payment_amount;

                    $transferTotal += $OrderPayment;
                }
                

?>

<?php 
            $posTotal = 0;
            
            $orderResult 		= $this->db->query("SELECT * FROM order_payments WHERE  payment_method_id ='10'  AND created_datetime >= '$today_start' AND created_datetime <= '$today_end' AND status = '1'");
            $orderRows 			= $orderResult->num_rows();


                $orderData = $orderResult->result();
                for ($od = 0; $od < count($orderData); ++$od) {
                    $post = $orderData[$od]->payment_amount;

                    $posTotal += $post;
                }
                

?>
<?php 
            $depositTotal = 0;
            
            $orderResult 		= $this->db->query("SELECT * FROM order_payments WHERE  created_datetime >= '$today_start' AND created_datetime <= '$today_end' AND status = '2'");
            $orderRows 			= $orderResult->num_rows();


                $orderData = $orderResult->result();
                for ($od = 0; $od < count($orderData); ++$od) {
                    $deposit = $orderData[$od]->payment_amount;

                    $depositTotal += $deposit;
                }
                

?>
<?php
	$return_total = 0;
						
  $orderResultDine_in = $this->db->query("SELECT * FROM orders WHERE status='2' AND created_datetime >= '$today_start' AND created_datetime <= '$today_end' ");
       $orderRows = $orderResultDine_in->num_rows();
        $orderData_dine = $orderResultDine_in->result();

        foreach ($orderData_dine as $data) {
   			$debt = $data->grandtotal;
			
			
			$return_total += $debt;
			
			
		}?>
<?php 
            $debitTotal = 0;
            $total_paid_deposit = 0;
            
            $orderResult 		= $this->db->query("SELECT * FROM orders WHERE  payment_method ='6'  AND ordered_datetime >= '$today_start' AND ordered_datetime <= '$today_end' AND status = '1'");
            $orderRows 			= $orderResult->num_rows();


                $orderData = $orderResult->result();
                for ($od = 0; $od < count($orderData); ++$od) {
                    $OrderPayment = $orderData[$od]->grandtotal;
                     $paid_amnt = $orderData[$od]->paid_amt;

                    $debitTotal += $OrderPayment;
                    $total_paid_deposit += $paid_amnt;
                }
                

?>


<!--outlet hall--->




<div class="row">
<div  class="col-md-6">
<h4 class="ciniki"><?php echo "Discount Total"; ?> :N <?php echo number_format($dis_total, 2); ?> </h4>
<h3 class="ciniki"><?php echo "Total Amount"; ?> :N <?php echo number_format($grillTotal, 2); ?> </h3>

<h4 class="ciniki"><?php echo "Total Cash"; ?> :N <?php echo number_format($cashTotal, 2); ?> </h4>
<h4 class="ciniki"><?php echo "Total Deposit"; ?> :N <?php echo number_format($total_paid_deposit, 2); ?> </h4>

<h4 class="ciniki"><?php echo "Total Transfer"; ?> :N <?php echo number_format($transferTotal + $posTotal, 2); ?> </h4>
<h4 class="ciniki"><?php echo "Total POS"; ?> :N <?php echo number_format($posTotal, 2); ?> </h4>
<h4 class="ciniki"><?php echo "Total Debit"; ?> :N <?php echo number_format($debitTotal - $total_paid_deposit, 2); ?> </h4>
<h4 class="ciniki"><?php echo "Total Return"; ?> :N <?php echo number_format($return_total, 2); ?> </h4>
<h3 class="ciniki"><?php echo "Total Repayment"; ?> :N <?php echo number_format($depositTotal, 2); ?> </h3>
<h3 class="ciniki"><?php echo "Total Cash @ Hand"; ?> :N <?php echo number_format($cashTotal + $total_paid_deposit + $transferTotal + $posTotal + $depositTotal, 2); ?> </h3>
</div>


									</tbody>
								</table>
							</div>
							
						</div>
					</div>
					
					
					
				</div><!-- Panel Body // END -->
			</div><!-- Panel Default // END -->
		</div><!-- Col md 12 // END -->
	</div><!-- Row // END -->
	
	<br /><br /><br />
	
</div><!-- Right Colmn // END -->
	
	
	
<?php
    require_once 'includes/footer.php';
?>