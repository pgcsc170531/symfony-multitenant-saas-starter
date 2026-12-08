<?php
    require_once 'includes/tailwind_header.php';

    $singleOutletName = '';
    if ($user_role != '1') {
        $outletData = $this->Constant_model->getDataOneColumn('outlets', 'id', "$user_outlet");
        if (count($outletData) > 0) {
            $singleOutletName = $outletData[0]->name;
        }
    }
?>

<script src="<?=base_url()?>assets/js/chart.umd.min.js"></script>

<div class="w-full" x-data="pnlGraph()" x-init="load()">
	<div class="mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
		<h1 class="text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $lang_pnl; ?></h1>
		<?php if (!empty($singleOutletName)) { ?>
		<div class="text-sm font-semibold uppercase tracking-wide text-gray-500"><?php echo $singleOutletName; ?></div>
		<?php } ?>
	</div>

	<!-- Summary cards -->
	<div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $this->lang->line('revenue'); ?></div>
			<div class="mt-1 text-2xl font-bold text-gray-900">₦<span x-text="money(summary.revenue)"></span></div>
			<div class="text-xs text-gray-400"><?php echo $this->lang->line('last_12_months'); ?></div>
		</div>
		<div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-500"><?php echo $lang_expenses; ?></div>
			<div class="mt-1 text-2xl font-bold text-red-600">₦<span x-text="money(summary.expenses)"></span></div>
			<div class="text-xs text-gray-400"><?php echo $this->lang->line('last_12_months'); ?></div>
		</div>
		<div class="rounded-xl bg-accent p-4 text-white shadow-sm">
			<div class="text-xs font-medium uppercase tracking-wide text-white/80"><?php echo $this->lang->line('net_profit'); ?></div>
			<div class="mt-1 text-2xl font-bold">₦<span x-text="money(summary.net_profit)"></span></div>
			<div class="text-xs text-white/70"><?php echo $this->lang->line('last_12_months'); ?></div>
		</div>
	</div>

	<div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
		<div x-show="loading" class="py-10 text-center text-gray-400"><?php echo $this->lang->line('loading'); ?></div>
		<div x-show="!loading" x-cloak class="relative h-80 w-full">
			<canvas id="pnlChart"></canvas>
		</div>
		<div class="mt-4 text-sm text-gray-500"><?php echo $this->lang->line('pnl_formula'); ?></div>
	</div>
</div>

<script>
	function pnlGraph() {
		return {
			summary: { revenue: 0, expenses: 0, net_profit: 0 },
			loading: true,
			chart: null,
			async load() {
				this.loading = true;
				try {
					const res = await fetch('<?=base_url()?>pnl/pnl_graph_json', {
						headers: { 'X-Requested-With': 'XMLHttpRequest' }
					});
					const data = await res.json();
					if (data.success) {
						this.summary = data.data.summary || { revenue: 0, expenses: 0, net_profit: 0 };
						this.render(data.data);
					}
				} catch (e) { Kyahi.netError(e); }
				this.loading = false;
			},
			render(d) {
				const ctx = document.getElementById('pnlChart');
				if (this.chart) { this.chart.destroy(); }

				const datasets = [];
				const palette = ['#111827', '#2563eb', '#059669', '#d97706', '#7c3aed', '#db2777', '#0891b2', '#ea580c'];
				(d.series || []).forEach(function (s, i) {
					datasets.push({ type: 'bar', label: s.name + ' (<?php echo $this->lang->line('net_profit'); ?>)', data: s.data, backgroundColor: palette[i % palette.length], hoverBackgroundColor: palette[i % palette.length], borderRadius: 4, maxBarThickness: 34 });
				});
				(d.expense_series || []).forEach(function (s) {
					datasets.push({ type: 'line', label: s.name + ' (<?php echo $lang_expenses; ?>)', data: s.data, borderColor: '#ef4444', backgroundColor: '#ef4444', pointBackgroundColor: '#ef4444', pointBorderColor: '#ef4444', borderWidth: 2, borderDash: [6, 4], fill: false, tension: 0.3 });
				});

				this.chart = new Chart(ctx, {
					type: 'bar',
					data: {
						labels: d.labels,
						datasets: datasets
					},
					options: {
						responsive: true,
						maintainAspectRatio: false,
						plugins: {
							title: { display: true, text: '<?php echo $lang_monthly_pnl_by_outlets; ?>', font: { size: 15, weight: '600' }, color: '#374151' },
							legend: { position: 'bottom', display: window.innerWidth > 640, labels: { usePointStyle: true, boxWidth: 8 } },
							tooltip: {
								callbacks: {
									label: function (c) { return c.dataset.label + ': ₦' + Number(c.raw || 0).toLocaleString(); }
								}
							}
						},
						scales: {
							y: { beginAtZero: true, title: { display: true, text: '<?php echo $lang_profit_amount; ?> (₦)' }, grid: { color: '#f3f4f6' } },
							x: { grid: { display: false } }
						}
					}
				});
			},
			money(v) {
				return Number(v || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
			}
		};
	}
</script>

<?php
    require_once 'includes/alert.php';
    require_once 'includes/tailwind_footer.php';
?>