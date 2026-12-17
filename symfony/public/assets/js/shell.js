/**
 * shell.js — the Alpine component for the frame (P1).
 *
 * It owns four things and nothing else:
 *   • the mobile drawer,
 *   • the rail filter (sticky field, 44px, auto-opens groups with a hit),
 *   • the toast surface,
 *   • a thin bridge to api.js so a screen can `this.call(...)`.
 *
 * The nav comes from the server already filtered by permission and already
 * translated — this file never decides what an operator may see.
 */
(function () {
    'use strict';

    const A = window.APP || {};

    function csrfToken() {
        if (A.csrf) { return A.csrf; }

        const meta = document.querySelector('meta[name="csrf-token"]');

        return meta ? (meta.getAttribute('content') || '') : '';
    }

    window.shell = function shell() {
        return {
            sidebarOpen: false,
            rtl: (A.dir || 'ltr') === 'rtl',
            route: A.route || '',
            nav: A.nav || [],
            groups: {},
            navQ: '',
            toasts: [],
            lastResponse: '',
            nextToastId: 1,
            bellOpen: false,
            notifications: [],
            unread: 0,
            notificationTimer: null,

            init() {
                this.loadNotifications();
                this.notificationTimer = setInterval(() => {
                    if (!document.hidden) { this.refreshUnread(); }
                }, 60000);
            },

            /* ---------- notifications (bell) ---------- */

            async loadNotifications() {
                try {
                    const data = await window.App.request('/api/notifications');
                    this.notifications = (data && data.notifications) || [];
                    this.unread = Number((data && data.unread) || 0);
                } catch (e) { /* the bell is a convenience; the page still loads */ }
            },

            async refreshUnread() {
                try {
                    const data = await window.App.request('/api/notifications/unread');
                    this.unread = Number((data && data.unread) || 0);
                } catch (e) { /* stay with the last known count */ }
            },

            async toggleBell() {
                this.bellOpen = !this.bellOpen;

                if (this.bellOpen) {
                    await this.loadNotifications();
                }
            },

            async openNotification(n) {
                if (!n.is_read) {
                    try {
                        const data = await window.App.request('/api/notifications/' + n.id + '/read', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': csrfToken() }
                        });
                        n.is_read = 1;
                        this.unread = Number((data && data.unread) || 0);
                    } catch (e) { /* still navigate to the record */ }
                }

                if (n.link) {
                    window.location.href = n.link;
                }
            },

            async markAllRead() {
                try {
                    const data = await window.App.request('/api/notifications/read-all', {
                        method: 'POST',
                        headers: { 'X-CSRF-Token': csrfToken() }
                    });
                    this.notifications = this.notifications.map((n) => Object.assign({}, n, { is_read: 1 }));
                    this.unread = Number((data && data.unread) || 0);
                } catch (e) { this.toast(e.message, 'error'); }
            },

            /* ---------- rail ---------- */

            label(item) {
                const strings = A.strings || {};
                return strings[item.labelKey] || item.labelKey;
            },

            match(label) {
                const q = this.navQ.trim().toLowerCase();
                return q === '' || String(label || '').toLowerCase().includes(q);
            },

            groupLabelHit(item) {
                const q = this.navQ.trim().toLowerCase();
                return q !== '' && this.label(item).toLowerCase().includes(q);
            },

            hasChild(item) {
                if (item.type !== 'group') { return false; }
                return (item.items || []).some((c) => c.key === this.route);
            },

            /** Does this rail entry survive the filter? */
            railHit(item) {
                if (!this.navQ.trim()) { return true; }
                if (this.groupLabelHit(item)) { return true; }
                if (item.type === 'group') {
                    return (item.items || []).some((c) => this.match(this.label(c)));
                }
                return this.match(this.label(item));
            },

            /** Drives the translated "no match" line. */
            anyHit() {
                return this.nav.some((item) => this.railHit(item));
            },

            /* ---------- toasts ---------- */

            toast(message, kind) {
                const text = String(message || '').trim();
                if (text === '') { return; }   // a silent error is a bug, not a message

                const id = this.nextToastId++;
                this.toasts.push({ id, message: text, kind: kind || 'ok' });

                if ((kind || 'ok') !== 'error') {
                    setTimeout(() => this.dismiss(id), 4000);
                }
            },

            dismiss(id) {
                this.toasts = this.toasts.filter((t) => t.id !== id);
            },

            /* ---------- server ---------- */

            async call(url, options) {
                try {
                    const data = await window.App.request(url, options);
                    this.lastResponse = JSON.stringify(data, null, 2);
                    return data;
                } catch (e) {
                    this.lastResponse = String(e.message || '');
                    this.toast(e.message, 'error');
                    return null;
                }
            }
        };
    };
})();
