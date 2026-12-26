/**
 * multi-branch.js — the multi-branch sales report (F3.4).
 *
 * The table is server-rendered on first paint; this component only runs when a
 * filter changes, then swaps in the READY tbody from `/api/reports/multi-branch`
 * and keeps the address bar shareable (the legacy page was a GET form too).
 *
 * Opening/closing quantities come from the server's reverse walk, so this file
 * never does stock arithmetic — it formats what the branch database said.
 */
(function () {
    'use strict';

    document.addEventListener('alpine:init', function () {
        Alpine.data('multiBranch', function (options) {
            const opts = options || {};
            const intro = opts.strings || {};
            const currency = opts.currency || '';
            const labels = opts.branchLabels || {};

            return {
                intro: intro,
                from: opts.from || '',
                to: opts.to || '',
                branch: opts.branch || 'all',

                branchRows: opts.branchRows || [],
                rows: opts.rows || [],
                summary: opts.summary || { qty_sold: 0, sales: 0, lines: 0, reporting: 0 },
                unavailable: opts.unavailable || [],
                // A branch in another currency is listed but never added to the
                // total; the banner that says so reads this list.
                excluded: opts.excluded || [],

                // Which tbody is on screen: the server rows until a filter runs.
                searched: false,
                loading: false,

                /* ------------------------------------------------------- filters */

                params() {
                    return new URLSearchParams({
                        start_date: this.from,
                        end_date: this.to,
                        branch_id: this.branch
                    });
                },

                branchLabel() {
                    if (!this.branch || this.branch === 'all') {
                        return intro.allBranches || '';
                    }

                    return labels[this.branch] || this.branch;
                },

                /** The five quick ranges, same arithmetic the legacy page used. */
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

                        return this.apply();
                    }

                    this.from = iso(from);
                    this.to = iso(today);

                    return this.apply();
                },

                async apply() {
                    this.loading = true;

                    try {
                        const res = await window.App.requestEnvelope('/api/reports/multi-branch?' + this.params().toString());

                        this.branchRows = res.data.branches || [];
                        this.rows = res.data.rows || [];
                        this.summary = res.data.summary || this.summary;
                        this.unavailable = res.data.unavailable || [];
                        this.excluded = res.data.excluded || [];
                        this.searched = true;

                        history.replaceState(null, '', '/reports/multi_branch_sales?' + this.params().toString());
                    } catch (e) {
                        this.toast(e.message, 'error');
                    } finally {
                        this.loading = false;
                    }
                },

                /* ----------------------------------------------------- rendering */

                num(value) {
                    return Number(value || 0).toLocaleString(undefined, {
                        minimumFractionDigits: 2,
                        maximumFractionDigits: 2
                    });
                },

                money(value) {
                    return currency + ' ' + this.num(value);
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