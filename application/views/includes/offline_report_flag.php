<?php
/**
 * The daily report's sync flag (§4A).
 * ============================================================================
 * Shown on screen AND in print — a printed report without this line becomes a
 * false record, because a late offline sync will silently change the figures
 * afterwards (there is no day-closing step in this system).
 *
 * Honest by design: it warns about uncertainty, it does not pretend to measure
 * it. Read docs/OFFLINE_POS_PROPOSAL.md §4A.1.
 *
 * Expects: $offline_status  (from Offline_model::report_status())
 * ============================================================================
 */
    if (!isset($offline_status) || !is_array($offline_status) || empty($offline_status['available'])) {
        return;
    }

    $verified     = !empty($offline_status['verified']);
    $messages     = isset($offline_status['messages']) ? $offline_status['messages'] : array();
    $stale        = isset($offline_status['stale']) ? $offline_status['stale'] : array();
    $pending      = isset($offline_status['pending']) ? $offline_status['pending'] : array();
    $pending_total = isset($offline_status['pending_total']) ? (int) $offline_status['pending_total'] : 0;
    $late_count   = isset($offline_status['late_count']) ? (int) $offline_status['late_count'] : 0;
    $offline_count = isset($offline_status['offline_count']) ? (int) $offline_status['offline_count'] : 0;

    $lang_verified     = $this->lang->line('offline_report_verified');
    $lang_not_verified = $this->lang->line('offline_report_not_verified');
    $lang_generated    = $this->lang->line('offline_report_generated');
    $lang_devices      = $this->lang->line('offline_devices');
    $lang_pending      = $this->lang->line('offline_pending_count');
    $lang_last_seen    = $this->lang->line('offline_last_seen');
    $lang_never        = $this->lang->line('never');
    // The money on a device's queue, in the shop's own currency. Included from
    // controllers that pass a symbol and from ones that pass nothing, so resolve it
    // here instead of requiring every caller to remember.
    if (!isset($currency) || !is_string($currency) || $currency === '') {
        $currency = $this->Constant_model->currency_symbol();
    }
    $lang_oldest       = $this->lang->line('offline_oldest_pending');
    $lang_dismiss      = $this->lang->line('dismiss') ?: 'Dismiss';

    // What the collapsed chip says. The money matters more than the count (a day
    // short by 900 and a day short by 90,000 read the same as "3 sales"), so it is
    // summed from the per-device rows that are already on the page.
    $flag_money = 0.0;
    foreach ($pending as $p_row) {
        if (isset($p_row->pending_total)) {
            $flag_money += (float) $p_row->pending_total;
        }
    }
    $flag_count = $pending_total > 0 ? $pending_total : count($stale);
    $flag_chip  = array();
    if ($flag_count > 0) {
        $flag_chip[] = (string) (int) $flag_count;
    }
    if ($flag_money > 0) {
        $flag_chip[] = trim($currency . ' ' . number_format($flag_money, 2));
    }
    $flag_chip = implode(' · ', $flag_chip);
?>

<style>
	[x-cloak] { display: none !important; }
	/* Paper keeps the whole warning: a printed report that says "3" instead of
	   naming the tills would be a worse record than no flag at all. */
	@media print {
		.offline-flag-collapsed { display: none !important; }
		.offline-flag-expanded { display: block !important; }
	}
