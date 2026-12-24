/**
 * F7.2 — the shop's support desk (/support).
 *
 * Two tiny components, both posting through api.js so the envelope, the CSRF
 * header and a readable failure are the same as everywhere else. A new ticket
 * opens its own thread (the server answers with the redirect).
 */
(function () {
    'use strict';

    document.addEventListener('alpine:init', function () {
        const post = (url, body) => window.App.request(url, {
            method: 'POST',
            headers: { 'X-CSRF-Token': (window.APP || {}).csrf || '' },
            body
        });

        Alpine.data('supportNew', function () {
            return {
                subject: '', body: '', busy: false, error: '',
                async send() {
                    if (this.busy) { return; }
                    this.busy = true; this.error = '';
                    try {
                        await post('/support/new', { subject: this.subject, body: this.body });
                    } catch (e) {
                        this.busy = false;
                        if (e && e.silent) { return; }
                        this.error = (e && e.message) ? e.message : 'The ticket could not be created.';
                    }
                }
            };
        });

        Alpine.data('supportReply', function (ticketId) {
            return {
                ticketId: Number(ticketId) || 0, body: '', busy: false, error: '',
                async send() {
                    if (this.busy) { return; }
                    this.busy = true; this.error = '';
                    try {
                        await post('/support/reply', { ticket_id: this.ticketId, body: this.body });
                    } catch (e) {
                        this.busy = false;
                        if (e && e.silent) { return; }
                        this.error = (e && e.message) ? e.message : 'The reply could not be sent.';
                    }
                }
            };
        });
    });
}());
