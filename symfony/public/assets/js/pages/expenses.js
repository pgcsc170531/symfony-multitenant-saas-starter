/**
 * expenses.js — Expenses (P6).
 *
 * The list draws itself from ONE JSON answer containing the three summary figures,
 * the category cards and the rows, all under the same filters. Clicking a card is
 * just another filter, so the figures, the cards and the table can never disagree.
 *
 * Writes go through the JSON envelope: a create/update returns to the list, a delete
 * sets the row aside and reloads the figures.
 */
(function () {
    'use strict';

    const A = window.APP || {};

    document.addEventListener('alpine:init', function () {
        /* ------------------------------------------------------------------ list */

        Alpine.data('expenseList', function (config) {
            const cfg = config || {};

            return {
                rows: [],
                categories: [],
                summary: { today: 0, month: 0, total: 0 },
                summaryTab: 'today',
                number: '',
                category: '-',
                outlet: cfg.isOwner ? '-' : String(cfg.ownOutlet || ''),
                start: '',
                end: '',
                loading: true,
                currency: cfg.currency || '',
                canEdit: !!cfg.canEdit,
                canDelete: !!cfg.canDelete,
                labels: cfg.labels || {},

                money(value) {
                    return this.currency + Number(value || 0).toLocaleString(undefined, {
                        minimumFractionDigits: 2,
                        maximumFractionDigits: 2
                    });
                },

                toast(message, kind) {
                    const root = document.querySelector('[x-data^="shell"]');

                    if (root) {
                        try {
                            Alpine.$data(root).toast(message, kind || 'ok');
                        } catch (e) { /* no shell here */ }
                    }
                },

                async load() {
                    this.loading = true;

                    const params = new URLSearchParams({
                        expenses_numb: this.number,
                        search_category: this.category || '-',
                        outlet: this.outlet || '-',
                        start_date: this.start,
                        end_date: this.end
                    });

                    try {
                        const data = await window.App.request('/api/expenses/search?' + params.toString());

                        this.summary = data.summary || this.summary;
                        this.categories = data.categories || [];
                        this.rows = data.rows || [];
                    } catch (e) {
                        this.toast(e.message, 'error');
                    }

                    this.loading = false;
                },

                search() {
                    this.load();
                },

                // The workbook follows the same filters as the table.
                exportUrl() {
                    const params = new URLSearchParams({
                        expenses_numb: this.number,
                        search_category: this.category || '-',
                        outlet: this.outlet || '-',
                        start_date: this.start,
                        end_date: this.end
                    });

                    return '/api/expenses/export?' + params.toString();
                },

                // A card is a filter, and clicking the same one clears it.
                pickCategory(id) {
                    this.category = String(this.category) === String(id) ? '-' : String(id);
                    this.load();
                },

                async remove(id) {
                    if (!window.confirm(this.labels.confirm_delete || 'Delete this expense?')) { return; }

                    try {
                        const res = await window.App.requestEnvelope('/api/expenses/' + id, {
                            method: 'DELETE',
                            headers: { 'X-CSRF-Token': (window.APP || {}).csrf || '' }
                        });

                        this.toast(res.message || 'Deleted.', 'ok');
                        await this.load();
                    } catch (e) {
                        this.toast(e.message, 'error');
                    }
                }
            };
        });

        /* ------------------------------------------------------- one expense form */

        Alpine.data('expenseForm', function (config) {
            const cfg = config || {};
            const initial = cfg.initial || {};

            return {
                mode: cfg.mode || 'add',
                id: cfg.id || 0,
                form: {
                    number: initial.number || '',
                    category: initial.category ? String(initial.category) : '',
                    amount: initial.amount || '',
                    outlet: initial.outlet ? String(initial.outlet) : '',
                    date: initial.date || '',
                    reason: initial.reason || ''
                },
                saving: false,
                canDelete: !!cfg.canDelete,
                labels: cfg.labels || {},

                toast(message, kind) {
                    const root = document.querySelector('[x-data^="shell"]');

                    if (root) {
                        try {
                            Alpine.$data(root).toast(message, kind || 'ok');
                        } catch (e) { /* no shell here */ }
                    }
                },

                async submit() {
                    if (this.saving) { return; }

                    this.saving = true;

                    const url = this.mode === 'add' ? '/api/expenses' : '/api/expenses/' + this.id;

                    try {
                        const res = await window.App.requestEnvelope(url, {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': (window.APP || {}).csrf || '' },
                            body: this.form
                        });

                        this.toast(res.message || 'Saved.', 'ok');

                        window.setTimeout(function () {
                            window.location.href = res.redirect || '/expenses/view';
                        }, 800);
                    } catch (e) {
                        this.toast(e.message, 'error');
                        this.saving = false;
                    }
                },

                async remove() {
                    if (this.id <= 0) { return; }

                    if (!window.confirm(this.labels.confirm_delete || 'Delete this expense?')) { return; }

                    try {
                        const res = await window.App.requestEnvelope('/api/expenses/' + this.id, {
                            method: 'DELETE',
                            headers: { 'X-CSRF-Token': (window.APP || {}).csrf || '' }
                        });

                        this.toast(res.message || 'Deleted.', 'ok');

                        window.setTimeout(function () {
                            window.location.href = res.redirect || '/expenses/view';
                        }, 800);
                    } catch (e) {
                        this.toast(e.message, 'error');
                    }
                }
            };
        });

        /* ----------------------------------------------------- category add/edit */

        Alpine.data('expenseCategoryForm', function (config) {
            const cfg = config || {};
            const initial = cfg.initial || {};

            return {
                mode: cfg.mode || 'add',
                id: cfg.id || 0,
                name: initial.name || '',
                kind: initial.kind || 'overhead',
                status: initial.status ? String(initial.status) : '1',
                saving: false,

                toast(message, kind) {
                    const root = document.querySelector('[x-data^="shell"]');

                    if (root) {
                        try {
                            Alpine.$data(root).toast(message, kind || 'ok');
                        } catch (e) { /* no shell here */ }
                    }
                },

                async submit() {
                    if (this.saving) { return; }

                    this.saving = true;

                    const url = this.mode === 'add'
                        ? '/api/expense-categories'
                        : '/api/expense-categories/' + this.id;

                    try {
                        const res = await window.App.requestEnvelope(url, {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': (window.APP || {}).csrf || '' },
                            body: { name: this.name, kind: this.kind, status: this.status }
                        });

                        this.toast(res.message || 'Saved.', 'ok');

                        window.setTimeout(function () {
                            window.location.href = res.redirect || '/expenses/expense_category';
                        }, 800);
                    } catch (e) {
                        this.toast(e.message, 'error');
                        this.saving = false;
                    }
                }
            };
        });
    });
})();