</style>
<script>
	/*
	 * The sync flag is a warning, not a decoration, so it is allowed to get out of
	 * the way without ever being able to lie:
	 *
	 *   full card --10 s--> chip [⚠ 3 · NGN 4,500] [x] --x--> nothing for 15 min
	 *
	 * • The chip keeps the figure — only the cashier's x hides the card, and even
	 *   then the numbers are still on the page below it.
	 * • The x is remembered in localStorage (a reload is exactly when an admin
	 *   dismisses something) for 15 minutes of wall time, kept by a ticker.
	 * • If the situation got WORSE than when it was dismissed — more sales pending
	 *   or more late imports — the dismissal is ignored: that is new news.
	 * • Printing forces the full card back, whatever the screen was doing.
	 */
	function offlineFlagBanner() {
		return {
			expanded: true,
			snoozedUntil: 0,
			timer: null,
			COLLAPSE_MS: 10000,
			SNOOZE_MS: 900000,
			STORE_KEY: 'sp_offline_flag_snoozed',
			pending: <?php echo (int) $pending_total; ?>,
			late: <?php echo (int) $late_count; ?>,

			get snoozed() { return this.snoozedUntil > 0; },

			init() {
				try {
					const raw = localStorage.getItem(this.STORE_KEY);
					if (raw) {
						const v = JSON.parse(raw);
						const worse = this.pending > (v.pending || 0) || this.late > (v.late || 0);
						if (v.until > Date.now() && !worse) { this.snoozedUntil = v.until; }
						else { localStorage.removeItem(this.STORE_KEY); }
					}
				} catch (e) { /* private mode: never remember, never break */ }

				if (this.snoozed) { return; }
				this.startTimer();

				// Real 15 minutes, even if nobody reloads.
				setInterval(() => {
					if (this.snoozedUntil && Date.now() >= this.snoozedUntil) {
						this.clearSnooze();
						this.expand();
					}
				}, 15000);
			},

			expand() { this.clearSnooze(); this.expanded = true; this.startTimer(); },
			collapse() { this.stopTimer(); this.expanded = false; },
			dismiss() {
				this.stopTimer();
				this.expanded = false;
				this.snoozedUntil = Date.now() + this.SNOOZE_MS;
				try {
					localStorage.setItem(this.STORE_KEY, JSON.stringify({
						until: this.snoozedUntil,
						pending: this.pending,
						late: this.late
					}));
				} catch (e) {}
			},
			clearSnooze() {
				if (!this.snoozedUntil) { return; }
				this.snoozedUntil = 0;
				try { localStorage.removeItem(this.STORE_KEY); } catch (e) {}
			},
			startTimer() {
				this.stopTimer();
				this.timer = setTimeout(() => { this.timer = null; this.expanded = false; }, this.COLLAPSE_MS);
			},
			stopTimer() { if (this.timer) { clearTimeout(this.timer); this.timer = null; } }
		};
	}
</script>

