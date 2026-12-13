/**
 * customer-history.js — the three tabs of a customer's statement (F2.2).
 *
 * Each tab loads its own endpoint (the same three the legacy called `*_ajax`), so
 * switching tab or paging never reloads the page and never loses the header.
 * Nothing is computed here: the ledger's running balance and the balance above the
 * tabs both come from the server, which is the only place the rule lives.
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
        Alpine.data('customerHistory', function (options) {
            const opts = options || {};
            const intro = opts.strings || {};
            const currency = opts.currency || '';

            return {
                intro: intro,
                tab: opts.tab || 'sales',
                // Phone only: which summary card is on screen (they are four tabs
                // there and one row on a desktop, see the template).
                sumTab: 'balance',
                rows: [],
                meta: { page: 1, pages: 1, total: 0, per_page: opts.perPage || 10 },
                totalPaid: 0,
                loading: false,
                error: '',

                init() {
                    this.load();
                },

                label(name) {
                    return intro[name] || name;
                },

                /** The tab on screen is the tab in the workbook. */
                exportUrl() {
                    return '/api/customers/' + opts.custId + '/history/export?tab=' + encodeURIComponent(this.tab);
                },

                money(value) {
                    const n = Number(value || 0);

                    return currency + ' ' + n.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                },

                itemsText(row) {
                    const items = row.items || [];

                    if (items.length === 0) {
                        return '—';
                    }

                    return items.map(function (it) {
                        return (it.name || it.code) + ' × ' + Number(it.qty);
                    }).join(', ');
                },

                paymentType(row) {
                    if (row.type === 'ledger') {
                        return intro.payment || 'Payment';
                    }

                    if (row.type === 'ledger_deduction') {
                        return intro.deduction || 'Deposit used';
                    }

                    return intro.invoice || 'Sale payment';
                },

                showingText() {
                    const per = Number(this.meta.per_page || 10);
                    const from = this.rows.length === 0 ? 0 : (Number(this.meta.page) - 1) * per + 1;
                    const to = (Number(this.meta.page) - 1) * per + this.rows.length;

                    return from + '–' + to + ' / ' + this.meta.total;
                },

                setTab(name) {
                    if (this.tab === name) {
                        return;
                    }

                    this.tab = name;
                    this.rows = [];
                    this.meta = { page: 1, pages: 1, total: 0, per_page: this.meta.per_page };
                    this.load();
                },

                go(page) {
                    if (page < 1 || page > Number(this.meta.pages)) {
                        return;
                    }

                    this.load(page);
                },

                async load(page) {
                    const target = page || 1;

                    this.loading = true;
                    this.error = '';

                    const endpoint = this.tab === 'sales' ? 'history' : this.tab;

                    try {
                        const res = await window.App.requestEnvelope(
                            '/api/customers/' + opts.custId + '/' + endpoint + '?page=' + target
                        );

                        const data = res.data || {};

                        this.rows = data.rows || [];
                        this.meta = data.pagination || this.meta;
                        this.totalPaid = data.total_paid !== undefined ? Number(data.total_paid) : 0;
                    } catch (e) {
                        this.rows = [];
                        this.error = e.message || 'Error';
                    } finally {
                        this.loading = false;
                    }
                }
            };
        });
    });
})();
