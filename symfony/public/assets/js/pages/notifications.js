/**
 * F5.3 — Notifications: the full list screen.
 *
 * The bell lives in shell.js because every screen needs it. This component
 * only owns the actions on /notification: mark one read, or clear the badge.
 */
(function () {
    'use strict';

    const E = window.App;

    function csrf() {
        const app = window.APP || {};

        return app.csrf || '';
    }

    document.addEventListener('alpine:init', function () {
        Alpine.data('notificationsPage', function () {
            return {
                busy: false,

                async markAllRead() {
                    if (this.busy) { return; }
                    this.busy = true;

                    try {
                        await E.request('/api/notifications/read-all', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': csrf(), Accept: 'application/json' }
                        });
                        window.location.reload();
                    } catch (e) {
                        this.busy = false;
                    }
                },

                async markRead(id) {
                    try {
                        await E.request('/api/notifications/' + id + '/read', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': csrf(), Accept: 'application/json' }
                        });
                    } catch (e) { /* navigation continues; the next load corrects it */ }
                }
            };
        });
    });
})();