<div x-data="offlineFlagBanner()" class="mb-4">
	<!-- Collapsed: the figure and the x, set apart so a thumb cannot pick wrong. -->
	<div x-show="!expanded && !snoozed" x-cloak class="offline-flag-collapsed flex items-center gap-2">
		<button type="button" @click="expand()" :title="'<?php echo htmlspecialchars($verified ? $lang_verified : $lang_not_verified, ENT_QUOTES); ?>'"
			class="inline-flex min-h-11 items-center gap-2 rounded-lg border px-3 text-xs font-semibold <?php echo $verified ? 'border-green-300 bg-green-50 text-green-800' : 'border-amber-400 bg-amber-50 text-amber-900'; ?>">
			<span><?php echo $verified ? '✔' : '⚠'; ?></span>
			<?php if ($flag_chip !== '') { ?>
			<span><?php echo htmlspecialchars($flag_chip); ?></span>
			<?php } ?>
		</button>
		<button type="button" @click="dismiss()" aria-label="<?php echo htmlspecialchars($lang_dismiss, ENT_QUOTES); ?>"
			title="<?php echo htmlspecialchars($lang_dismiss, ENT_QUOTES); ?>"
			class="inline-flex h-9 w-9 items-center justify-center rounded-full text-lg leading-none text-amber-900 hover:bg-amber-100">&times;</button>
	</div>

	<div x-show="expanded && !snoozed" class="offline-flag-expanded overflow-hidden rounded-xl border <?php echo $verified ? 'border-green-300 bg-green-50' : 'border-amber-400 bg-amber-50'; ?>">
	<div class="flex flex-wrap items-start gap-2 px-4 py-3">
		<span class="mt-0.5 text-lg"><?php echo $verified ? '✔' : '⚠'; ?></span>
		<div class="min-w-0 flex-1">
			<p class="text-sm font-semibold <?php echo $verified ? 'text-green-800' : 'text-amber-900'; ?>">
				<?php echo $verified ? $lang_verified : $lang_not_verified; ?>
			</p>

			<?php if (!$verified) { ?>
			<ul class="mt-1 space-y-0.5 text-xs leading-relaxed text-amber-900">
				<?php foreach ($messages as $m) {
					// A stale device is listed below with its exact last-seen time; this
					// message would name the same device twice.
					if (isset($m['type']) && $m['type'] === 'stale') { continue; }
					$text = $m['text'];
					if (!empty($m['args'])) {
						$text = vsprintf($text, $m['args']);
					}
				?>
				<li>• <?php echo htmlspecialchars($text); ?></li>
				<?php } ?>
				<?php foreach ($stale as $s) { ?>
				<li>• <?php echo htmlspecialchars(trim((string) $s->device_label)); ?> —
					<?php echo $lang_last_seen; ?>:
					<?php echo $s->last_seen_datetime ? htmlspecialchars($s->last_seen_datetime) : $lang_never; ?>
				</li>
				<?php } ?>
				<?php foreach ($pending as $p) { ?>
				<?php
				// HOW MUCH and FOR HOW LONG — "3 sales" does not tell a manager
				// whether the day is short by ₦900 or ₦90,000.
				$p_money = isset($p->pending_total) ? (float) $p->pending_total : 0.0;
				$p_oldest = isset($p->pending_oldest_datetime) ? (string) $p->pending_oldest_datetime : '';
				$p_wait = '';
				if ($p_oldest !== '' && $p_oldest !== '0000-00-00 00:00:00') {
					$mins = (int) floor((time() - strtotime($p_oldest)) / 60);
					$p_wait = $mins >= 60
						? intdiv($mins, 60) . 'h ' . ($mins % 60) . 'm'
						: max(0, $mins) . 'm';
				}
				?>
				<li>• <?php echo htmlspecialchars(trim((string) $p->device_label)); ?> —
					<?php echo $lang_pending; ?>: <?php echo (int) $p->pending_count; ?>
					<?php if ($p_money > 0) { ?>
						· <?php echo htmlspecialchars(trim($currency . ' ' . number_format($p_money, 2))); ?>
					<?php } ?>
					<?php if ($p_wait !== '') { ?>
						· <?php echo $lang_oldest; ?> <?php echo htmlspecialchars($p_wait); ?>
					<?php } ?>
				</li>
				<?php } ?>
			</ul>
			<?php /* What to DO about it. Without this line the flag is a complaint:
			         an admin stares at a stale till and reloads the page hoping it
			         changes. Nobody could tell from the screen that the till has to
			         open the POS again, or that a dead one must be retired. */ ?>
			<p class="mt-1.5 text-[11px] leading-relaxed text-amber-800">
				<?php echo htmlspecialchars($this->lang->line('offline_flag_how_to_clear') ?: ''); ?>
			</p>
			<?php } ?>

			<p class="mt-1 text-[11px] text-gray-600">
				<?php echo $lang_generated; ?> <?php echo date('H:i', time()); ?>
				<?php if ($offline_count > 0) { ?>
				 · <?php echo (int) $offline_count; ?> <?php echo $this->lang->line('offline_imports'); ?>
				<?php } ?>
				<?php if ($late_count > 0) { ?>
				· <?php echo (int) $late_count; ?> <?php echo $this->lang->line('offline_late_imports'); ?>
				<?php } ?>
				— <?php echo $this->lang->line('offline_figures_note'); ?>
			</p>
		</div>
		<div class="no-print flex shrink-0 items-center gap-2">
			<a href="<?=base_url()?>pos/devices" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-50">
				<?php echo $lang_devices; ?>
			</a>
			<?php /* x: settles to the chip for 15 minutes. Tapping the card itself
			         collapses it early — the same thing the 10-second timer does. */ ?>
			<button type="button" @click="dismiss()" aria-label="<?php echo htmlspecialchars($lang_dismiss, ENT_QUOTES); ?>"
				title="<?php echo htmlspecialchars($lang_dismiss, ENT_QUOTES); ?>"
				class="inline-flex h-8 w-8 items-center justify-center rounded-full text-lg leading-none text-amber-900 hover:bg-amber-100">&times;</button>
		</div>
	</div>
</div>
</div>
