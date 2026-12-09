/**
 * sales.js — Today's Sales (P6).
 *
 * The screen is drawn from ONE JSON answer: the outlet cards, today's rows and the
 * day's figures. Changing outlet or searching asks again; nothing reloads the page.
 *
 * "Sales of today" and "money received today" are deliberately two groups, because
 * a balance settled today on last month's invoice is money in today and no sale
 * today. The server keeps them apart; this file only draws them.
 */
(function () {
    'use strict';

    const A = window.APP || {};

    document.addEventListener('alpine:init', function () {
        Alpine.data('todaySales', function (config) {
            const cfg = config || {};

            return {
                outlets: [],
                rows: [],
                totals: {
                    discount: 0, total_amount: 0, debit: 0, returns: 0, cash: 0,
                    transfer: 0, pos_amount: 0, pos: 0, deposit: 0, repayment: 0,
                    margin: 0, margin_percent: 0, collected: 0
                },
                grand_total_all: 0,
                grand_margin: 0,
                grand_margin_percent: 0,
                selected: 0,
                search: '',
                loading: true,

                currency: cfg.currency || '',
                labels: cfg.labels || { show: 'Show', hide: 'Hide', margin: 'Gross margin' },
                canEdit: !!cfg.canEdit,
                canDelete: !!cfg.canDelete,

                money(value) {
                    return this.currency + Number(value || 0).toLocaleString(undefined, {
                        minimumFractionDigits: 2,
                        maximumFractionDigits: 2
                    });
                },

                totalOrders() {
                    return this.outlets.reduce(function (sum, outlet) {
                        return sum + (outlet.count || 0);
                    }, 0);
                },

                async load() {
                    this.loading = true;

                    const params = new URLSearchParams();

                    if (this.selected) { params.set('outlet_id', this.selected); }
                    if (this.search.trim()) { params.set('search', this.search.trim()); }

                    try {
                        const data = await window.App.request('/sales/list_sales_json?' + params.toString());

                        this.outlets = data.outlets || [];
                        this.rows = data.rows || [];
                        this.totals = data.totals || this.totals;
                        this.grand_total_all = data.grand_total_all || 0;
                        this.grand_margin = data.grand_margin || 0;
                        this.grand_margin_percent = data.grand_margin_percent || 0;
                    } catch (e) {
                        this.toast(e.message, 'error');
                    }

                    this.loading = false;
                },

                select(id) {
                    this.selected = id;
                    this.load();
                },

                resetFilters() {
                    this.search = '';
                    this.selected = 0;
                    this.load();
                },

                toast(message, kind) {
                    const root = document.querySelector('[x-data^="shell"]');

                    if (root) {
                        try {
                            Alpine.$data(root).toast(message, kind || 'ok');
                        } catch (e) { /* no shell here */ }
                    }
                },

                // The sale receipt is the till's own window; a return has its own slip.
                printReceipt(id, type) {
                    const url = type === '1'
                        ? '/pos/view_invoice?id=' + id
                        : '/returnorder/printReturn?return_id=' + id;

                    window.open(url, '', 'width=380,height=550');
                },

                editSale(id) {
                    window.location.href = '/pos/edit_sale?id=' + id;
                },

                // Deleting reverses the stock and wipes the sale's payments, so it
                // goes through the JSON endpoint with the CSRF header and then
                // reloads the figures — never a page navigation that looks like it
                // might have worked.
                async deleteSale(id) {
                    if (!window.confirm('Are you sure you want to delete this sale?')) { return; }

                    try {
                        const res = await window.App.requestEnvelope('/api/sales/' + id, {
                            method: 'DELETE',
                            headers: { 'X-CSRF-Token': (window.APP || {}).csrf || '' }
                        });

                        this.toast(res.message || 'Deleted.', 'ok');
                        await this.load();
                    } catch (err) {
                        this.toast(err.message, 'error');
                    }
                }
            };
        });
    });
})();
