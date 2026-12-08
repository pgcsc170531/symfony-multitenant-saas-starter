<?php
    require_once 'includes/pos_tw_header.php';

    $outletData = $this->Constant_model->getDataOneColumn('outlets', 'status', '1');
?>
<div class="flex-1 overflow-y-auto">
	<div class="mx-auto max-w-4xl px-4 py-10">
		<h1 class="mb-10 text-center text-2xl font-bold uppercase tracking-wide text-gray-900"><?php echo $lang_choose_outlet; ?></h1>

		<?php
            $outletCount = count($outletData);
            if ($outletCount <= 1) {
                $outletGridClass = 'grid grid-cols-1 gap-5 mx-auto max-w-sm';
            } elseif ($outletCount === 2) {
                $outletGridClass = 'grid grid-cols-1 gap-5 sm:grid-cols-2 mx-auto max-w-2xl';
            } else {
                $outletGridClass = 'grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3';
            }
        ?>
		<div class="<?php echo $outletGridClass; ?>">
			<?php foreach ($outletData as $o) { ?>
				<a href="<?=base_url()?>pos/updateOwnerOutlet?outlet_id=<?php echo $o->id; ?>" class="group">
					<div class="flex h-full flex-col items-center rounded-xl border border-gray-200 bg-white p-6 shadow-sm transition group-hover:-translate-y-0.5 group-hover:border-gray-400 group-hover:shadow-md">
						<div class="mb-4 flex h-14 w-14 items-center justify-center rounded-full bg-accent text-2xl font-bold text-white">
							<?php echo mb_substr($o->name, 0, 1, 'UTF-8'); ?>
						</div>
						<h3 class="text-center text-lg font-semibold leading-snug text-gray-900"><?php echo $o->name; ?></h3>
						<p class="mt-3 text-center text-sm text-gray-500"><?php echo $lang_address; ?>: <?php echo $o->address; ?></p>
						<p class="mt-1 text-center text-sm text-gray-500"><?php echo $lang_telephone; ?>: <?php echo $o->contact_number; ?></p>
					</div>
				</a>
			<?php } ?>
		</div>

		<?php if (count($outletData) === 0) { ?>
			<p class="mt-10 text-center text-sm text-gray-400"><?php echo $this->lang->line('no_records'); ?></p>
		<?php } ?>
	</div>
</div>

</body>
</html>