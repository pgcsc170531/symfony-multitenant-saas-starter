/**
 * F7.2 — the console's module screens: businesses, plans, the audit trail.
 *
 * One Alpine component, `landlordAction()`, drives every write: it posts to the
 * URL the button names, through `api.js` (so the envelope, the CSRF header and
 * the readable failure are the same as everywhere else), and either follows the
 * envelope's `redirect` (registering a business opens its page) or reloads the
 * screen so the row the operator just changed is the row the server holds.
 *
 * Two rules the console keeps:
 *   • a button that would do something irreversible asks twice — closing a
 *     business needs the address typed out, exactly as the server requires;
 *   • a failure is said in place, next to the control that caused it, and the
 *     screen never pretends the write happened.
 */
(function () {
    'use strict';

    document.addEventListener('alpine:init', function () {
        /**
         * @param {object} cfg { url, fields: {name: value}, confirm: {field, expect}, redirect }
         *   `redirect` is a template such as `/landlord/tenant/{id}`: the server
         *   answers with the id it just created, so the screen can open the new
         *   record instead of reloading the list.
         */
        Alpine.data('landlordAction', function (cfg) {
            const config = cfg || {};

            return {
                busy: false,
                error: '',
                confirmValue: '',
                fields: config.fields || {},

                get needsConfirm() {
                    return Boolean(config.confirm && config.confirm.field);
                },

                get confirmExpect() {
                    return (config.confirm && config.confirm.expect) || '';
                },

                /** True while the confirmation box is still unsatisfied. */
                get blocked() {
                    return this.busy || (this.needsConfirm && this.confirmValue.trim() !== this.confirmExpect);
                },

                payload() {
                    const body = Object.assign({}, this.fields);

                    if (this.needsConfirm) {
                        body[config.confirm.field] = this.confirmValue.trim();
                    }

                    return body;
                },

                async run() {
                    if (this.blocked) {
                        return;
                    }

                    this.busy = true;
                    this.error = '';

                    try {
                        const data = await window.App.request(config.url, {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': (window.APP || {}).csrf || '' },
                            body: this.payload()
                        });

                        // Open the record the server named when the action
                        // created one; otherwise re-read the screen so the row
                        // the operator changed is the row the server holds.
                        if (config.redirect && data) {
                            window.location.href = String(config.redirect).replace(
                                /\{(\w+)\}/g,
                                (_, field) => encodeURIComponent(data[field] === undefined ? '' : data[field])
                            );

                            return;
                        }

                        window.location.reload();
                    } catch (e) {
                        this.error = (e && e.message) ? e.message : 'The action could not be completed.';
                    } finally {
                        this.busy = false;
                    }
                }
            };
        });

        /**
         * One invoice row and its action panel: mark paid (reference mandatory),
         * void, and the inline failure next to the control that caused it.
         *
         * @param {number} invoiceId
         */
        Alpine.data('landlordInvoiceRow', function (invoiceId) {
            const post = (url, body) => window.App.request(url, {
                method: 'POST',
                headers: { 'X-CSRF-Token': (window.APP || {}).csrf || '' },
                body
            });

            return {
                id: Number(invoiceId) || 0,
                panel: '',
                busy: false,
                error: '',
                reference: '',
                paidDate: '',

                open(which) {
                    this.error = '';
                    this.panel = this.panel === which ? '' : which;
                },

                async markPaid() {
                    this.busy = true;
                    this.error = '';

                    try {
                        await post('/landlord/invoices/mark_paid', {
                            id: this.id,
                            reference: this.reference,
                            paid_date: this.paidDate
                        });

                        window.location.reload();
                    } catch (e) {
                        this.error = (e && e.message) ? e.message : 'The payment could not be recorded.';
                    } finally {
                        this.busy = false;
                    }
                },

                async voidInvoice() {
                    this.busy = true;
                    this.error = '';

                    try {
                        await post('/landlord/invoices/void', { id: this.id });

                        window.location.reload();
                    } catch (e) {
                        this.error = (e && e.message) ? e.message : 'The invoice could not be voided.';
                    } finally {
                        this.busy = false;
                    }
                }
            };
        });

        /**
         * The plan form: one panel for "new plan" and "edit", filled from the
         * row the operator clicked. Prices are edited as text so "10,000.00"
         * survives the round trip; the server parses them.
         */
        Alpine.data('landlordPlanForm', function (plans, labels) {
            const empty = {
                id: 0,
                code: '',
                name: '',
                price_monthly: '',
                price_yearly: '',
                max_users: 5,
                max_outlets: 1,
                max_products: 500,
                features: '',
                status: 1
            };

            return {
                open: false,
                busy: false,
                error: '',
                labels: labels || {},
                rows: Array.isArray(plans) ? plans : [],
                form: Object.assign({}, empty),

                /*
                 * The Active box, as a boolean. Alpine has no true-value /
                 * false-value binding: `x-model` on a checkbox wants a real
                 * boolean, while the server stores 1 or 0. Without this bridge
                 * an active plan showed an unticked box, and touching it sent
                 * `true` where the API expects a number.
                 */
                get active() {
                    return Number(this.form.status) === 1;
                },

                set active(value) {
                    this.form.status = value ? 1 : 0;
                },

                startNew() {
                    this.form = Object.assign({}, empty);
                    this.error = '';
                    this.open = true;
                },

                edit(index) {
                    const plan = this.rows[index] || {};

                    this.form = Object.assign({}, empty, {
                        id: Number(plan.id) || 0,
                        code: plan.code || '',
                        name: plan.name || '',
                        price_monthly: plan.price_monthly || '',
                        price_yearly: plan.price_yearly || '',
                        max_users: Number(plan.max_users) || 0,
                        max_outlets: Number(plan.max_outlets) || 0,
                        max_products: Number(plan.max_products) || 0,
                        features: plan.features || '',
                        status: Number(plan.status) === 1 ? 1 : 0
                    });
                    this.error = '';
                    this.open = true;
                },

                async save() {
                    this.busy = true;
                    this.error = '';

                    try {
                        await window.App.request('/landlord/plans/save', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': (window.APP || {}).csrf || '' },
                            body: this.form
                        });

                        window.location.reload();
                    } catch (e) {
                        this.error = (e && e.message) ? e.message : 'The plan could not be saved.';
                    } finally {
                        this.busy = false;
                    }
                }
            };
        });

        /**
         * "Provision now" for a business that has no database yet.
         *
         * The server generates the owner's one-time password and answers with
         * it exactly once, so the screen must show it before anything reloads:
         * it is gone the moment this panel is closed.
         *
         * @param {number} id the tenant id
         */
        Alpine.data('landlordProvision', function (id) {
            return {
                id: Number(id) || 0,
                busy: false,
                verdict: '',
                error: '',
                password: '',

                async run() {
                    this.busy = true;
                    this.error = '';
                    this.verdict = '';

                    try {
                        const answer = await window.App.requestEnvelope('/landlord/tenants/provision/' + this.id, {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': (window.APP || {}).csrf || '' },
                            body: {}
                        });

                        this.verdict = answer.message || '';
                        this.password = (answer.data && answer.data.temp_password) || '';
                    } catch (e) {
                        this.error = (e && e.message) ? e.message : 'Provisioning could not be started.';
                    } finally {
                        this.busy = false;
                    }
                }
            };
        });

        /**
         * The billing ladder on `/landlord/jobs`.
         *
         * Two buttons, one endpoint: `run(false)` reports what would change
         * and `run(true)` moves the businesses. A dry run is the default on
         * the command line for the same reason — an operator reads the list
         * before it happens.
         */
        Alpine.data('billingLadder', function () {
            return {
                busy: false,
                verdict: '',
                error: '',
                actions: [],

                async run(live) {
                    this.busy = true;
                    this.error = '';
                    this.verdict = '';

                    try {
                        const answer = await window.App.requestEnvelope('/landlord/jobs/enforce', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': (window.APP || {}).csrf || '' },
                            body: { live: Boolean(live) }
                        });

                        this.verdict = answer.message || '';
                        this.actions = (answer.data && answer.data.actions) || [];
                    } catch (e) {
                        this.error = (e && e.message) ? e.message : 'The ladder could not be run.';
                    } finally {
                        this.busy = false;
                    }
                }
            };
        });

        /**
         * The billing settings form (/landlord/billing).
         *
         * Every field is a string in the payload except the two switches, so the
         * server can decide what a number is — a form that posts numbers cannot
         * tell "0" from "empty" once a browser has typed into it.
         *
         * @param {object} initial the values the page was rendered with
         */
        Alpine.data('billingSettings', function (initial) {
            const start = initial || {};

            const form = {
                online_payments: Boolean(start.online_payments),
                reminders_enabled: Boolean(start.reminders_enabled),
                due_days: String(start.due_days || ''),
                renewal_lead_days: String(start.renewal_lead_days || ''),
                grace_days: String(start.grace_days || ''),
                vat_rate: String(start.vat_rate || ''),
                company_name: String(start.company_name || ''),
                company_email: String(start.company_email || ''),
                company_phone: String(start.company_phone || ''),
                bank_name: String(start.bank_name || ''),
                bank_account_name: String(start.bank_account_name || ''),
                bank_account_number: String(start.bank_account_number || '')
            };

            return {
                busy: false,
                error: '',
                saved: false,
                form,

                async save() {
                    this.busy = true;
                    this.error = '';
                    this.saved = false;

                    try {
                        const answer = await window.App.requestEnvelope('/landlord/billing/save', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': (window.APP || {}).csrf || '' },
                            body: this.form
                        });

                        this.saved = true;
                        void answer;
                    } catch (e) {
                        this.error = (e && e.message) ? e.message : 'The settings could not be saved.';
                    } finally {
                        this.busy = false;
                    }
                }
            };
        });

        /**
         * The reminder job: a dry run first, then the real send — the same two
         * steps the command line offers. The server answers with what it did,
         * and the screen prints that sentence rather than guessing.
         */
        Alpine.data('billingDunning', function () {
            return {
                busy: false,
                verdict: '',
                error: '',

                async run(live) {
                    this.busy = true;
                    this.error = '';
                    this.verdict = '';

                    try {
                        const answer = await window.App.requestEnvelope('/landlord/billing/dunning', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': (window.APP || {}).csrf || '' },
                            body: { live: Boolean(live) }
                        });

                        this.verdict = answer.message || '';
                    } catch (e) {
                        this.error = (e && e.message) ? e.message : 'The reminders could not be run.';
                    } finally {
                        this.busy = false;
                    }
                }
            };
        });

        /**
         * One health row and its re-check.
         *
         * "Is it fixed?" is not a guess: the button sends the same request
         * again and the server answers with the status it got back. A verdict
         * under 500 also offers to clear the row, and clearing reloads the
         * screen so the numbers the operator sees are the database's.
         *
         * @param {number} id the `app_errors` row
         * @param {string} checkedLabel the word the row uses for "checked"
         */
        Alpine.data('healthCheck', function (id, checkedLabel) {
            return {
                id: Number(id) || 0,
                label: checkedLabel || 'Checked',
                busy: false,
                verdict: '',
                stamp: '',
                fixed: false,

                async run() {
                    this.busy = true;
                    this.verdict = '';
                    this.stamp = '';
                    this.fixed = false;

                    try {
                        const answer = await window.App.requestEnvelope('/landlord/health/check', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': (window.APP || {}).csrf || '' },
                            body: { id: this.id }
                        });

                        this.verdict = answer.message || '';
                        this.fixed = Boolean(answer.data && answer.data.fixed);

                        const status = answer.data && answer.data.status;

                        if (status !== null && status !== undefined) {
                            this.stamp = this.label + ' ' + new Date().toTimeString().slice(0, 8)
                                + ' · HTTP ' + status;
                        }
                    } catch (e) {
                        this.verdict = (e && e.message) ? e.message : 'The request could not be sent.';
                    } finally {
                        this.busy = false;
                    }
                },

                async clear() {
                    this.busy = true;

                    try {
                        await window.App.request('/landlord/health/clear', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': (window.APP || {}).csrf || '' },
                            body: { id: this.id }
                        });

                        window.location.reload();
                    } catch (e) {
                        this.verdict = (e && e.message) ? e.message : 'The row could not be cleared.';
                        this.busy = false;
                    }
                }
            };
        });

        /**
         * 08 §7 (D3) — the bulk domain attach.
         *
         * One textarea, one post, one verdict per line: a list of forty lines
         * must come back as forty answers, not as one "done". Nothing is
         * reloaded — the report IS the answer, and reloading would throw away
         * the lines the operator has to correct.
         */
        Alpine.data('landlordDomainBulk', function () {
            return {
                lines: '',
                busy: false,
                error: '',
                notice: '',
                results: [],

                async attach() {
                    if (this.busy || !this.lines.trim()) {
                        return;
                    }

                    this.busy = true;
                    this.error = '';
                    this.notice = '';
                    this.results = [];

                    try {
                        // The envelope, not just `data`: the server's own sentence
                        // ("14 of 16 attached") is translated and already says
                        // what happened — a count typed here would be English only.
                        const answer = await window.App.requestEnvelope('/landlord/domains/attach', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': (window.APP || {}).csrf || '' },
                            body: { lines: this.lines }
                        });

                        const data = answer.data || {};

                        this.results = data.results || [];
                        this.notice = answer.message || '';
                    } catch (e) {
                        this.error = (e && e.message) ? e.message : 'The list could not be sent.';
                    } finally {
                        this.busy = false;
                    }
                }
            };
        });
    });
})();
/**
 * "Not now" for a panel an operator does not want to see again today.
 *
 * Deliberately client-side and per browser: hiding the renewal proposals is a
 * decision about *this person's* screen, not about the business. Nothing is
 * stored in the registry, no invoice changes, and it comes back tomorrow by
 * itself — `sp.snoozed.<name>` holds today's date.
 */
window.SpSnooze = {
    key: 'sp.snoozed.',

    today() {
        const d = new Date();
        const pad = (n) => String(n).padStart(2, '0');
        return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
    },

    is(name) {
        try {
            return window.localStorage.getItem(this.key + name) === this.today();
        } catch (e) {
            return false;
        }
    },

    set(name) {
        try {
            window.localStorage.setItem(this.key + name, this.today());
        } catch (e) { /* private mode: the panel simply stays visible */ }
    },
};
