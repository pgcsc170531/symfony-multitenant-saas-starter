/**
 * pnl.js — the profit and loss report (F3.1).
 *
 * The four figures arrive with the page (server-rendered from the same call that
 * fills the table). This component owns the table and the filter round trip; every
 * number it prints comes from the endpoint, never from local arithmetic, so the
 * totals in the footer and the cards above cannot drift apart.
 */
(function () {
    'use strict';

    document.addEventListener('alpine:init', function () {
        Alpine.data('pnlReport', function (options) {
            const opts = options || {};
            const intro = opts.strings || {};
            const currency = opts.currency || '';

            return {
                intro: intro,
                from: opts.from || '',
                to: opts.to || '',
                outlet: Number(opts.outlet || 0),
                totals: opts.totals || {},
                rows: [],
                loading: false,
                error: '',

                init() {
                    this.load();
                },

                /* ------------------------------------------------------- filters */

                range(kind) {
                    const today = new Date();
                    const iso = (d) => d.toISOString().slice(0, 10);
                    let from = new Date(today);

                    if (kind === 'month') {
                        from = new Date(today.getFullYear(), today.getMonth(), 1);
                        this.to = iso(new Date(today.getFullYear(), today.getMonth() + 1, 0));
                    } else if (kind === 'lastmonth') {
                        from = new Date(today.getFullYear(), today.getMonth() - 1, 1);
                        this.to = iso(new Date(today.getFullYear(), today.getMonth(), 0));
                    } else if (kind === '30') {
                        from = new Date(today.getTime() - 29 * 86400000);
                        this.to = iso(today);
                    } else if (kind === 'year') {
                        from = new Date(today.getFullYear(), 0, 1);
                        this.to = iso(today);
                    }

                    this.from = iso(from);

                    return this.load();
                },

                apply() {
                    return this.load();
                },

                params() {
                    const url = new URLSearchParams({ from: this.from, to: this.to });

                    if (this.outlet > 0) {
                        url.set('outlet', String(this.outlet));
                    } else {
                        url.set('outlet', '-');
                    }

                    return url;
                },

                async load() {
                    this.loading = true;
                    this.error = '';

                    try {
                        const res = await window.App.requestEnvelope('/api/pnl/report?' + this.params().toString());

                        this.rows = res.data.rows || [];
                        this.totals = res.data.totals || this.totals;

                        history.replaceState(null, '', '/pnl/pnl_report?' + this.params().toString());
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

                exportUrl() {
                    return '/api/pnl/export?' + this.params().toString();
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
        });
    });
})();
