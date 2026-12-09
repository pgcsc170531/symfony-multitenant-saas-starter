/**
 * purchase-order.js — create/edit and receive (P5).
 *
 * Two components:
 *
 *   poForm()     the order builder: pick a supplier and an outlet, search products,
 *                set ordered quantities. Editing keeps the existing lines and lets
 *                only their ORDERED quantity change (the legacy rule) — prices are
 *                captured at the door, not here.
 *   poReceive()  the receiving desk: per line quantity + cost + selling price, the
 *                discount and the supplier's tax percentage, with the totals shown
 *                live. When the last line is received the order closes and a supplier
 *                payable is posted; the "were these paid?" modal then pays it.
 *
 * Money is computed in integers of cents where it matters, then rounded to 2dp on
 * the way out, so the number the operator sees is the number that is stored.
 */
(function () {
    'use strict';

    const A = window.APP || {};

    function money(n) {
        return Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function round2(n) {
        return Math.round((Number(n) || 0) * 100) / 100;
    }

    document.addEventListener('alpine:init', function () {
        /* ------------------------------------------------------------ the builder */

        Alpine.data('poForm', function (config) {
            const cfg = config || {};

            return {
                mode: cfg.mode || 'create',
                saving: false,
                error: '',
                term: '',
                results: [],
                newLines: [],          // { code, name, qty }
                existing: cfg.existing || [], // { id, product_code, product_name, ordered_qty }

                async search() {
                    const q = (this.term || '').trim();

                    if (q.length < 1) {
                        this.results = [];
                        return;
                    }

                    try {
                        const data = await window.App.request('/api/purchase-orders/products?q=' + encodeURIComponent(q));
                        this.results = (data.products || []).slice(0, 20);
                    } catch (e) {
                        this.results = [];
                    }
                },

                add(p) {
                    const hit = this.newLines.find((l) => l.code === p.code);

                    if (hit) {
                        hit.qty += 1;
                    } else {
                        this.newLines.push({ code: p.code, name: p.name, qty: 1 });
                    }

                    this.term = '';
                    this.results = [];
                },

                remove(i) {
                    this.newLines.splice(i, 1);
                },

                get lineCount() {
                    return this.existing.length + this.newLines.length;
                },

                async submit() {
                    if (!this.$root.querySelector('[data-po-form]').reportValidity()) {
                        return;
                    }

                    this.saving = true;
                    this.error = '';

                    const form = this.$root.querySelector('[data-po-form]');
                    const body = {};

                    new FormData(form).forEach(function (value, key) {
                        body[key] = String(value);
                    });

                    this.newLines.forEach(function (line, i) {
                        body['code_' + (i + 1)] = line.code;
                        body['qty_' + (i + 1)] = String(line.qty);
                    });

                    const url = this.mode === 'create'
                        ? '/api/purchase-orders'
                        : '/api/purchase-orders/' + body.id;

                    try {
                        const res = await window.App.requestEnvelope(url, {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': A.csrf || '' },
                            body: body
                        });

                        this.toast(res.message || 'Saved.', 'ok');
                        window.setTimeout(function () {
                            window.location.href = res.redirect || '/purchase_order/po_view';
                        }, 900);
                    } catch (e) {
                        this.error = e.message;
                        this.saving = false;
                    }
                },

                async removeOrder() {
                    if (!window.confirm((A.strings?.delete || 'Delete') + '?')) { return; }

                    this.saving = true;
                    this.error = '';

                    try {
                        const res = await window.App.requestEnvelope('/api/purchase-orders/' + this.$root.querySelector('[name="id"]').value, {
                            method: 'DELETE',
                            headers: { 'X-CSRF-Token': A.csrf || '' }
                        });
                        this.toast(res.message || 'Deleted.', 'ok');
                        window.setTimeout(function () { window.location.href = '/purchase_order/po_view'; }, 900);
                    } catch (e) {
                        this.error = e.message;
                        this.saving = false;
                    }
                },

                money(n) {
                    return money(n);
                },

                toast(message, kind) {
                    const root = document.querySelector('[x-data^="shell"]');
                    if (root && window.Alpine) {
                        window.Alpine.$data(root).toast(message, kind);
                    }
                }
            };
        });

        /* --------------------------------------------------- return purchase orders */

        // x-data="returnPoForm({currency})" — type the PO number, load its lines,
        // choose what came back, submit. Nothing is written until submit succeeds.
        Alpine.data('returnPoForm', function (config) {
            const cfg = config || {};

            return {
                poNumber: '',
                order: null,
                items: [],
                note: '',
                loading: false,
                saving: false,
                currency: cfg.currency || '',

                toast(message, kind) {
                    const root = document.querySelector('[x-data^="shell"]');

                    if (root) {
                        try {
                            Alpine.$data(root).toast(message, kind || 'ok');
                        } catch (e) { /* no shell in this window */ }
                    }
                },

                money(value) {
                    return Number(value || 0).toLocaleString(undefined, {
                        minimumFractionDigits: 2,
                        maximumFractionDigits: 2
                    });
                },

                returnTotal() {
                    return this.items.reduce(function (sum, item) {
                        return sum + (Number(item.cost) || 0) * (Number(item.return_qty) || 0);
                    }, 0);
                },

                async retrieve() {
                    if (!this.poNumber.trim()) {
                        this.toast(A.strings?.enter_po_number || 'Enter the PO number', 'error');
                        return;
                    }

                    this.loading = true;

                    try {
                        const data = await window.App.request(
                            '/api/purchase-orders/lookup?po_number=' + encodeURIComponent(this.poNumber.trim())
                        );

                        this.order = data;
                        this.items = (data.items || []).map(function (item) {
                            return {
                                id: item.id,
                                product_code: item.product_code,
                                product_name: item.product_name,
                                received_qty: Number(item.received_qty) || 0,
                                cost: Number(item.cost) || 0,
                                return_qty: 0
                            };
                        });
                    } catch (err) {
                        this.order = null;
                        this.items = [];
                        this.toast(err.message, 'error');
                    }

                    this.loading = false;
                },

                async submit() {
                    if (!this.order) {
                        this.toast(A.strings?.enter_po_number || 'Enter the PO number', 'error');
                        return;
                    }

                    const chosen = this.items
                        .filter(function (item) { return Number(item.return_qty) > 0; })
                        .map(function (item) {
                            return { code: item.product_code, qty: item.return_qty, cost: item.cost };
                        });

                    if (chosen.length === 0) {
                        this.toast(A.strings?.enter_return_qty || 'Enter a return quantity', 'error');
                        return;
                    }

                    this.saving = true;

                    try {
                        const res = await window.App.requestEnvelope('/api/purchase-orders/returns', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': (window.APP || {}).csrf || '' },
                            body: { orig_po_id: this.order.id, note: this.note, items: chosen }
                        });

                        this.toast(res.message || 'Saved.', 'ok');
                        window.setTimeout(function () {
                            window.location.href = res.redirect || '/purchase_order/return_po_view';
                        }, 900);
                    } catch (err) {
                        this.toast(err.message, 'error');
                        this.saving = false;
                    }
                }
            };
        });

        /* --------------------------------------------------------------- reports */

        Alpine.data('poReport', function (config) {
            const cfg = config || {};

            return {
                start: cfg.start || '',
                end: cfg.end || '',
                rows: [],
                totals: { po_total: '0.00', po_sale: '0.00', margin: '0.00' },
                loaded: false,
                loading: false,
                error: '',

                label(status) {
                    const strings = A.strings || {};

                    if (Number(status) === 1) { return strings.created || 'Created'; }
                    if (Number(status) === 2) { return strings.checked_by_audit || 'Checked by Audit'; }

                    return strings.received_instock || 'Received in Stock';
                },

                async load() {
                    if (!this.start || !this.end) {
                        this.error = A.strings?.start_date || 'Choose a start date and an end date.';
                        return;
                    }

                    this.loading = true;
                    this.error = '';

                    try {
                        const data = await window.App.request(
                            '/api/purchase-orders/report?start_date=' + this.start + '&end_date=' + this.end
                        );

                        this.rows = data.rows || [];
                        this.totals = { po_total: data.po_total, po_sale: data.po_sale, margin: data.margin };
                        this.loaded = true;
                    } catch (e) {
                        this.error = e.message;
                    }

                    this.loading = false;
                },

                reset() {
                    this.rows = [];
                    this.loaded = false;
                    this.error = '';
                    this.totals = { po_total: '0.00', po_sale: '0.00', margin: '0.00' };
                }
            };
        });

        Alpine.data('poProductReport', function (config) {
            const cfg = config || {};

            return {
                start: cfg.start || '',
                end: cfg.end || '',
                supplier: '0',
                search: '',
                rows: [],
                summary: { total_qty: '0.00', total_cost: '0.00', total_value: '0.00' },
                loaded: false,
                loading: false,
                error: '',

                async load() {
                    if (!this.start || !this.end) {
                        this.error = A.strings?.start_date || 'Choose a start date and an end date.';
                        return;
                    }

                    this.loading = true;
                    this.error = '';

                    try {
                        const url = '/api/purchase-orders/product-report'
                            + '?start_date=' + this.start
                            + '&end_date=' + this.end
                            + '&supplier=' + this.supplier
                            + '&q=' + encodeURIComponent(this.search);

                        const data = await window.App.request(url);

                        this.rows = data.rows || [];
                        this.summary = {
                            total_qty: data.total_qty,
                            total_cost: data.total_cost,
                            total_value: data.total_value
                        };
                        this.loaded = true;
                    } catch (e) {
                        this.error = e.message;
                    }

                    this.loading = false;
                }
            };
        });

        /* ---------------------------------------------------------- the receiving desk */

        Alpine.data('poReceive', function (config) {
            const cfg = config || {};

            return {
                id: cfg.id || 0,
                taxPercent: cfg.taxPercent || 0,
                discount: cfg.discount || 0,
                returnChange: cfg.returnChange || 0,
                lines: cfg.lines || [],        // { id, product_code, product_name, ordered_qty, qty, cost, price, wholesale, exp_date }
                saving: false,
                error: '',
                paid: false,                   // "were these items paid?" — yes
                paying: false,
                payError: '',
                payableAmount: 0,
                payableBalance: 0,
                poNumber: cfg.poNumber || '',
                supplierName: cfg.supplierName || '',
                paymentDate: cfg.today || '',
                paymentMethodId: '',
                payNote: '',

                get gross() {
                    const sum = this.lines.reduce(function (s, l) {
                        return s + (Number(l.qty) || 0) * (Number(l.cost) || 0);
                    }, 0);

                    return round2(sum - (Number(this.discount) || 0));
                },

                get taxAmount() {
                    return round2(this.gross * ((Number(this.taxPercent) || 0) / 100));
                },

                get subTotal() {
                    return round2(this.gross - this.taxAmount);
                },

                get grandTotal() {
                    return round2(this.gross);
                },

                get nothingToReceive() {
                    return this.lines.every((l) => !(Number(l.qty) > 0));
                },

                money(n) {
                    return money(n);
                },

                async submit() {
                    if (this.nothingToReceive) {
                        this.error = 'Enter the quantity received for at least one line.';
                        return;
                    }

                    this.saving = true;
                    this.error = '';

                    const body = {
                        discount: this.discount,
                        tax_percent: this.taxPercent,
                        return_change: this.returnChange
                    };

                    this.lines.forEach(function (l) {
                        body['qty_' + l.id] = l.qty;
                        body['cost_' + l.id] = l.cost;
                        body['price_' + l.id] = l.price;
                        body['wholesale_' + l.id] = l.wholesale;
                        body['exp_date_' + l.id] = l.exp_date || '';
                    });

                    try {
                        const res = await window.App.requestEnvelope('/api/purchase-orders/' + this.id + '/receive', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': A.csrf || '' },
                            body: body
                        });

                        this.poNumber = res.data.po_number || this.poNumber;
                        this.supplierName = res.data.supplier_name || this.supplierName;
                        this.payableAmount = Number(res.data.payable_amount) || 0;
                        this.payableBalance = Number(res.data.payable_balance) || 0;
                        this.saving = false;

                        this.toast(res.message, 'ok');

                        // No payable means nothing to ask about: go to the order.
                        if (this.payableAmount <= 0) {
                            window.setTimeout(() => { window.location.href = '/purchase_order/viewpo?id=' + this.id; }, 900);
                            return;
                        }

                        // Otherwise the "were these items paid?" modal stays open.
                    } catch (e) {
                        this.error = e.message;
                        this.saving = false;
                    }
                },

                async settle() {
                    this.paying = true;
                    this.payError = '';

                    try {
                        await window.App.requestEnvelope('/api/purchase-orders/' + this.id + '/settle', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': A.csrf || '' },
                            body: {
                                payment_method_id: this.paymentMethodId,
                                payment_date: this.paymentDate,
                                note: this.payNote
                            }
                        });

                        window.location.href = '/purchase_order/viewpo?id=' + this.id;
                    } catch (e) {
                        this.payError = e.message;
                        this.paying = false;
                    }
                },

                later() {
                    window.location.href = '/purchase_order/viewpo?id=' + this.id;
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
})();
