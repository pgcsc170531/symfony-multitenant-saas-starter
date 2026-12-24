/**
 * debit.js — Receive Payment and the two deposit lists (F2.1).
 *
 * Three jobs, all through api.js so CSRF and the JSON envelope are handled once:
 *
 *   receivePayment()  the form: search a customer, show what they owe, post the
 *                     credit, then show the receipt the server sent back.
 *   depositList()     the lists: reverse a receipt (super admin) or print it.
 *
 * Reverse is a SOFT delete on the server — the row stays, with who reversed it and
 * when — so nothing here pretends the money never arrived.
 */
(function () {
    'use strict';

    const A = window.APP || {};

    function toast(message, kind) {
        const root = document.querySelector('[x-data^="shell"]');

        if (root && window.Alpine) {
            try {
                window.Alpine.$data(root).toast(message, kind || 'ok');
            } catch (e) { /* print windows have no shell */ }
        }
    }

    document.addEventListener('alpine:init', function () {
        /* ------------------------------------------------ receive payment */

        Alpine.data('receivePayment', function (options) {
            const opts = options || {};
            const strings = opts.strings || {};
            const currency = opts.currency || '';
            const pre = opts.preselect || null;

            return {
                intro: strings,
                term: pre ? pre.name : '',
                results: [],
                looked: false,
                selected: pre ? { id: pre.id, fullname: pre.name, balance: pre.balance } : null,
                balance: pre ? Number(pre.balance) : 0,
                returnToPos: !!opts.returnToPos,
                amount: (opts.preselectAmount && Number(opts.preselectAmount) > 0)
                    ? String(Number(opts.preselectAmount))
                    : '',
                payment_method_id: '0',
                note: '',
                saving: false,
                error: '',
                receipt: null,

                money(value) {
                    const n = Number(value || 0);

                    return currency + ' ' + n.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                },

                get stateLabel() {
                    if (this.balance > 0) {
                        return strings.owes || 'Owes';
                    }

                    if (this.balance < 0) {
                        return strings.credit || 'In credit';
                    }

                    return strings.settled || 'Settled';
                },

                get stateClass() {
                    if (this.balance > 0) {
                        return 'rounded bg-amber-100 px-2 py-0.5 font-semibold text-amber-800';
                    }

                    if (this.balance < 0) {
                        return 'rounded bg-emerald-100 px-2 py-0.5 font-semibold text-emerald-800';
                    }

                    return 'rounded bg-gray-100 px-2 py-0.5 font-semibold text-gray-700';
                },

                async lookup() {
                    const term = String(this.term || '').trim();

                    if (term === '') {
                        this.results = [];
                        this.looked = false;

                        return;
                    }

                    try {
                        const res = await window.App.request('/api/debit/customers?q=' + encodeURIComponent(term));

                        // The walk-in account carries no balance, so there is
                        // nothing to pay off on it: it is never offered here,
                        // and the server refuses it if it is posted anyway.
                        this.results = ((res && res.customers) || []).filter((c) => !c.is_walk_in);
                        this.looked = true;
                    } catch (e) {
                        this.error = e.message || 'Error';
                    }
                },

                pick(row) {
                    this.selected = row;
                    this.balance = Number(row.balance || 0);
                    this.results = [];
                    this.term = row.fullname;
                    this.error = '';
                },

                clear() {
                    this.selected = null;
                    this.term = '';
                    this.results = [];
                    this.balance = 0;
                },

                reset() {
                    this.clear();
                    this.amount = '';
                    this.payment_method_id = '0';
                    this.note = '';
                    this.receipt = null;
                    this.error = '';
                    this.returnToPos = false;
                },

                async submit() {
                    if (this.saving) {
                        return;
                    }

                    this.error = '';

                    if (!this.selected) {
                        this.error = strings.enterCustomer || 'Select a customer.';

                        return;
                    }

                    const amount = Number(this.amount);

                    if (!(amount > 0)) {
                        this.error = strings.enterAmount || 'Enter a valid amount.';

                        return;
                    }

                    this.saving = true;

                    try {
                        const res = await window.App.requestEnvelope('/api/ledger/payments', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': A.csrf || '' },
                            body: {
                                customer_id: this.selected.id,
                                amount: amount,
                                payment_method_id: this.payment_method_id,
                                note: this.note
                            }
                        });

                        this.receipt = res.data && res.data.receipt ? res.data.receipt : null;
                        this.balance = this.receipt ? Number(this.receipt.outstanding) : this.balance;
                        this.amount = '';
                        this.note = '';
                        toast(res.message || 'Saved.', 'ok');
                    } catch (e) {
                        this.error = e.message || 'Error';
                    } finally {
                        this.saving = false;
                    }
                }
            };
        });

        /* ------------------------------------------------------- the lists */

        Alpine.data('depositList', function () {
            return {
                async reverse(id) {
                    const word = (A.strings && A.strings.delete) ? A.strings.delete : 'Reverse';

                    if (!confirm(word + ' #' + id + '?')) {
                        return;
                    }

                    try {
                        const res = await window.App.requestEnvelope('/api/ledger/payments/' + encodeURIComponent(id), {
                            method: 'DELETE',
                            headers: { 'X-CSRF-Token': A.csrf || '' }
                        });

                        toast(res.message || 'Reversed.', 'ok');
                        window.setTimeout(function () {
                            window.location.reload();
                        }, 700);
                    } catch (e) {
                        toast(e.message || 'Error', 'error');
                    }
                }
            };
        });
    });
})();
