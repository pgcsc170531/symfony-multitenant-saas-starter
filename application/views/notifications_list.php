<?php
    require_once 'includes/tailwind_header.php';
    require_once 'includes/alert.php';
?>
<div class="w-full">
	<div class="mb-6 flex flex-wrap items-center justify-between gap-3">
		<h1 class="text-2xl font-semibold text-gray-900"><?php echo $this->lang->line('business_notifications'); ?></h1>
		<a href="<?=base_url()?>notification/mark_all_read" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50"><?php echo $this->lang->line('mark_all_read'); ?></a>
	</div>

	<div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
		<ul class="divide-y divide-gray-100">
		<?php if (count($notifications) > 0) {
            foreach ($notifications as $n) {
                $read = ($n->is_read == 1); ?>
			<li class="flex items-start gap-3 px-4 py-3 <?php echo $read ? 'opacity-60' : ''; ?>">
				<span class="mt-1.5 inline-block h-2 w-2 flex-shrink-0 rounded-full <?php echo $read ? 'bg-gray-300' : 'bg-blue-500'; ?>"></span>
				<div class="min-w-0 flex-1">
					<div class="flex flex-wrap items-center justify-between gap-2">
						<p class="text-sm font-medium text-gray-900"><?php echo $n->title; ?></p>
						<span class="text-xs text-gray-400"><?php echo date('d M Y, h:i A', strtotime($n->created_datetime)); ?></span>
					</div>
					<?php if (!empty($n->message)) { ?><p class="mt-0.5 text-sm text-gray-500"><?php echo $n->message; ?></p><?php } ?>
					<?php if (!empty($n->link)) { ?><a href="<?php echo $n->link; ?>" class="mt-1 inline-block text-xs font-medium text-accent hover:text-accent-dark"><?php echo $this->lang->line('view'); ?> →</a><?php } ?>
				</div>
			</li>
		<?php }
        } else { ?>
			<li class="px-4 py-10 text-center text-gray-400"><?php echo $this->lang->line('no_records'); ?></li>
		<?php } ?>
		</ul>
	</div>
</div>

<?php
    require_once 'includes/tailwind_footer.php';
?>
