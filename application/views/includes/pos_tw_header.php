<?php
    $user_id = $this->session->userdata('user_id');
    if (empty($user_id)) {
        redirect(base_url(), 'refresh');
    }

    $settingResult = $this->db->get_where('site_setting');
    $settingData = $settingResult->row();
    $setting_site_name = $settingData->site_name;

    // "Always online" deployment (db_upgrade_033). Set by the controller; the
    // !empty() also tolerates an unset variable in any other view that reuses
    // this header (defaults to the normal, offline-capable behaviour).
    $pos_always_online = !empty($pos_always_online);

    // The help icon below needs the manual resolver. Every controller already
    // loads the url helper, this one is specific to the in-app manual.
    $this->load->helper('help');
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<title><?php echo APP_BRAND; ?></title>

	<!-- Application icons: the Salepoint S (tools/make-icons.ps1). Deliberately
	     OUTSIDE the offline check below - a tab icon is not an offline feature, and
	     it must be right whether or not the PWA is enabled. -->
	<link rel="icon" href="<?=base_url()?>favicon.ico" sizes="32x32" />
	<link rel="icon" href="<?=base_url()?>assets/img/logo/favicon.svg" type="image/svg+xml" />
	<link rel="icon" href="<?=base_url()?>assets/img/logo/favicon.png" type="image/png" sizes="64x64" />
	<link rel="apple-touch-icon" href="<?=base_url()?>apple-touch-icon.png" />

	<?php if (empty($offline_enabled)) { ?>
	<!--
	     The offline feature is switched OFF on this installation, so any service
	     worker installed by an EARLIER deployment must go — it would keep serving
	     the cached POS page (with the offline engine inside it) every time the
	     network drops. We unregister it and delete its caches, then reload once.

	     Since db_upgrade_039 this purge is tied to "engine not loaded", NOT to
	     the local-host deployment mode: a localhost / LAN install keeps fast load
	     and only stops QUEUEING sales (site_setting.pos_offline_sales). Tearing
	     the worker down there would delete the very speed the shop wants.

	     Guarded with sessionStorage so the reload cannot loop, and wrapped so a
	     browser with storage blocked simply skips it.
	-->
	<script>
		window.POS_ALWAYS_ONLINE = true;
		(function () {
			try {
				if (!('serviceWorker' in navigator)) { return; }
				if (sessionStorage.getItem('pos_sw_purged') === '1') { return; }
				navigator.serviceWorker.getRegistrations().then(function (regs) {
					if (!regs || !regs.length) {
						sessionStorage.setItem('pos_sw_purged', '1');
						return;
					}
					Promise.all(regs.map(function (r) { return r.unregister(); })).then(function () {
						if (!('caches' in window)) { return null; }
						return caches.keys().then(function (keys) {
							return Promise.all(keys.map(function (k) { return caches.delete(k); }));
						});
					}).then(function () {
						sessionStorage.setItem('pos_sw_purged', '1');
						// One reload, so this page stops being controlled by the worker.
						location.reload();
					});
				})['catch'](function () { /* nothing we can do; stay online-only */ });
			} catch (e) { /* storage blocked: skip the purge rather than risk a loop */ }
		})();
	</script>
	<?php } ?>

	<?php if (!empty($offline_enabled)) { ?>
	<!-- Offline POS (PWA). A service worker needs a secure context, so on plain
	     http the manifest is simply ignored and nothing else changes.
	     Named .json (not .webmanifest) because Apache has no MIME mapping for
	     .webmanifest and serves it with NO Content-Type, which Chrome rejects. -->
	<link rel="manifest" href="<?=base_url()?>manifest.json" />
	<meta name="theme-color" content="#111827" />
	<!-- iOS ignores the manifest for the home-screen label and uses this meta tag
	     instead, falling back to <title>. Both are now APP_BRAND, so an installed
	     device reads "Salepoint" rather than the client's business name. -->
	<meta name="apple-mobile-web-app-title" content="<?php echo APP_BRAND; ?>" />
	<?php } ?>
	<link rel="stylesheet" href="<?=base_url()?>assets/css/tailwind.build.css?v=<?php echo @filemtime(FCPATH.'assets/css/tailwind.build.css'); ?>">
        <?php
            // The accent tokens (bg-accent / hover:bg-accent-dark / text-accent).
            // The app shell included this and the POS did not, so every accent
            // control here rendered white-on-nothing while the rest of the app
            // was coloured.
            $primary_color = isset($settingData->primary_color) ? $settingData->primary_color : '#0F766E';
            require __DIR__ . '/theme_tokens.php';
        ?>
	<style>
		[x-cloak]{display:none!important}
		/* ---- POS themes ------------------------------------------------------
   Five themes a cashier can tell apart at a glance:
     light    white cards on a pale slate page
     dim      the same layout in low-glare slate (darker page, grey cards)
     dark     navy charcoal
     midnight near-black
     sepia    warm paper
   `light` and `dim` used to share both colours, so switching looked broken.
--------------------------------------------------------------------- */
                body:not([data-theme]),
                body[data-theme="light"]{background:#f1f5f9!important;color:#0f172a!important}
                body:not([data-theme]) .bg-white,
                body[data-theme="light"] .bg-white{background:#ffffff!important;color:#111827!important}

                body[data-theme="dim"]{background:#cbd5e1!important;color:#1e293b!important}
                body[data-theme="dim"] .bg-white{background:#e2e8f0!important;color:#0f172a!important;border-color:#94a3b8!important}
                body[data-theme="dim"] .bg-gray-100,
                body[data-theme="dim"] .bg-gray-50{background:#dbe3ec!important}
                body[data-theme="dim"] .text-gray-900,
                body[data-theme="dim"] .text-gray-800{color:#0f172a!important}
                body[data-theme="dim"] .text-gray-700,
                body[data-theme="dim"] .text-gray-600,
                body[data-theme="dim"] .text-gray-500{color:#334155!important}
                body[data-theme="dim"] .text-gray-400{color:#64748b!important}
                body[data-theme="dim"] .border-gray-200,
                body[data-theme="dim"] .border-gray-300,
                body[data-theme="dim"] .border-gray-400{border-color:#94a3b8!important}
                body[data-theme="dim"] .divide-gray-100 > :not([hidden]) ~ :not([hidden]){border-color:#b6c2d1!important}
                body[data-theme="dim"] input,
                body[data-theme="dim"] select,
                body[data-theme="dim"] textarea{background:#f8fafc!important;color:#0f172a!important;border-color:#94a3b8!important}
                body[data-theme="dark"]{background:#0f172a!important;color:#e2e8f0!important}
		body[data-theme="dark"] .bg-white{background:#1e293b!important;color:#e2e8f0!important;border-color:#334155!important}
		body[data-theme="dark"] .bg-gray-100,
		body[data-theme="dark"] .bg-gray-50{background:#1e293b!important}
		body[data-theme="dark"] .text-gray-900,
		body[data-theme="dark"] .text-gray-700,
		body[data-theme="dark"] .text-gray-600,
		body[data-theme="dark"] .text-gray-500{color:#cbd5e1!important}
		body[data-theme="dark"] .text-gray-800{color:#f1f5f9!important}
		body[data-theme="dark"] .text-gray-400{color:#94a3b8!important}
		body[data-theme="dark"] .text-sky-800{color:#7dd3fc!important}
		body[data-theme="dark"] .border-gray-200,
		body[data-theme="dark"] .border-gray-300,
		body[data-theme="dark"] .border-gray-400{border-color:#334155!important}
		body[data-theme="dark"] .divide-gray-100 > :not([hidden]) ~ :not([hidden]){border-color:#334155!important}
		body[data-theme="dark"] .hover\:bg-sky-50:hover{background:#334155!important}
		body[data-theme="dark"] .bg-yellow-100{background:#78350f!important;color:#fde68a!important}
		body[data-theme="dark"] input,body[data-theme="dark"] select,body[data-theme="dark"] textarea{background:#0f172a!important;color:#e2e8f0!important;border-color:#475569!important}
		body[data-theme="midnight"]{background:#020617!important;color:#cbd5e1!important}
		body[data-theme="midnight"] .bg-white{background:#0f172a!important;color:#cbd5e1!important;border-color:#1e293b!important}
		body[data-theme="midnight"] .bg-gray-100,
		body[data-theme="midnight"] .bg-gray-50{background:#0f172a!important}
		body[data-theme="midnight"] .text-gray-900,
		body[data-theme="midnight"] .text-gray-700,
		body[data-theme="midnight"] .text-gray-600,
		body[data-theme="midnight"] .text-gray-500{color:#94a3b8!important}
		body[data-theme="midnight"] .text-gray-800{color:#e2e8f0!important}
		body[data-theme="midnight"] .text-gray-400{color:#64748b!important}
		body[data-theme="midnight"] .text-sky-800{color:#7dd3fc!important}
		body[data-theme="midnight"] .border-gray-200,
		body[data-theme="midnight"] .border-gray-300,
		body[data-theme="midnight"] .border-gray-400{border-color:#1e293b!important}
		body[data-theme="midnight"] .divide-gray-100 > :not([hidden]) ~ :not([hidden]){border-color:#1e293b!important}
		body[data-theme="midnight"] .hover\:bg-sky-50:hover{background:#1e293b!important}
		body[data-theme="midnight"] .bg-yellow-100{background:#78350f!important;color:#fde68a!important}
		body[data-theme="midnight"] input,body[data-theme="midnight"] select,body[data-theme="midnight"] textarea{background:#020617!important;color:#cbd5e1!important;border-color:#1e293b!important}
		body[data-theme="sepia"]{background:#e8dfc8!important;color:#3f3a2e!important}
		body[data-theme="sepia"] .bg-white{background:#f7efdd!important;color:#3f3a2e!important;border-color:#d8cba9!important}
		body[data-theme="sepia"] .bg-gray-100,
		body[data-theme="sepia"] .bg-gray-50{background:#eee5d0!important}
		body[data-theme="sepia"] .text-gray-900,
		body[data-theme="sepia"] .text-gray-700,
		body[data-theme="sepia"] .text-gray-600,
		body[data-theme="sepia"] .text-gray-500{color:#4a4435!important}
		body[data-theme="sepia"] .text-gray-400{color:#7a705a!important}
		body[data-theme="sepia"] .border-gray-200,
		body[data-theme="sepia"] .border-gray-300,
		body[data-theme="sepia"] .border-gray-400{border-color:#d8cba9!important}
		body[data-theme="sepia"] .divide-gray-100 > :not([hidden]) ~ :not([hidden]){border-color:#d8cba9!important}
		body[data-theme="sepia"] input,body[data-theme="sepia"] select,body[data-theme="sepia"] textarea{background:#f7efdd!important;color:#3f3a2e!important;border-color:#c9b98f!important}
		/* ---- Mobile-safe POS shell ----------------
		   100vh is taller than the visible area on phones (the browser URL bar is
		   included), which pushes the totals + Cancel/Hold/Payment buttons off the
		   screen. 100dvh tracks the real visible height. Older browsers keep 100vh. */
		.pos-shell{height:100vh;max-height:100vh;height:100dvh;max-height:100dvh;padding-bottom:env(safe-area-inset-bottom)}
		/* Never let the POS page grow wider than the device */
		html,body{max-width:100%;overflow-x:hidden;overscroll-behavior-x:none}
		/* Tame long unbroken product names inside the phone-width cart rows */
		.pos-cart-row{overflow-wrap:anywhere}
	</style>
	<?php
        /*
         * LOAD ORDER MATTERS. Alpine 3 starts the moment its own script runs
         * (document.readyState is already "interactive" for deferred scripts),
         * so it initialises x-data components BEFORE any deferred script that
         * comes after it has executed. Everything Alpine's init() needs must
         * therefore be loaded FIRST — including window.PosOffline.
         */
    ?>
	<?php require __DIR__ . '/error_lang.php'; ?>
	<script defer src="<?=base_url()?>assets/js/kyahi.js?v=<?php echo @filemtime(FCPATH.'assets/js/kyahi.js'); ?>"></script>
	<?php if (!empty($offline_enabled)) { ?>
	<?php /* Versioned by mtime, like every other asset here: a hard-coded
   ?v=8 meant a shipped engine fix never reached the tills that already
   had the old file cached — the one place that must never happen. */ ?>
    <script defer src="<?=base_url()?>assets/js/pos-offline.js?v=<?php echo @filemtime(FCPATH.'assets/js/pos-offline.js'); ?>"></script>
	<?php } ?>
	<script defer src="<?=base_url()?>assets/js/alpine.min.js"></script>
    <meta name="csrf-token" content="<?php echo $this->security->get_csrf_hash(); ?>" />
    <script src="<?=base_url()?>assets/js/csrf.js?v=<?php echo @filemtime(FCPATH.'assets/js/csrf.js'); ?>"></script>
</head>
<body class="pos-shell flex flex-col overflow-hidden bg-gray-100 text-gray-900 antialiased">
	<script>
		(function(){
			function setTheme(t){document.body.setAttribute('data-theme', t);try{localStorage.setItem('pos_theme', t);}catch(e){}var s=document.getElementById('posThemeSel');if(s)s.value=t;}
			var saved=null;try{saved=localStorage.getItem('pos_theme');}catch(e){}
			if(saved)setTheme(saved);
			window.setTheme=setTheme;
		})();
	</script>
	<?php if (!empty($offline_enabled)) { ?>
	<script>
		/*
		 * Status pill (§4.1). Reads the offline engine's state; it never decides
		 * anything itself. The wording is deliberately plain:
		 *   Online · Offline - N unsynced · N waiting to sync · Sync error - N
		 *
		 * It is also allowed to get out of the way, because a cashier who has read
		 * "Offline - 3 unsynced" does not need to read it again on every reload:
		 *
		 *   full sentence  --10 s-->  chip [3] [x]  --x-->  nothing for 15 min
		 *
		 * Rules that keep the dismissing honest:
		 *   • It never disappears completely on its own — it shrinks to the count,
		 *     which still opens with one tap. Only the cashier's x hides it.
		 *   • A dismissal is stored in localStorage (survives the reload the
		 *     cashier does after a hang) and lasts 15 minutes of REAL time, kept
		 *     by a ticker so it expires on an idle till, not only on reload.
		 *   • A sync ERROR overrides the dismissal: the count not moving is
		 *     expected, a failure is news. Same for going from clean to unsynced.
		 *   • The dismissal dies the moment the queue drains — there is then
		 *     nothing to stay quiet about.
		 */
		function offlinePill() {
			return {
				status: 'online',
				pending: 0,
				failed: 0,
				// The engine's own explanation of the last failure. Shown as the
				// pill's tooltip so a server fault is visible on the till itself
				// instead of only in the browser console.
				message: '',
				// Only meaningful on a real POS screen: the outlet chooser shares
				// this header but has no till, catalogue or queue.
				active: !!(window.POS && window.POS.outlet),

				expanded: false,
				snoozedUntil: 0,
				collapseTimer: null,
				COLLAPSE_MS: 10000,
				SNOOZE_MS: 900000,
				STORE_KEY: 'pos_pill_snoozed_until',

				get hasNews() { return this.pending > 0 || this.status !== 'online'; },
				get snoozed() { return this.snoozedUntil > 0; },

				init() {
					try {
						const saved = parseInt(localStorage.getItem(this.STORE_KEY) || '0', 10);
						if (saved > Date.now()) { this.snoozedUntil = saved; }
						else if (saved) { localStorage.removeItem(this.STORE_KEY); }
					} catch (e) { /* private mode: never remember, never break */ }

					if (!window.PosOffline) { return; }
					const apply = (s) => {
						const wasStatus = this.status;
						const wasPending = this.pending;
						this.status = s.status;
						this.pending = s.pending;
						this.failed = s.failed;
						this.message = s.message || '';
						// "News" is a change of state or the first queued sale — not
						// every heartbeat, which would re-open what the cashier closed.
						const fresh = s.status !== wasStatus || (wasPending === 0 && this.pending > 0);
						this.settle(fresh, s.status === 'error' && wasStatus !== 'error');
					};
					apply(window.PosOffline.state());
					window.PosOffline.on('state', apply);
					window.PosOffline.on('queue', apply);

					// Real 15 minutes, even if nobody reloads.
					setInterval(() => {
						if (this.snoozedUntil && Date.now() >= this.snoozedUntil) {
							this.clearSnooze();
							if (this.hasNews) { this.expand(); }
						}
					}, 15000);
				},

				/* Decide what the pill should be doing right now. `fresh` = something
				 * actually changed, `newError` = a sync failure just happened. */
				settle(fresh, newError) {
					if (!this.hasNews) {
						this.stopTimer();
						this.expanded = false;
						this.clearSnooze();
						return;
					}
					if (newError) { this.clearSnooze(); this.expand(); return; }
					if (this.snoozed) { return; }
					if (fresh) { this.expand(); }
				},

				expand() {
					this.clearSnooze();
					this.expanded = true;
					this.startTimer();
				},

				collapse() {
					this.stopTimer();
					this.expanded = false;
				},

				/* The x. Silent for 15 minutes, and remembered across reloads. */
				dismiss() {
					this.stopTimer();
					this.expanded = false;
					this.snoozedUntil = Date.now() + this.SNOOZE_MS;
					try { localStorage.setItem(this.STORE_KEY, String(this.snoozedUntil)); } catch (e) {}
				},

				clearSnooze() {
					if (!this.snoozedUntil) { return; }
					this.snoozedUntil = 0;
					try { localStorage.removeItem(this.STORE_KEY); } catch (e) {}
				},

				startTimer() {
					this.stopTimer();
					this.collapseTimer = setTimeout(() => {
						this.collapseTimer = null;
						this.expanded = false;
					}, this.COLLAPSE_MS);
				},

				stopTimer() {
					if (this.collapseTimer) { clearTimeout(this.collapseTimer); this.collapseTimer = null; }
				},

				/* The chip: the count when there is one, otherwise the state word. */
				short() {
					if (this.pending > 0) { return String(this.pending); }
					if (this.status === 'syncing') { return '\u21bb'; }
					return this.label();
				},
				label() {
					if (this.status === 'offline') {
						return this.pending > 0 ? 'Offline \u2014 ' + this.pending + ' unsynced' : 'Offline';
					}
					if (this.status === 'syncing') { return 'Syncing ' + this.pending + '\u2026'; }
					if (this.status === 'error') { return 'Sync error \u2014 ' + (this.failed || this.pending) + ' failed'; }
					return this.pending > 0 ? this.pending + ' waiting to sync' : 'Online';
				},
				colour() {
					if (this.status === 'offline') { return 'bg-amber-500 text-white'; }
					if (this.status === 'syncing') { return 'bg-sky-600 text-white'; }
					if (this.status === 'error') { return 'bg-red-700 text-white'; }
					if (this.pending > 0) { return 'bg-amber-500 text-white'; }
					return 'bg-green-700 text-white';
				},
				dot() {
					if (this.status === 'online' && this.pending === 0) { return 'bg-green-300'; }
					if (this.status === 'syncing') { return 'bg-sky-200'; }
					if (this.status === 'error') { return 'bg-red-300'; }
					return 'bg-amber-200';
				}
			};
		}

		/* Register the service worker. Secure context only (https / localhost). */
		window.addEventListener('load', function () {
			if (!('serviceWorker' in navigator)) { return; }
			if (!window.isSecureContext) {
				console.warn('Offline POS needs HTTPS for a service worker. The till will still queue sales in this tab.');
				return;
			}
			navigator.serviceWorker.register('<?=base_url()?>sw.js').catch(function () { /* harmless */ });
		});
	</script>
	<?php } ?>
	<nav class="sticky top-0 z-30 flex flex-nowrap items-center justify-between gap-x-1 bg-gray-900 px-2 py-1.5 text-white shadow sm:gap-x-2 sm:px-4 sm:py-2.5">
		<a href="<?=base_url()?>dashboard" class="max-w-[42%] truncate text-xs font-semibold sm:max-w-none sm:text-sm"><?php echo $setting_site_name; ?></a>
		<div class="flex flex-wrap items-center justify-end gap-1 sm:gap-2">
			<?php if (!empty($offline_enabled) && (!isset($pos_queue_sales) || !empty($pos_queue_sales))) { ?>
			<!-- Status pill (§4.1). It is the ONLY new thing the cashier sees.
			     Automatic: there is no switch to forget.
			     Hidden when this deployment cannot queue sales: on a local/LAN server
			     there is no sync state to report at all (db_upgrade_039). -->
			<?php $lang_dismiss = $this->lang->line('dismiss') ?: 'Dismiss';
				  $lang_sync_status = $this->lang->line('sync_status') ?: 'Sync status'; ?>
			<div x-data="offlinePill()" x-show="active" x-cloak class="whitespace-nowrap">
				<!-- Collapsed: the count, and the x set apart from it (gap-2) so a
				     thumb cannot hit the wrong one. -->
				<div x-show="!expanded && !snoozed" class="flex items-center gap-2">
					<button type="button" @click="expand()"
						class="inline-flex items-center gap-1 rounded-full px-2 py-1 text-[10px] font-semibold sm:text-xs"
						:class="colour()"
						:title="message ? message : label()">
						<span :class="dot()" class="inline-block h-2 w-2 shrink-0 rounded-full"></span>
						<span x-text="short()"></span>
					</button>
					<button type="button" @click="dismiss()" aria-label="<?php echo htmlspecialchars($lang_dismiss, ENT_QUOTES); ?>"
						title="<?php echo htmlspecialchars($lang_dismiss, ENT_QUOTES); ?>"
						class="rounded-full px-1.5 py-0.5 text-xs font-bold leading-none text-gray-300 hover:bg-gray-800 hover:text-white">&times;</button>
				</div>
				<!-- Expanded: the full sentence, for the first 30 seconds. Tapping it
				     collapses early — the same thing the timer would have done. -->
				<div x-show="expanded && !snoozed" x-cloak class="flex items-center gap-2">
					<button type="button" @click="collapse()"
						class="inline-flex items-center gap-1 rounded-full px-2 py-1 text-[10px] font-semibold sm:text-xs"
						:class="colour()"
						:title="message ? message : '<?php echo htmlspecialchars($lang_sync_status, ENT_QUOTES); ?>'">
						<span :class="dot()" class="inline-block h-2 w-2 shrink-0 rounded-full"></span>
						<span x-text="label()"></span>
					</button>
					<button type="button" @click="dismiss()" aria-label="<?php echo htmlspecialchars($lang_dismiss, ENT_QUOTES); ?>"
						title="<?php echo htmlspecialchars($lang_dismiss, ENT_QUOTES); ?>"
						class="rounded-full px-1.5 py-0.5 text-xs font-bold leading-none text-gray-300 hover:bg-gray-800 hover:text-white">&times;</button>
				</div>
			</div>
			<?php } ?>
			<select id="posThemeSel" onchange="setTheme(this.value)" title="Theme"
				class="w-[4.6rem] rounded-md border border-gray-600 bg-gray-800 px-1 py-1 text-[10px] text-gray-200 focus:outline-none sm:w-auto sm:px-2 sm:py-1.5 sm:text-xs">
				<option value="light">Light</option>
				<option value="dim">Dim</option>
				<option value="dark">Dark</option>
				<option value="midnight">Midnight</option>
				<option value="sepia">Sepia</option>
			</select>
			<button type="button" onclick="window.dispatchEvent(new CustomEvent('pos-modal',{detail:'hold'}))"
				class="whitespace-nowrap rounded-md bg-red-700 px-2 py-1 text-[11px] font-medium text-white hover:bg-red-600 sm:px-3 sm:py-1.5 sm:text-xs"><?php echo $this->lang->line('opened_hold'); ?></button>
			<button type="button" onclick="window.dispatchEvent(new CustomEvent('pos-modal',{detail:'today'}))"
				class="hidden whitespace-nowrap rounded-md bg-green-600 px-2 py-1 text-[11px] font-medium text-white hover:bg-green-500 sm:inline-block sm:px-3 sm:py-1.5 sm:text-xs"><?php echo $this->lang->line('today_sales'); ?></button>
			<div class="relative" x-data="{ open: false }">
				<button type="button" @click="open = !open"
					class="whitespace-nowrap rounded-md bg-gray-800 px-2 py-1 text-[11px] font-medium text-white hover:bg-gray-700 sm:px-3 sm:py-1.5 sm:text-xs"><span class="sm:hidden"><?php echo $this->lang->line('print'); ?></span><span class="hidden sm:inline"><?php echo $this->lang->line('print_sales_report'); ?></span></button>
				<div x-show="open" x-cloak @click.outside="open = false" class="absolute right-0 z-40 mt-1 w-44 rounded-lg border border-gray-200 bg-white py-1 text-gray-900 shadow-lg">
					<a href="<?=base_url()?>dailyreport/sales_slip?detail=0" target="_blank" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100"><?php echo $this->lang->line('summary_only'); ?></a>
					<a href="<?=base_url()?>dailyreport/sales_slip?detail=1" target="_blank" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100"><?php echo $this->lang->line('with_items'); ?></a>
				</div>
			</div>
			<a href="<?=base_url()?>dashboard" class="hidden rounded-md px-3 py-1.5 text-sm text-gray-200 hover:bg-gray-800 sm:inline-block"><?php echo $this->lang->line('dashboard'); ?></a>
			<!-- Help for this screen (the POS guide). Same helper as the back-office
			     header, so both land on the page written for this route. -->
			<a href="<?php echo help_url(help_slug_for('pos', 'index'), array('from' => current_url())); ?>"
				title="<?php echo $this->lang->line('help_for_this_page'); ?>"
				class="hidden rounded-md px-2 py-1 text-[11px] text-gray-200 hover:bg-gray-800 sm:inline-block sm:px-2.5 sm:py-1.5 sm:text-sm">
				<svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 sm:h-5 sm:w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
			</a>
			<a href="<?=base_url()?>auth/logout" class="whitespace-nowrap rounded-md bg-gray-800 px-2 py-1 text-[11px] hover:bg-gray-700 sm:px-3 sm:py-1.5 sm:text-sm"><?php echo $this->lang->line('logout'); ?></a>
		</div>
	</nav>
