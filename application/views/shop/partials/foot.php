	<?php require_once APPPATH . 'views/includes/alert.php'; ?>

	<?php $notify_customer = function_exists('shop_customer_logged_in') && shop_customer_logged_in(); ?>

	<footer class="mt-10 border-t border-gray-200 bg-white/80 py-6 backdrop-blur">
		<div class="mx-auto max-w-6xl px-4 text-center">
			<p class="text-sm text-gray-500">
				Powered by <a href="https://salepoint.ng" target="_blank" rel="noopener" class="font-semibold text-gray-800 hover:underline">Salepoint.ng</a>
				&mdash; a product of Mu'ammil Web Services, Katsina.
			</p>
			<p class="mt-1 text-xs text-gray-400">Point of Sale &amp; Online Store software for your business.</p>
		</div>
	</footer>

	<script>
		function notifyPrompt() {
			return {
				show: false,
				init() {
					var dismissed = false;
					try { dismissed = localStorage.getItem('kyahi_shop_notify_prompt') === 'dismissed'; } catch (e) {}
					if (window.Notification && Notification.permission === 'default' && !dismissed) {
						this.show = true;
					}
				},
				enable() {
					if (!window.Notification) {
						this.show = false;
						if (window.Kyahi) { Kyahi.alert('error', 'Browser notifications are not supported on this connection (they require HTTPS or localhost).'); }
						return;
					}

					var done = function (perm) {
						this.show = false;
						try { localStorage.setItem('kyahi_shop_notify_prompt', 'dismissed'); } catch (e) {}
						if (perm === 'granted') {
							if (window.Kyahi) { Kyahi.alert('success', 'Thank you — notifications enabled.'); }
						} else if (perm === 'denied') {
							if (window.Kyahi) { Kyahi.alert('error', 'Notifications are blocked. Please allow them from the browser address bar (lock icon) to receive order updates.'); }
						}
					}.bind(this);

					try {
						var result = Notification.requestPermission();
						if (result && typeof result.then === 'function') {
							result.then(done);
						} else {
							Notification.requestPermission(done);
						}
					} catch (e) {
						this.show = false;
					}
				},
				dismiss() {
					this.show = false;
					try { localStorage.setItem('kyahi_shop_notify_prompt', 'dismissed'); } catch (e) {}
				}
			};
		}

		function notifBell() {
			return {
				open: false,
				unread: 0,
				notifications: [],
				init() { this.load(); },
				async load() {
					try {
						const res = await fetch('<?=base_url()?>shop/notifications_json', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
						const data = await res.json();
						if (data.success) {
							this.notifications = (data.data && data.data.notifications) ? data.data.notifications : [];
							this.unread = data.data.unread || 0;
						}
					} catch (e) {}
				},
				toggle() {
					this.open = !this.open;
					if (this.open) { this.load(); }
				},
				async markRead() {
					try {
						await fetch('<?=base_url()?>shop/mark_notifications_read', {
							method: 'POST',
							headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
							body: JSON.stringify({})
						});
						this.unread = 0;
						this.notifications = this.notifications.map(function (n) { n.read = true; return n; });
					} catch (e) {}
				},
				async markOne(n) {
					if (n.read) { return; }
					try {
						await fetch('<?=base_url()?>shop/mark_notification_read', {
							method: 'POST',
							headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
							body: JSON.stringify({ notification_id: n.id }),
							keepalive: true
						});
						n.read = true;
						this.unread = Math.max(0, this.unread - 1);
					} catch (e) {}
				}
			};
		}

		<?php if ($notify_customer) { ?>
		(function () {
			if (!window.Notification) { return; }

			var KEY = 'kyahi_shop_last_notified_id';
			var URL = '<?=base_url()?>shop/notifications_json';

			async function poll() {
				try {
					var res = await fetch(URL, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
					var data = await res.json();
					if (!data.success) { return; }

					var list = (data.data && data.data.notifications) ? data.data.notifications : [];
					if (list.length === 0) { return; }

					var lastId = parseInt(localStorage.getItem(KEY) || '0', 10) || 0;
					var maxUnread = lastId;

					list.forEach(function (n) {
						if (!n.read && n.id > maxUnread) { maxUnread = n.id; }
						if (!n.read && n.id > lastId && Notification.permission === 'granted') {
							try { new Notification('Order update', { body: n.message }); } catch (e) {}
						}
					});

					try { localStorage.setItem(KEY, String(maxUnread)); } catch (e) {}
				} catch (e) {}
			}

			poll();
			setInterval(poll, 30000);
		})();
		<?php } ?>
	</script>
</body>
</html>
