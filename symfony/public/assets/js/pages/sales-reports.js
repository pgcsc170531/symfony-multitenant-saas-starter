/**
 * sales-reports.js — the three sales reports (F3.2).
 *
 * One file, three small components: the sales report, retail sales, and sold by
 * products. Each paints its figures server-side on first load and then only
 * replaces its table, so a slow query never leaves a screen full of zeros.
 */
(function () {
    'use strict';

    document.addEventListener('alpine:init', function () {
        /** Shared plumbing: money, the quick ranges, the export link, toasts. */
        function base(opts, endpoint, exportPath) {
            const o = opts || {};
            const intro = o.strings || {};
            const currency = o.currency || '';

            return {
                intro: intro,
                from: o.from || '',
                to: o.to || '',
                rows: [],
                loading: false,
                error: '',

                money(value) {
                    return currency + ' ' + Number(value || 0).toLocaleString(undefined, {
                        minimumFractionDigits: 2,
                        maximumFractionDigits: 2
                    });
                },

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
                        this.to = iso(new Date(today.getFullYear(), today.getMonth() + 1, 0));
                    } else if (kind === 'lastmonth') {
                        from = new Date(today.getFullYear(), today.getMonth() - 1, 1);
                        this.to = iso(new Date(today.getFullYear(), today.getMonth(), 0));
                    }

                    this.from = iso(from);

                    return this.load();
                },

                async fetchInto(url, onDone) {
                    this.loading = true;
                    this.error = '';

                    try {
                        const res = await window.App.requestEnvelope(url);
                        onDone(res.data || {});
                        history.replaceState(null, '', this.pageUrl());
                    } catch (e) {
                        this.error = e.message;
                        this.toast(e.message, 'error');
                    } finally {
                        this.loading = false;
                    }
                },

                pageUrl() {
                    return location.pathname + '?' + this.params().toString();
                },

                exportUrl() {
                    return exportPath + '?' + this.params().toString();
                },

                toast(message, kind) {
                    const root = document.querySelector('[x-data^="shell"]');

                    if (root && window.Alpine) {
                        try {
                            window.Alpine.$data(root).toast(message, kind || 'ok');
                        } catch (e) { /* printing has no shell */ }
                    }
                }
            };
        }

        /* ------------------------------------------------------- sales report */

        Alpine.data('salesReport', function (opts) {
            const o = opts || {};

            return Object.assign(base(o, '/api/reports/sales', '/api/reports/sales/export'), {
                outlet: Number(o.outlet || 0),
                user: Number(o.user || 0),
                payment: Number(o.payment || 0),
                totals: o.totals || {},

                init() {
                    this.load();
                },

                params() {
                    const url = new URLSearchParams({ from: this.from, to: this.to });

                    url.set('outlet', String(this.outlet || '-'));
                    url.set('user', String(this.user || '-'));
                    url.set('payment', String(this.payment || '-'));

                    return url;
                },

                load() {
                    return this.fetchInto('/api/reports/sales?' + this.params().toString(), (data) => {
                        this.rows = data.rows || [];
                        this.totals = data.totals || this.totals;
                    });
                }
            });
        });

        /* -------------------------------------------------------- retail sales */

        Alpine.data('retailSales', function (opts) {
            const o = opts || {};

            return Object.assign(base(o, '/api/reports/retail-sales', '/api/reports/retail-sales/export'), {
                total: Number(o.total || 0),
                qty: Number(o.qty || 0),
                products: Number(o.products || 0),

                init() {
                    this.load();
                },

                params() {
                    return new URLSearchParams({ from: this.from, to: this.to });
                },

                load() {
                    return this.fetchInto('/api/reports/retail-sales?' + this.params().toString(), (data) => {
                        this.rows = data.rows || [];
                        this.total = data.total || 0;
                        this.qty = data.qty || 0;
                        this.products = this.rows.length;
                    });
                }
            });
        });

        /* ---------------------------------------------------- sold by products */

        Alpine.data('soldByProducts', function (opts) {
            const o = opts || {};

            return Object.assign(base(o, '/api/reports/sold-by-products', '/api/reports/sold-by-products/export'), {
                outlet: Number(o.outlet || 0),
                user: Number(o.user || 0),
                includeUnsold: !!o.includeUnsold,
                qtySummary: o.summary || {},

                init() {
                    this.load();
                },

                params() {
                    const url = new URLSearchParams({ from: this.from, to: this.to });

                    url.set('outlet', String(this.outlet || '-'));
                    url.set('user', String(this.user || '-'));
                    url.set('include_unsold', this.includeUnsold ? '1' : '0');

                    return url;
                },

                load() {
                    return this.fetchInto('/api/reports/sold-by-products?' + this.params().toString(), (data) => {
                        this.rows = data.rows || [];
                        this.qtySummary = data.summary || {};
                    });
                }
            });
        });
    });
})();
