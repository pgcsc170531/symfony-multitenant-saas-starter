/**
 * pos-edit-sale.js — the edit-sale screen (F4.2).
 *
 * Port of the Alpine component inside `pos_edit_sale.php`: the basket editor,
 * the live balance-impact panel, the settlement choice for a paid sale, and the
 * PUT /api/sales/{id} write through api.js (CSRF + JSON envelope in one place).
 */
(function () {
    'use strict';

    function toast(message, kind) {
        const root = document.querySelector('[x-data^="shell"]');

        if (root && window.Alpine) {
            try {
                window.Alpine.$data(root).toast(message, kind || 'ok');
            } catch (e) { /* shell not on the page */ }
        }
    }

    document.addEventListener('alpine:init', function () {
        Alpine.data('editSale', function (init) {
            return {
                orderId: init.orderId,
                items: (init.items || []).map(function (it) {
                    return {
                        pcode: it.pcode,
                        name: it.name,
                        price: Number(it.price) || 0,
                        qty: Number(it.qty) || 0
                    };
                }),
                products: init.products || [],
                allowPriceAdjust: !!init.allowPriceAdjust,
                currency: init.currency || '',
                taxPercent: Number(init.taxPercent) || 0,
                discountPct: Number(init.discountPct) || 0,
                discountTotal: Number(init.discountTotal) || 0,
                oldGrandtotal: Number(init.oldGrandtotal) || 0,
                paidAmt: Number(init.paidAmt) || 0,
                wasPaid: !!init.wasPaid,
                settleMode: 'account',
                settleMethod: Number(init.settleMethod) || 1,
                csrf: init.csrf || '',
                labels: init.labels || {},
                saving: false,
                prodSearch: '',
                prodResults: [],

                money(n) {
                    return (parseFloat(n) || 0).toLocaleString('en-US', {
                        minimumFractionDigits: 2,
                        maximumFractionDigits: 2
                    });
                },
                round2(n) { return Math.round((parseFloat(n) || 0) * 100) / 100; },
                lineTotal(it) { return this.round2((Number(it.price) || 0) * (Number(it.qty) || 0)); },
                subtotal() {
                    return this.items.reduce(function (s, it) {
                        return s + (Number(it.price) || 0) * (Number(it.qty) || 0);
                    }, 0);
                },
                discountAmt() {
                    const gross = this.subtotal();

                    if (this.discountPct > 0) { return this.round2(gross * (this.discountPct / 100)); }
                    if (this.discountTotal > 0) { return this.round2(Math.min(this.discountTotal, gross)); }

                    return 0;
                },
                taxable() { return this.round2(this.subtotal() - this.discountAmt()); },
                taxAmt() { return this.round2(this.taxable() * (this.taxPercent / 100)); },
                newTotal() { return this.round2(this.taxable() + this.taxAmt()); },
                difference() { return this.round2(this.newTotal() - this.oldGrandtotal); },
                diffClass() {
                    const d = this.difference();

                    if (d > 0) { return 'text-red-600'; }
                    if (d < 0) { return 'text-emerald-600'; }

                    return 'text-gray-900';
                },
                diffLabel() {
                    const d = this.difference();

                    if (!this.wasPaid) {
                        return d === 0 ? this.labels.noChange : this.labels.autoAdjust;
                    }
                    if (d > 0) { return this.labels.owes; }
                    if (d < 0) { return this.labels.owed; }

                    return this.labels.noChange;
                },
                plus(i) {
                    const it = this.items[i];
                    it.qty = (parseFloat(it.qty) || 0) + 1;
                },
                minus(i) {
                    const it = this.items[i];
                    const n = (parseFloat(it.qty) || 0) - 1;

                    if (n < 1) {
                        toast(this.labels.minQty || '', 'error');
                        return;
                    }
                    it.qty = n;
                },
                setQty(i, v) {
                    const it = this.items[i];
                    const n = parseFloat(v);
                    it.qty = (isNaN(n) || n < 1) ? 1 : n;
                },
                removeItem(i) { this.items.splice(i, 1); },

                tokenMatch(name, code, term) {
                    const t = String(term || '').toLowerCase().trim();

                    if (!t) { return true; }

                    const n = String(name || '').toLowerCase();
                    const c = String(code || '').toLowerCase();
                    const tokens = t.split(/\s+/);

                    for (let i = 0; i < tokens.length; i++) {
                        if (tokens[i] && n.indexOf(tokens[i]) === -1 && c.indexOf(tokens[i]) === -1) {
                            return false;
                        }
                    }

                    return true;
                },
                searchProducts(term) {
                    const t = String(term || '').toLowerCase().trim();

                    if (!t) { return []; }

                    const hits = [];
                    const seen = {};

                    for (let i = 0; i < this.products.length; i++) {
                        const p = this.products[i];
                        const key = String(p.code || '');

                        if (seen[key]) { continue; }
                        if (!this.tokenMatch(p.name, p.code, t)) { continue; }
                        seen[key] = true;
                        hits.push(p);
                    }

                    const rank = function (code) {
                        if (code === t) { return 0; }
                        if (code.indexOf(t) === 0) { return 1; }
                        return 2;
                    };

                    hits.sort(function (a, b) {
                        return rank(String(a.code || '').toLowerCase()) - rank(String(b.code || '').toLowerCase());
                    });

                    return hits.slice(0, 10);
                },
                onProdInput() { this.prodResults = this.searchProducts(this.prodSearch); },
                closeProdResults() { this.prodResults = []; },
                focusProd() { this.prodResults = this.searchProducts(this.prodSearch); },
                selectProd(p) {
                    const code = (p && p.code) ? p.code : '';

                    if (!code) { return; }

                    this.prodSearch = '';
                    this.closeProdResults();
                    this.addProduct(code);
                },
                addByTyped() {
                    const typed = (this.prodSearch || '').trim();

                    if (!typed) { return; }

                    const hit = this.products.find(function (p) {
                        return String(p.code || '').toLowerCase() === typed.toLowerCase();
                    });

                    if (hit) {
                        this.selectProd(hit);
                        return;
                    }

                    const results = this.searchProducts(typed);

                    if (results.length > 0) { this.selectProd(results[0]); }
                },
                addProduct(code) {
                    const p = this.products.find(function (x) { return String(x.code) === String(code); });

                    if (!p) { return; }

                    const existing = this.items.find(function (it) { return String(it.pcode) === String(code); });

                    if (existing) {
                        existing.qty = (Number(existing.qty) || 0) + 1;
                        return;
                    }

                    this.items.push({
                        pcode: p.code,
                        name: p.name,
                        price: Number(p.price) || 0,
                        qty: 1
                    });
                },

                async submit() {
                    if (this.saving) { return; }
                    if (!this.items.length) {
                        toast(this.labels.minQty || '', 'error');
                        return;
                    }

                    this.saving = true;

                    try {
                        await window.App.requestEnvelope('/api/sales/' + this.orderId, {
                            method: 'PUT',
                            headers: { 'X-CSRF-Token': this.csrf },
                            body: {
                                items: this.items.map(function (it) {
                                    return {
                                        code: it.pcode,
                                        price: Number(it.price) || 0,
                                        qty: Number(it.qty) || 0
                                    };
                                }),
                                settle_mode: this.settleMode,
                                settle_payment_method: this.settleMethod
                            }
                        });
                        window.location.href = '/pos/view_invoice?id=' + this.orderId;
                    } catch (e) {
                        toast((e && e.message) || this.labels.editFailed || '', 'error');
                    } finally {
                        this.saving = false;
                    }
                }
            };
        });
    });
})();