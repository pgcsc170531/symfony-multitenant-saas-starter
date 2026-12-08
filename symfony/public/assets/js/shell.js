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
