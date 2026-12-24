/**
 * Salepoint — the service worker for the back-office shell.
 *
 * IT CACHES NOTHING, ON PURPOSE. This worker exists for one reason: a shop
 * owner should be able to see "your subscription invoice is ready" as a
 * notification on the phone that is in their hand, without the tab being open.
 * Offline selling already has its own queue (`pos-offline.js`); a second,
 * half-understood cache of HTML is how a till ends up running last week's code.
 *
 * So: no fetch handler. Notifications only.
 */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));

/** The page says "show this" (same-origin, so no push subscription needed). */
self.addEventListener('message', (event) => {
    const data = event.data || {};

    if (data.type !== 'sp-notify' || !data.title) {
        return;
    }

    self.registration.showNotification(String(data.title), {
        body: String(data.body || ''),
        tag: String(data.tag || 'salepoint'),
        icon: '/assets/img/logo/icon-192.png',
        badge: '/assets/img/logo/icon-192.png',
        data: { url: String(data.url || '/dashboard') },
    });
});

/** Tapping the notification puts the owner on the screen that answers it. */
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = (event.notification.data && event.notification.data.url) || '/dashboard';

    event.waitUntil((async () => {
        const open = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        for (const client of open) {
            if (client.url.endsWith(url) && 'focus' in client) {
                return client.focus();
            }
        }
        return self.clients.openWindow ? self.clients.openWindow(url) : null;
    })());
});

/** Reserved for a later slice: real server push (VAPID) lands on the same path. */
self.addEventListener('push', (event) => {
    let payload = {};
    try { payload = event.data ? event.data.json() : {}; } catch (e) { payload = {}; }

    event.waitUntil(self.registration.showNotification(payload.title || 'Salepoint', {
        body: payload.body || '',
        icon: '/assets/img/logo/icon-192.png',
        data: { url: payload.url || '/dashboard' },
    }));
});
