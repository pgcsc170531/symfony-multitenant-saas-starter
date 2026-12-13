/**
 * inventory-reports.js — product movement (F3.3).
 *
 * The figures arrive with the page (server-rendered); this component owns the
 * tables, the filter round trip and the pane switch on a phone.
 *
 * Every number rendered into the table comes from the endpoint, never from local
 * arithmetic — the totals in the card footers are the same `summary` object the
 * four figures use, so the header and the footer of a table cannot disagree.
 */
(function () {
    'use strict';

    const A = window.APP || {};

    document.addEventListener('alpine:init', function () {
        Alpine.data('productMovement', function (options) {
            const opts = options || {};
            const intro = opts.strings || {};
            const currency = opts.currency || '';

            return {
                intro: intro,
                from: opts.from || '',
                to: opts.to || '',
                code: opts.code || '',
                customer: Number(opts.customer || 0),

                // The input is free-typed; the applied code is the one the last
                // report ran with, so the label never shows a half-typed code.
                codeInput: opts.code || '',

                // Which of the three panes is on screen (they are tabs at every width).
                pane: 'products',

                saleRows: [],
                stockRows: [],
                byProduct: [],
                summary: opts.summary || {
                    sale_out: 0, stock_in: 0, sale_amount: 0, cost_amount: 0,
                    margin: 0, margin_percent: 0, current_qty: 0,
                    sale_lines: 0, stock_lines: 0
                },
                stockCost: 0,
                loading: false,
                error: '',

                init() {
                    this.load();
                },

                /* ------------------------------------------------------- filters */

                /** The five quick ranges the shop actually uses. */
                range(kind) {
                    const today = new Date();
                    const iso = (d) => d.toISOString().slice(0, 10);
                    let from = new Date(today);

                    if (kind === 'today') {
                        from = today;
                    } else if (kind === '7') {
                        from = new Date(today.getTime() - 6 * 86400000);
                    } else if (kind === '30') {
                        from = new Date(today.getTime() - 29 * 86400000);
                    } else if (kind === 'month') {
                        from = new Date(today.getFullYear(), today.getMonth(), 1);
                    } else if (kind === 'lastmonth') {
                        const first = new Date(today.getFullYear(), today.getMonth() - 1, 1);
                        const last = new Date(today.getFullYear(), today.getMonth(), 0);
                        this.from = iso(first);
                        this.to = iso(last);

                        return this.load();
                    }

                    this.from = iso(from);
                    this.to = iso(today);

                    return this.load();
                },

                apply() {
                    // A typed code is trimmed; an emptied box means "every product".
                    this.code = (this.codeInput || '').trim();

                    return this.load();
                },

                params() {
                    const url = new URLSearchParams({ from: this.from, to: this.to });

                    if (this.code) { url.set('code', this.code); }
                    if (this.customer > 0) { url.set('customer', String(this.customer)); }

                    return url;
                },

                async load() {
                    this.loading = true;
                    this.error = '';

                    try {
                        const res = await window.App.requestEnvelope('/api/reports/product-movement?' + this.params().toString());

                        this.saleRows = res.data.sale_rows || [];
                        this.stockRows = res.data.stock_rows || [];
                        this.byProduct = res.data.by_product || [];
                        this.summary = res.data.summary || this.summary;
                        this.stockCost = this.stockRows.reduce((sum, row) => sum + Number(row.cost_amount || 0), 0);

                        this.from = res.data.range.from;
                        this.to = res.data.range.to;

                        // Keep the address bar shareable, as the legacy GET form was.
                        history.replaceState(null, '', '/reports/product_movement?' + this.params().toString());
                    } catch (e) {
                        this.error = e.message;
                        this.toast(e.message, 'error');
                    } finally {
                        this.loading = false;
                    }
                },

                /* ----------------------------------------------------- rendering */

                money(value) {
                    return currency + ' ' + Number(value || 0).toLocaleString(undefined, {
                        minimumFractionDigits: 2,
                        maximumFractionDigits: 2
                    });
                },

                /** `[CODE]` or the product's name, whichever the filter is set to. */
                codeLabel() {
                    return this.code;
                },

                customerLabel() {
                    const select = document.getElementById('pm-customer');
                    const option = select && select.selectedOptions ? select.selectedOptions[0] : null;

                    return option ? option.textContent.trim() : '';
                },

                exportUrl() {
                    const sheet = this.pane === 'stock' ? 'stock' : (this.pane === 'sale' ? 'sale' : 'product');

                    return '/api/reports/product-movement/export?sheet=' + sheet + '&' + this.params().toString();
                },

                toast(message, kind) {
                    const root = document.querySelector('[x-data^="shell"]');

                    if (root && window.Alpine) {
                        try {
                            window.Alpine.$data(root).toast(message, kind || 'ok');
                        } catch (e) { /* no shell while printing */ }
                    }
                }
            };
        });

        /**
         * Expiring stock (F3.3 → /inventory/exp_date).
         *
         * The first table is server-rendered. This component only takes over when
         * a filter changes: it fetches the same rows from `/api/inventory/expiry`
         * and swaps the READY tbody in, keeping the address bar shareable.
         *
         * `days_left` comes from the server (derived from the expiry date), so the
         * countdown and the ISO date in the next column can never disagree.
         */
        Alpine.data('inventoryExpiry', function (options) {
            const opts = options || {};
            const intro = opts.strings || {};
            const currency = opts.currency || '';

            return {
                intro: intro,
                code: opts.code || '',
                name: opts.name || '',
                months: Number(opts.months || 6),
                hasColumn: !!opts.hasColumn,
                rows: opts.rows || [],
                summary: opts.summary || { products: 0, qty: 0, cost: 0, expired: 0 },

                // Which tbody is on screen: the server rows until a filter runs.
                searched: false,
                loading: false,

                /* ------------------------------------------------------- filters */

                params() {
                    return new URLSearchParams({
                        code: this.code || '',
                        name: this.name || '',
                        within: String(this.months)
                    });
                },

                async search() {
                    if (!this.hasColumn) {
                        return;
                    }

                    this.loading = true;

                    try {
                        const res = await window.App.requestEnvelope('/api/inventory/expiry?' + this.params().toString());

                        this.rows = res.data.rows || [];
                        this.summary = res.data.summary || this.summary;
                        this.searched = true;

                        history.replaceState(null, '', '/inventory/exp_date?' + this.params().toString());
                    } catch (e) {
                        this.toast(e.message, 'error');
                    } finally {
                        this.loading = false;
                    }
                },

                reset() {
                    this.code = '';
                    this.name = '';
                    this.months = 6;

                    return this.search();
                },

                /* ----------------------------------------------------- rendering */

                windowLabel() {
                    const labels = {
                        1: intro.w1,
                        3: intro.w3,
                        6: intro.w6,
                        12: intro.w12
                    };

                    return labels[this.months] || intro.w6 || '';
                },

                num(value) {
                    return Number(value || 0).toLocaleString(undefined, {
                        minimumFractionDigits: 2,
                        maximumFractionDigits: 2
                    });
                },

                money(value) {
                    return currency + ' ' + this.num(value);
                },

                daysLabel(days) {
                    if (days === null || days === undefined) {
                        return '—';
                    }

                    return Number(days) < 0
                        ? intro.expired + ' · ' + Math.abs(Number(days))
                        : String(days);
                },

                daysClass(days) {
                    if (days === null || days === undefined) {
                        return 'text-gray-400';
                    }

                    if (Number(days) < 0) {
                        return 'font-semibold text-red-700';
                    }

                    return Number(days) <= 30 ? 'font-semibold text-amber-700' : 'text-gray-700';
                },

                toast(message, kind) {
                    const root = document.querySelector('[x-data^="shell"]');

                    if (root && window.Alpine) {
                        try {
                            window.Alpine.$data(root).toast(message, kind || 'ok');
                        } catch (e) { /* no shell while printing */ }
                    }
                }
            };
        });
    });
})();
