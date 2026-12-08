
<html>
<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<title>Print Barcode : <?php echo $pcode; ?></title>
	<script src="<?=base_url()?>assets/js/jquery-1.7.2.min.js"></script>
    <style>
        body {
            margin: 0;
            padding: 0;
            font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif;
            background-color: #fff;
        }
        .price-tag {
            width: 70mm; /* Standard thermal printer width */
            margin: 0 auto;
            padding: 0px 0px;
            box-sizing: border-box;
            text-align: center;
            border: 2px dashed #333; /* Decorative outline border */
            border-radius: 8px;
			
        }
        .header {
            font-size: 14px;
            font-weight: bold;
            margin-bottom: 5px;
            text-transform: uppercase;
            border-bottom: 1px solid #333;
            padding-bottom: 5px;
        }
        .product-name {
            font-size: 16px;
            font-weight: bold;
            margin: 7px 0;
            word-wrap: break-word;
        }
        .price {
            font-size: 20px;
            font-weight: bold;
            margin: 15px 0;
        }
        
       
        @media print {
            body {
                margin: 0;
            }
            .price-tag {
                border: 2px dashed #000;
                margin: 0;
            }
        }
    </style>
</head>

<body>
	
	<center>
		<?php
            $this->load->library('Barcode39');
            // set Barcode39 object
            $bc = new Barcode39("$pcode");
            // set text size
            $bc->barcode_text_size = 1;

            $prod_name = '';
            $prod_price = '';
            $prod_code = '';

            $prodDtaResult = $this->db->query("SELECT * FROM products WHERE code = '$pcode' ");
            $prodDtaRows = $prodDtaResult->num_rows();
            if ($prodDtaRows == 1) {
                $prodDtaData = $prodDtaResult->result();

                $prod_name = $prodDtaData[0]->name;
                $prod_price = $prodDtaData[0]->retail_price;
                $prod_code = $prodDtaData[0]->code;

                unset($prodDtaData);
            }
            unset($prodDtaResult);
            unset($prodDtaRows);

            
        ?>
        <div class="price-tag">
            <div class="header">
                <?php echo isset($outlet_name) ? $outlet_name : ''; ?>
            </div>
            
            <div class="product-name">
                <?php echo $prod_name; ?>
            </div>
            
            <div class="price">
                &#8358;<?php echo number_format($prod_price, 2, '.', ','); ?>
            </div>
            
            
            
            
        </div>
	</center>
	
<script type="text/javascript">
	$(window).load(function() { 
		window.print(); 
	});
	window.onafterprint = function() {
		window.close();
	};
</script>
		
</body>
</html>
