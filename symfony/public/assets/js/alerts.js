/**
 * Native alerts for the shop's own screens.
 *
 * A shop owner works on a phone. "Your subscription invoice is ready" belongs
 * on that phone's notification shade, not only inside a page they have to
 * remember to open.
 *
 * WHAT THIS IS: the page asks the browser for permission (once, on a button the
 * owner presses — never on load), and the service worker shows the notification,
 * so it survives the tab being closed. Tapping it opens the screen that answers
 * it (`/subscription`).
 *
 * WHAT THIS IS NOT: server push. Nothing is delivered while Salepoint is not
 * open on that device. That needs a push subscription and a VAPID key pair, and
 * it is a later slice — `sw.js` already listens for `push` so the half that
 * receives it will not have to change.
 */
(function () {
    'use strict';

    const supported = () =>
        'serviceWorker' in navigator && 'Notification' in window && window.isSecureContext !== false;

    const granted = () => supported() && Notification.permission === 'granted';

    let registration = null;

    async function ready() {
        if (!supported()) {
            return null;
        }

        if (registration === null) {
            try {
                registration = await navigator.serviceWorker.register('/sw.js', { scope: '/' });
            } catch (e) {
                registration = null;
            }
        }

        return registration;
    }

    /** Ask once, from a click. Returns true when the owner said yes. */
    async function enable() {
        if (!supported()) {
            return false;
        }

        if (Notification.permission === 'default') {
            try {
                await Notification.requestPermission();
            } catch (e) {
                return false;
            }
        }

        if (Notification.permission !== 'granted') {
            return false;
        }

        await ready();

        return true;
    }

    /** Show one notification now, through the worker when there is one. */
    async function notify(title, body, url, tag) {
        if (!granted()) {
            return false;
        }

        const options = {
            body: body || '',
            tag: tag || 'salepoint',
            icon: '/assets/img/logo/icon-192.png',
            data: { url: url || '/dashboard' },
        };

        const reg = await ready();

        if (reg && reg.showNotification) {
            await reg.showNotification(title, options);

            return true;
        }

        try {
            new Notification(title, options);
            return true;
        } catch (e) {
            return false;
        }
    }

    /**
     * One alert per day per `tag`, so opening the dashboard five times in an
     * afternoon does not become five notifications.
     */
    async function notifyOnce(tag, title, body, url) {
        try {
            const key = 'sp-alert:' + tag + ':' + new Date().toISOString().slice(0, 10);
            if (window.localStorage.getItem(key) === '1') {
                return false;
            }
            const shown = await notify(title, body, url, tag);
            if (shown) {
                window.localStorage.setItem(key, '1');
            }
            return shown;
        } catch (e) {
            return false;
        }
    }

    // Register the worker as soon as the shell loads: it caches nothing, so it
    // is safe to have early, and an installed app needs it to be installable.
    if (supported()) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', () => { ready(); });
        } else {
            ready();
        }
    }

    window.SpAlerts = { supported, granted, enable, notify, notifyOnce, ready };
}());
