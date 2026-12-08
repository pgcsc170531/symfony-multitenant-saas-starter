<?php
    require_once 'includes/tailwind_header.php';
?>
<div class="w-full">
	<!-- Manual header: what page you are on, how to get back, and how to print it -->
	<div class="mb-5 flex flex-wrap items-start justify-between gap-3">
		<div class="min-w-0">
			<div class="text-xs font-medium uppercase tracking-wide text-gray-400">
				<a href="<?=base_url()?>help" class="hover:text-gray-600"><?php echo $this->lang->line('help_centre'); ?></a>
				<?php if ($help_page) { ?>
				<span class="mx-1">/</span>
				<span class="text-gray-500"><?php echo html_escape($help_page['kind'] === 'playbook' ? $this->lang->line('help_playbooks') : $this->lang->line('help_screens')); ?></span>
				<?php } ?>
			</div>
			<h1 class="mt-1 truncate text-xl font-semibold text-gray-900"><?php echo html_escape($help_title); ?></h1>
			<?php if ($help_page && !empty($help_page['summary'])) { ?>
			<p class="mt-1 text-sm text-gray-500"><?php echo html_escape($help_page['summary']); ?></p>
			<?php } ?>
			<?php if ($help_page && !empty($help_page['fallback'])) { ?>
			<p class="mt-1 text-xs text-amber-700"><?php echo $this->lang->line('help_fallback_note'); ?></p>
			<?php } ?>
		</div>

		<div class="flex shrink-0 items-center gap-2">
			<a href="<?php echo html_escape($help_back); ?>"
				class="rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
				&larr; <?php echo $this->lang->line('help_back_to_app'); ?>
			</a>
			<button type="button" onclick="window.print()"
				class="rounded-lg bg-accent px-3 py-2 text-sm font-medium text-white hover:bg-accent-dark">
				<?php echo $this->lang->line('help_print'); ?>
			</button>
		</div>
	</div>

	<div class="grid grid-cols-1 gap-5 lg:grid-cols-4">
		<!-- Contents: only the pages this user is allowed to open -->
		<aside class="lg:col-span-1">
			<div class="rounded-xl border border-gray-200 bg-white p-3 shadow-sm">
				<form action="<?=base_url()?>help" method="get" class="mb-3">
					<input type="search" name="q" value="<?php echo html_escape($help_q); ?>"
						placeholder="<?php echo $this->lang->line('help_search_placeholder'); ?>"
						class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none" />
				</form>

				<?php if (!empty($help_nav['playbook'])) { ?>
				<div class="mb-3">
					<div class="mb-1 text-[11px] font-semibold uppercase tracking-wide text-gray-400"><?php echo $this->lang->line('help_playbooks'); ?></div>
					<ul class="space-y-0.5">
						<?php foreach ($help_nav['playbook'] as $slug => $p) { ?>
						<li>
							<a href="<?=base_url()?>help/<?php echo rawurlencode($slug); ?>"
								class="block truncate rounded px-2 py-1 text-sm <?php echo ($help_page && $help_page['slug'] === $slug) ? 'bg-gray-900 text-white' : 'text-gray-700 hover:bg-gray-100'; ?>">
								<?php echo html_escape($p['title']); ?>
							</a>
						</li>
						<?php } ?>
					</ul>
				</div>
				<?php } ?>

				<?php if (!empty($help_nav['screen'])) { ?>
				<div>
					<div class="mb-1 text-[11px] font-semibold uppercase tracking-wide text-gray-400"><?php echo $this->lang->line('help_screens'); ?></div>
					<ul class="max-h-[60vh] space-y-0.5 overflow-y-auto pe-1">
						<?php foreach ($help_nav['screen'] as $slug => $p) { ?>
						<li>
							<a href="<?=base_url()?>help/<?php echo rawurlencode($slug); ?>"
								class="block truncate rounded px-2 py-1 text-sm <?php echo ($help_page && $help_page['slug'] === $slug) ? 'bg-gray-900 text-white' : 'text-gray-700 hover:bg-gray-100'; ?>">
								<?php echo html_escape($p['title']); ?>
							</a>
						</li>
						<?php } ?>
					</ul>
				</div>
				<?php } ?>

				<?php if (empty($help_nav['screen']) && empty($help_nav['playbook'])) { ?>
				<p class="px-2 py-3 text-sm text-gray-400"><?php echo $this->lang->line('help_empty_index'); ?></p>
				<?php } ?>
			</div>
		</aside>

		<!-- Article -->
		<div class="lg:col-span-3">
			<article class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:p-7" id="help-article">
				<?php if ($help_q !== '') { ?>
					<h2 class="text-sm font-semibold text-gray-900">
						<?php echo $this->lang->line('help_results_for'); ?> &ldquo;<?php echo html_escape($help_q); ?>&rdquo;
					</h2>
					<?php if (empty($help_hits)) { ?>
					<p class="mt-3 text-sm text-gray-500"><?php echo $this->lang->line('help_no_results'); ?></p>
					<?php } else { ?>
					<ul class="mt-3 divide-y divide-gray-100">
						<?php foreach ($help_hits as $hit) { ?>
						<li class="py-2">
							<a href="<?=base_url()?>help/<?php echo rawurlencode($hit['slug']); ?>" class="text-sm font-medium text-teal-700 hover:text-teal-900">
								<?php echo html_escape($hit['title']); ?>
							</a>
							<p class="mt-0.5 text-xs leading-relaxed text-gray-500"><?php echo html_escape($hit['excerpt']); ?></p>
						</li>
						<?php } ?>
					</ul>
					<?php } ?>
				<?php } else { ?>
					<?php echo $help_html; ?>
				<?php } ?>
			</article>

			<p class="mt-3 text-center text-[11px] text-gray-400">
				<?php echo $this->lang->line('help_footer_hint'); ?>
			</p>
		</div>
	</div>
</div>

<style media="print">
	/* Printing a manual page: drop the app chrome, keep the article. */
	body aside, body header, #help-article + p { display: none !important; }
	body > div > div > div > article { border: 0 !important; box-shadow: none !important; padding: 0 !important; }
	.lg\:ps-64 { padding-inline-start: 0 !important; }
	.lg\:col-span-1 { display: none !important; }
</style>

<?php
    require_once 'includes/tailwind_footer.php';
?>
