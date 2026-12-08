<?php
    $site_name = isset($site_name) ? $site_name : 'Price List';
    $currency  = isset($currency) ? $currency : '';
    $date      = isset($date) ? $date : date('Y-m-d');
    $results   = isset($results) ? $results : array();
    $show_wholesale = isset($show_wholesale) ? (bool) $show_wholesale : true;
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<title>Price List : <?php echo htmlspecialchars($site_name); ?></title>
	<style>
		* { margin: 0; padding: 0; box-sizing: border-box; }
		body {
			font-family: 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
			background: #eef2f6;
			color: #111827;
			-webkit-print-color-adjust: exact;
			print-color-adjust: exact;
		}
		.page {
			max-width: 860px;
			margin: 24px auto;
			background: #ffffff;
			border-radius: 12px;
			box-shadow: 0 10px 30px rgba(0,0,0,0.08);
			overflow: hidden;
		}
		.header {
			background: #111827;
			color: #ffffff;
			padding: 28px 36px 22px;
			text-align: center;
		}
		.header .company {
			font-size: 26px;
			font-weight: 800;
			letter-spacing: 1px;
			text-transform: uppercase;
		}
		.header .subtitle {
			margin-top: 6px;
			font-size: 13px;
			letter-spacing: 4px;
			text-transform: uppercase;
			color: #cbd5e1;
		}
		.meta {
			display: flex;
			justify-content: space-between;
			align-items: center;
			padding: 14px 36px;
			border-bottom: 1px solid #e5e7eb;
			font-size: 12px;
			color: #4b5563;
			background: #f8fafc;
		}
		.meta .date { font-weight: 600; color: #111827; }
		table {
			width: 100%;
			border-collapse: collapse;
			font-size: 13px;
		}
		thead th {
			background: #f3f4f6;
			color: #374151;
			text-align: left;
			padding: 12px 16px;
			font-weight: 700;
			font-size: 12px;
			text-transform: uppercase;
			letter-spacing: 0.5px;
			border-bottom: 2px solid #e5e7eb;
		}
		thead th.num, tbody td.num { text-align: right; }
		tbody td {
			padding: 11px 16px;
			border-bottom: 1px solid #f1f5f9;
			color: #1f2937;
		}
		tbody tr:nth-child(even) { background: #fafbfc; }
		tbody tr:last-child td { border-bottom: none; }
		td.name { font-weight: 600; }
		td.cat { color: #6b7280; }
		td.price { font-weight: 700; text-align: right; }
		.footer {
			padding: 20px 36px;
			text-align: center;
			border-top: 1px solid #e5e7eb;
			background: #f8fafc;
			color: #6b7280;
			font-size: 12px;
		}
		.footer .thanks { font-size: 14px; font-weight: 600; color: #111827; margin-bottom: 4px; }
		.footer .credit a { color: #111827; font-weight: 700; text-decoration: none; }
		.no-items { padding: 40px; text-align: center; color: #9ca3af; }
		.print-btn {
			position: fixed;
			top: 16px;
			right: 16px;
			background: #111827;
			color: #ffffff;
			border: none;
			padding: 10px 18px;
			border-radius: 8px;
			font-size: 13px;
			font-weight: 600;
			cursor: pointer;
			box-shadow: 0 4px 12px rgba(0,0,0,0.2);
		}
		.print-btn:hover { background: #1f2937; }
		@media print {
			body { background: #ffffff; }
			.page { margin: 0; box-shadow: none; border-radius: 0; max-width: none; }
			.print-btn { display: none; }
			@page { margin: 12mm; }
		}
	</style>
</head>
<body>
	<button type="button" class="print-btn" onclick="window.print()">&#128424; Print / Save as PDF</button>

	<div class="page">
		<div class="header">
			<div class="company"><?php echo htmlspecialchars($site_name); ?></div>
			<div class="subtitle">Price List</div>
		</div>

		<div class="meta">
			<span>All prices in <strong><?php echo htmlspecialchars($currency); ?></strong></span>
			<span class="date">Date: <?php echo htmlspecialchars($date); ?></span>
		</div>

		<?php if (count($results) > 0) { ?>
		<table>
			<thead>
				<tr>
					<th style="width:44px" class="num">#</th>
					<th>Name</th>
					<th>Category</th>
					<?php if ($show_wholesale) { ?>
					<th class="num">Wholesale Price</th>
					<?php } ?>
					<th class="num">Retail Price</th>
				</tr>
			</thead>
			<tbody>
				<?php $i = 1; foreach ($results as $p) {
					$cat = !empty($p->category_name) ? $p->category_name : '—';
					$wholesale = isset($p->wholesale_price) ? (float) $p->wholesale_price : 0;
					$retail = isset($p->retail_price) ? (float) $p->retail_price : 0;
				?>
				<tr>
					<td class="num"><?php echo $i; ?></td>
					<td class="name"><?php echo htmlspecialchars($p->name); ?></td>
					<td class="cat"><?php echo htmlspecialchars($cat); ?></td>
					<?php if ($show_wholesale) { ?>
					<td class="num"><?php echo htmlspecialchars($currency) . ' ' . number_format($wholesale, 2); ?></td>
					<?php } ?>
					<td class="price"><?php echo htmlspecialchars($currency) . ' ' . number_format($retail, 2); ?></td>
				</tr>
				<?php $i++; } ?>
			</tbody>
		</table>
		<?php } else { ?>
		<div class="no-items">No products found.</div>
		<?php } ?>

		<div class="footer">
			<div class="thanks">Thank you for your business</div>
			<div class="credit">Powered by <a href="https://salepoint.ng" target="_blank">Salepoint.ng</a> — a product of Mu'ammil Web Services, Katsina.</div>
		</div>
	</div>

	<script>
		window.onload = function () {
			setTimeout(function () { window.print(); }, 400);
		};
	</script>
</body>
</html>
