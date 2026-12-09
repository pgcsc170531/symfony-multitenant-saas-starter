/**
 * suppliers.js — the supplier register (P5).
 *
 * The list page draws everything server-side; this file only carries the two
 * writes that are not a plain form submit: deleting a supplier, and the
 * add/edit form (which posts JSON so the refusal sentence — "this supplier is
 * still owed money" — can be shown in place).
 */
(function () {
    'use strict';

    const A = window.APP || {};

    document.addEventListener('alpine:init', function () {
        /* ------------------------------------------------- the supplier statement */

        // x-data="supplierLedger({supplierId, balance, currency, today})"
        Alpine.data('supplierLedger', function (config) {
            const cfg = config || {};
            const currency = cfg.currency || '';

            return {
                amount: '',
                methodId: '',
                note: '',
                // The money usually moves today, so today is the default answer.
                payDate: cfg.today || '',
                saving: false,
                receipt: null,

                get fullBalance() {
                    const balance = Number(cfg.balance || 0);

                    return (balance > 0 ? balance : 0).toFixed(2);
                },

                money(value) {
                    return currency + ' ' + Number(value || 0).toFixed(2);
                },

                toast(message, kind) {
                    const root = document.querySelector('[x-data^="shell"]');

                    if (root) {
                        try {
                            Alpine.$data(root).toast(message, kind || 'ok');
                        } catch (e) { /* the shell is not on this page in a print window */ }
                    }
                },

                async submit() {
                    if (this.saving) { return; }

                    this.saving = true;

                    try {
                        const res = await window.App.requestEnvelope('/api/supplier-payments', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': (window.APP || {}).csrf || '' },
                            body: {
                                supplier_id: String(cfg.supplierId || 0),
                                amount: this.amount,
                                payment_method_id: this.methodId,
                                payment_date: this.payDate,
                                note: this.note
                            }
                        });

                        this.receipt = (res.data && res.data.receipt) ? res.data.receipt : null;
                        this.amount = '';
                        this.note = '';
                        this.toast(res.message || 'Saved.', 'ok');
                    } catch (err) {
                        this.toast(err.message || 'Error', 'error');
                    }

                    this.saving = false;
                },

                // Reload so the statement and the balance show the entry just posted.
                finish() {
                    window.location.reload();
                }
            };
        });

        // The list uses x-data="supplierList()" so the delete handler has a home.
        Alpine.data('supplierList', function () {
            return {
                init() {
                    // Delegated: the buttons are server-rendered, one per row.
                    this.$el.addEventListener('click', async (e) => {
                        const btn = e.target.closest('[data-supplier-delete]');

                        if (!btn) { return; }

                        const name = btn.getAttribute('data-supplier-name') || '';

                        if (!window.confirm('Delete supplier ' + name + '?')) { return; }

                        try {
                            const res = await window.App.requestEnvelope('/api/suppliers/' + btn.getAttribute('data-supplier-delete'), {
                                method: 'DELETE',
                                headers: { 'X-CSRF-Token': A.csrf || '' }
                            });

                            this.toast(res.message || 'Deleted.', 'ok');
                            window.setTimeout(function () { window.location.reload(); }, 800);
                        } catch (err) {
                            this.toast(err.message, 'error');
                        }
                    });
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

    // The add/edit form has no Alpine state worth modelling: read it, post it,
    // show the answer. Kept vanilla so it works the moment the page parses.
    document.addEventListener('DOMContentLoaded', function () {
        const form = document.querySelector('[data-supplier-form]');

        if (!form) { return; }

        const mode = form.getAttribute('data-mode');
        const id = form.getAttribute('data-id');
        const errorBox = document.getElementById('sf-error');
        const submit = form.querySelector('button[type="submit"]');

        function showError(message) {
            if (!errorBox) { return; }
            errorBox.textContent = message;
            errorBox.classList.remove('hidden');
        }

        function toast(message, kind) {
            const root = document.querySelector('[x-data^="shell"]');
            if (root && window.Alpine) { window.Alpine.$data(root).toast(message, kind); }
        }

        form.addEventListener('submit', async function (e) {
            e.preventDefault();

            if (!form.reportValidity()) { return; }

            if (errorBox) { errorBox.classList.add('hidden'); }
            if (submit) { submit.disabled = true; }

            const body = {};

            new FormData(form).forEach(function (value, key) {
                body[key] = String(value);
            });

            const url = mode === 'add' ? '/api/suppliers' : '/api/suppliers/' + id;

            try {
                const res = await window.App.requestEnvelope(url, {
                    method: 'POST',
                    headers: { 'X-CSRF-Token': (window.APP || {}).csrf || '' },
                    body: body
                });

                toast(res.message || 'Saved.', 'ok');
                window.setTimeout(function () {
                    window.location.href = res.redirect || '/setting/suppliers';
                }, 900);
            } catch (err) {
                showError(err.message);
                if (submit) { submit.disabled = false; }
            }
        });

        const del = document.getElementById('sf-delete');

        if (del) {
            del.addEventListener('click', async function () {
                if (!window.confirm('Delete this supplier?')) { return; }

                try {
                    const res = await window.App.requestEnvelope('/api/suppliers/' + id, {
                        method: 'DELETE',
                        headers: { 'X-CSRF-Token': (window.APP || {}).csrf || '' }
                    });

                    toast(res.message || 'Deleted.', 'ok');
                    window.setTimeout(function () { window.location.href = '/setting/suppliers'; }, 800);
                } catch (err) {
                    showError(err.message);
                }
            });
        }
    });
})();
