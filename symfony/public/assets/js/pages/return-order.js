/**
 * return-order.js — Create Return Order (P6).
 *
 * The cashier types a receipt id, the receipt's items become searchable, and only
 * the lines they pick are submitted — a customer bringing one item back must never
 * become a refund of the whole invoice.
 *
 * The browser never decides the refund: it shows the sum of what was picked, and the
 * server recomputes it from the receipt's own prices.
 */
(function () {
    'use strict';

    const A = window.APP || {};

    document.addEventListener('alpine:init', function () {
        Alpine.data('returnForm', function (config) {
            const cfg = config || {};

            return {
                saleId: '',
                order: null,
                items: [],
                term: '',
                open: false,
                remark: '',
                loading: false,
                saving: false,
                currency: cfg.currency || '',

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
                        } catch (e) { /* no shell in this window */ }
                    }
                },

                // Only the goods the customer actually brought back.
                matches() {
                    if (!this.order) { return []; }

                    const sold = this.order.items || [];
                    const term = String(this.term || '').trim().toLowerCase();

                    if (!term) { return sold; }

                    return sold.filter(function (item) {
                        return String(item.product_name || '').toLowerCase().indexOf(term) !== -1
                            || String(item.product_code || '').toLowerCase().indexOf(term) !== -1;
                    });
                },

                async retrieve() {
                    const id = String(this.saleId || '').trim();

                    if (!id) {
                        this.toast(A.strings?.enter_receipt_id || 'Enter the receipt id', 'error');
                        return;
                    }

                    this.loading = true;

                    try {
                        const invoice = await window.App.request('/returnorder/get_invoice_json?id=' + encodeURIComponent(id));

                        this.order = invoice;
                        this.items = [];
                        this.term = '';
                        this.open = false;
                    } catch (err) {
                        this.order = null;
                        this.items = [];
                        this.toast(err.message, 'error');
                    }

                    this.loading = false;
                },

                addItem(product) {
                    const already = this.items.some(function (item) {
                        return item.product_code === product.product_code;
                    });

                    if (already) {
                        this.toast(A.strings?.already_on_return || 'Already on the return', 'error');
                        this.term = '';
                        this.open = false;
                        return;
                    }

                    this.items.push({
                        product_code: product.product_code,
                        product_name: product.product_name,
                        price: product.price,
                        qty: product.qty,
                        return_qty: 1,
                        condition: '1'
                    });

                    this.term = '';
                    this.open = false;
                },

                removeItem(index) {
                    this.items.splice(index, 1);
                },

                refundTotal() {
                    return this.items.reduce(function (sum, item) {
                        return sum + (Number(item.price) || 0) * (Number(item.return_qty) || 0);
                    }, 0);
                },

                async submit() {
                    if (!this.order) {
                        this.toast(A.strings?.enter_receipt_id || 'Enter the receipt id', 'error');
                        return;
                    }

                    const picked = this.items.filter(function (item) {
                        return Number(item.return_qty) > 0;
                    });

                    if (picked.length === 0) {
                        this.toast(A.strings?.pick_at_least_one || 'Pick at least one item', 'error');
                        return;
                    }

                    const tooMany = picked.filter(function (item) {
                        return Number(item.return_qty) > Number(item.qty);
                    });

                    if (tooMany.length > 0) {
                        this.toast(A.strings?.return_qty_exceeds_sold || 'More than was sold', 'error');
                        return;
                    }

                    if (!window.confirm(A.strings?.are_you_confirm_return || 'Create this return?')) {
                        return;
                    }

                    this.saving = true;

                    try {
                        const res = await window.App.requestEnvelope('/api/return-orders', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': (window.APP || {}).csrf || '' },
                            body: {
                                sale_id: this.order.id,
                                remark: this.remark,
                                items: picked.map(function (item) {
                                    return {
                                        code: item.product_code,
                                        qty: item.return_qty,
                                        condition: item.condition
                                    };
                                })
                            }
                        });

                        this.toast(res.message || 'Saved.', 'ok');
                        window.setTimeout(function () {
                            window.location.href = res.redirect || '/returnorder/create_return';
                        }, 800);
                    } catch (err) {
                        this.toast(err.message, 'error');
                        this.saving = false;
                    }
                }
            };
        });

        // x-data="returnReport({currency, isOwner, ownOutlet, today})"
        Alpine.data('returnReport', function (config) {
            const cfg = config || {};

            return {
                outlet: cfg.isOwner ? '-' : String(cfg.ownOutlet || ''),
                paid: '-',
                start: '',
                end: '',
                rows: [],
                totals: { subtotal: 0, tax: 0, grandtotal: 0 },
                defective: { count: 0, value: 0 },
                loading: false,
                searched: false,
                currency: cfg.currency || '',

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

                async search() {
                    if (!this.start || !this.end) {
                        this.toast('Please select a date range!', 'error');
                        return;
                    }

                    this.loading = true;

                    const params = new URLSearchParams({
                        outlet: this.outlet || '-',
                        paid: this.paid || '-',
                        start_date: this.start,
                        end_date: this.end
                    });

                    try {
                        const data = await window.App.request('/returnorder/return_report_json?' + params.toString());

                        this.rows = data.rows || [];
                        this.totals = data.totals || { subtotal: 0, tax: 0, grandtotal: 0 };
                        this.defective = data.defective || { count: 0, value: 0 };
                        this.searched = true;
                    } catch (err) {
                        this.toast(err.message, 'error');
                    }

                    this.loading = false;
                },

                reset() {
                    this.outlet = cfg.isOwner ? '-' : String(cfg.ownOutlet || '');
                    this.paid = '-';
                    this.start = '';
                    this.end = '';
                    this.rows = [];
                    this.totals = { subtotal: 0, tax: 0, grandtotal: 0 };
                    this.defective = { count: 0, value: 0 };
                    this.searched = false;
                }
            };
        });
    });
})();
