/**
 * dashboard.js — the dashboard (P2).
 *
 * The screen is painted by the server. This component adds only what a static page
 * cannot do: mask/unmask the money figures, refresh the numbers in place, and the
 * admin notification modal.
 *
 * The mask state is remembered across screens in localStorage, because a cashier
 * who hides the takings before a customer walks up should not have to hide them
 * again on every visit.
 */
(function () {
    'use strict';

    const A = window.APP || {};

    document.addEventListener('alpine:init', function () {
        Alpine.data('dashboardPage', function () {
            return {
                masked: true,
                loading: false,
                notifOpen: false,
                notif: null,
                currency: A.currency || '',

                init() {
                    const saved = localStorage.getItem('sp.dashboard.masked');
                    this.masked = saved === null ? (A.valuesHidden !== false) : saved === '1';

                    // The admin popup is opt-in per visit: it opens once when an admin
                    // arrives at the dashboard, and never again in the same session,
                    // because a modal that reappears on every click is a modal nobody
                    // reads (AGENTS.md §7.2).
                    if (A.showNotifications && !sessionStorage.getItem('sp.notif.seen')) {
                        sessionStorage.setItem('sp.notif.seen', '1');
                        this.openNotifications();
                    }
                },

                fmt(value) {
                    return Number(value || 0).toLocaleString(undefined, {
                        minimumFractionDigits: 2,
                        maximumFractionDigits: 2
                    });
                },

                async refresh() {
                    this.loading = true;

                    try {
                        const data = await window.App.request('/api/dashboard');
                        this.toast(A.strings?.saved || 'Updated.', 'ok');

                        // The figures are in the markup; a reload is the honest way to
                        // repaint every card from the same template. (No client-side
                        // duplicate of this page's maths.)
                        if (data) { location.reload(); }
                    } catch (e) {
                        this.toast(e.message, 'error');
                    } finally {
                        this.loading = false;
                    }
                },

                async openNotifications() {
                    this.notifOpen = true;

                    try {
                        this.notif = await window.App.request('/api/dashboard/notifications');
                    } catch (e) {
                        this.toast(e.message, 'error');
                        this.notifOpen = false;
                    }
                },

                toast(message, kind) {
                    const root = document.querySelector('[x-data^="shell"]');
                    if (root && window.Alpine) {
                        window.Alpine.$data(root).toast(message, kind);
                    }
                }
            };
        });
    });

    // The mask choice is written back whenever it changes.
    document.addEventListener('alpine:initialized', function () {
        const root = document.querySelector('[x-data^="dashboardPage"]');
        if (!root) { return; }

        window.Alpine.$data(root).$watch('masked', (value) => {
            localStorage.setItem('sp.dashboard.masked', value ? '1' : '0');
        });
    });
})();
