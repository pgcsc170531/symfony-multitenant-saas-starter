/**
 * F7.5 — the shop's billing desk (`/subscription`).
 *
 * Two Alpine components, and nothing else:
 *
 *   subscriptionPage()  — the page frame. It holds no state of its own today;
 *                        it exists so the desk has one root the tests can find
 *                        and so the claim cards inherit the CSRF header.
 *   billingClaim(cfg)   — one open invoice and its "I have paid this" form.
 *                        Posting it is a FormData upload (the slip is a file),
 *                        so the envelope is the same as everywhere else but the
 *                        body is not JSON.
 *
 * A claim is a REPORT, not a payment: the answer says "we will confirm it".
 * Nothing here marks an invoice paid — the console does that, against the bank.
 */
(function () {
    'use strict';

    document.addEventListener('alpine:init', function () {
        Alpine.data('subscriptionPage', function () {
            return {
                ready: true
            };
        });

        /**
         * One open invoice: pay by card (when the platform has switched online
         * payment on) or report a transfer.
         *
         * @param {object} cfg { invoiceId, outstanding, currency, online, claimed }
         */
        Alpine.data('billingInvoice', function (cfg) {
            const config = cfg || {};
            const csrf = () => (window.APP || {}).csrf || '';

            return {
                invoiceId: Number(config.invoiceId) || 0,
                outstanding: String(config.outstanding || '0.00'),
                online: Boolean(config.online),
                claimed: Boolean(config.claimed),
                amount: String(config.outstanding || ''),
                reference: '',
                note: '',
                file: null,
                busy: false,
                error: '',

                pickFile(event) {
                    const picked = event && event.target && event.target.files
                        ? event.target.files[0]
                        : null;

                    this.file = picked || null;
                },

                /**
                 * Pay by card. The server answers with Paystack's hosted checkout
                 * address and `api.js` follows it — no card detail touches this
                 * site, and the amount is computed on the server from the invoice.
                 */
                async pay() {
                    if (this.busy) {
                        return;
                    }

                    this.busy = true;
                    this.error = '';

                    try {
                        await window.App.request('/subscription/pay', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': csrf() },
                            body: { invoice_id: this.invoiceId }
                        });
                    } catch (e) {
                        this.busy = false;

                        if (e && e.silent) {
                            return;
                        }

                        this.error = (e && e.message)
                            ? e.message
                            : 'The payment page could not be opened. Try again.';
                    }
                },

                async submit() {
                    if (this.busy) {
                        return;
                    }

                    this.busy = true;
                    this.error = '';

                    const form = new FormData();
                    form.append('invoice_id', String(this.invoiceId));
                    form.append('amount', this.amount);
                    form.append('reference', this.reference);
                    form.append('note', this.note);
                    form.append('method', 'transfer');

                    if (this.file) {
                        form.append('proof', this.file, this.file.name);
                    }

                    try {
                        // api.js follows the envelope's `redirect` (back to the
                        // desk, reloaded with the new claim listed).
                        await window.App.request('/subscription/claim', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': csrf() },
                            body: form
                        });
                    } catch (e) {
                        // A read-only refusal is answered by the centred gate
                        // (api.js raises it silent) — say nothing of our own.
                        if (e && e.silent) {
                            return;
                        }

                        this.error = (e && e.message)
                            ? e.message
                            : 'Your claim could not be sent. Try again.';
                    } finally {
                        this.busy = false;
                    }
                }
            };
        });
    });
}());