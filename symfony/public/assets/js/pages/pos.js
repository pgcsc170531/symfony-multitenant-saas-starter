/**
 * pos.js — the till (P3b).
 *
 * The money rules live on the SERVER (`POST /api/pos/sale` re-checks every floor).
 * This file only has to be honest about them on screen: it clamps a price at cost,
 * caps the discount at cost, and refuses to let a walk-in buy on credit — the same
 * three rules the cashier would hit anyway, shown before the sale rather than after
 * a refusal.
 *
 * Arithmetic mirrors the CI3 till exactly:
 *   gross    = Σ price × qty
 *   discount = "N" -> N ; "N%" -> gross × N/100
 *   net      = gross − discount
 *   tax      = net × taxPercent/100
 *   payable  = net + tax
 */
(function () {
    'use strict';

    const A = window.APP || {};

    document.addEventListener('alpine:init', function () {
        Alpine.data('till', function () {
            return {
                /* ---- catalogue ---- */
                products: A.products || [],
                q: '',
                priceMode: 'retail',
                currency: A.currency || '',
                taxPercent: Number(A.tax_percent || 0),

                /* ---- cart ---- */
                items: [],
                discount: '',
                discountHint: '',

                /* ---- payer ---- */
                customerId: String(A.walk_in_id || '0'),
                customerName: '',
                walkInName: '',
                paidBy: '1',
                cash: 0,
                posAmount: 0,
                bankAmount: 0,
                useDeposit: false,
                depositAvailable: 0,

                /* ---- ui ---- */
                customerOpen: false,
                customerQ: '',
                customerResults: [],
                payOpen: false,
                saving: false,
                error: '',
                toasts: [],
                nextToastId: 1,

                init() {
                    this.customerId = String(A.walk_in_id || '0');
                    this.customerName = '';

                    // A walk-in buyer is the common case; the till opens on it, exactly
                    // like the legacy screen, so nobody has to pick a customer to sell
                    // a bottle of water.
                    this.searchCustomers();
                },

                /* ------------------------------------------------------- catalogue */

                priceOf(p) {
                    const retail = Number(p.retail || 0);
                    const wholesale = Number(p.wholesale || 0);

                    if (this.priceMode === 'wholesale' && wholesale > 0) {
                        return wholesale;
                    }

                    return retail;
                },

                setPriceMode(mode) {
                    this.priceMode = mode;

                    // Re-price what is already in the cart: a mode change is a decision
                    // about the whole sale, not about the next item only.
                    this.items.forEach((it) => {
                        const p = this.products.find((x) => x.code === it.code);
                        if (p) {
                            it.price = Math.max(this.priceOf(p), Number(it.cost || 0));
                        }
                    });
                },

                async search() {
                    const url = new URL('/api/pos/products', location.origin);
                    url.searchParams.set('outlet', String(A.outlet ? A.outlet.id : 0));
                    if (this.q.trim() !== '') { url.searchParams.set('q', this.q.trim()); }

                    try {
                        const data = await window.App.request(url.toString());
                        this.products = data.products || [];
                    } catch (e) {
                        this.toast(e.message, 'error');
                    }
                },

                /* ------------------------------------------------------------ cart */

                add(p) {
                    const existing = this.items.find((it) => it.code === p.code);
                    const price = Math.max(this.priceOf(p), 0);

                    if (existing) {
                        existing.qty = this.roundQty(Number(existing.qty) + 1);
                        return;
                    }

                    this.items.push({
                        code: p.code,
                        name: p.name,
                        price: price,
                        qty: 1,
                        cost: Number(p.cost || 0),
                    });
                },

                remove(i) {
                    this.items.splice(i, 1);
                },

                bumpQty(i, delta) {
                    const it = this.items[i];
                    const next = this.roundQty(Number(it.qty) + delta);

                    if (next <= 0) {
                        this.items.splice(i, 1);
                        return;
                    }

                    it.qty = next;
                },

                normaliseQty(i) {
                    const it = this.items[i];
                    it.qty = Math.max(0.001, this.roundQty(Number(it.qty) || 0));
                },

                roundQty(q) {
                    return Math.round((Number(q) || 0) * 1000) / 1000;
                },

                /* ------------------------------------------------------------ math */

                gross() {
                    return this.items.reduce((s, it) => s + (Number(it.price) || 0) * (Number(it.qty) || 0), 0);
                },

                discAmt() {
                    const d = String(this.discount || '').trim();
                    if (d === '' || d === '0') { return 0; }
                    if (d.indexOf('%') >= 0) { return this.gross() * ((parseFloat(d) || 0) / 100); }

                    return parseFloat(d) || 0;
                },

                net() {
                    return Math.max(0, this.gross() - this.discAmt());
                },

                taxAmt() {
                    return this.net() * (this.taxPercent / 100);
                },

                grandTotal() {
                    return this.net() + this.taxAmt();
                },

                qtyTotal() {
                    return this.roundQty(this.items.reduce((s, it) => s + (Number(it.qty) || 0), 0));
                },

                lineTotal(it) {
                    return (Number(it.price) || 0) * (Number(it.qty) || 0);
                },

                costTotal() {
                    return this.items.reduce((s, it) => s + (Number(it.cost) || 0) * (Number(it.qty) || 0), 0);
                },

                /**
                 * The discount floor, shown while typing instead of as a refusal after
                 * submit: a sale may reduce profit, never turn into a loss.
                 */
                clampDiscount() {
                    const cost = this.costTotal();

                    if (cost <= 0) { this.discountHint = ''; return; }

                    if (this.net() + 0.004 < cost) {
                        const max = Math.max(0, this.gross() - cost);
                        this.discount = max.toFixed(2);
                        this.discountHint = (A.strings?.discount_max_allowed || 'Maximum') + ': ' + this.money(max);
                        return;
                    }

                    this.discountHint = '';
                },

                money(n) {
                    return (Number(n) || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                },

                /* --------------------------------------------------------- customers */

                get isWalkIn() {
                    return String(this.customerId) === String(A.walk_in_id || '0');
                },

                openCustomers() {
                    this.customerOpen = true;
                    this.searchCustomers();
                },

                async searchCustomers() {
                    try {
                        const url = new URL('/api/pos/customers', location.origin);
                        if (this.customerQ.trim() !== '') { url.searchParams.set('q', this.customerQ.trim()); }
                        const data = await window.App.request(url.toString());
                        this.customerResults = data.customers || [];
                    } catch (e) {
                        this.toast(e.message, 'error');
                    }
                },

                async chooseCustomer(c) {
                    this.customerId = String(c.id);
                    this.customerName = c.fullname;
                    this.customerOpen = false;
                    this.useDeposit = false;
                    this.depositAvailable = 0;

                    if (this.isWalkIn) {
                        this.paidBy = '1';
                    } else {
                        await this.loadCredit(c.id);
                    }
                },

                async loadCredit(id) {
                    try {
                        // The balance the shop holds for this customer, taken from the
                        // same endpoint the customers screen uses.
                        const data = await window.App.request('/api/customers?q=' + encodeURIComponent(this.customerName));
                        const row = (data.customers || []).find((c) => Number(c.id) === Number(id));
                        this.depositAvailable = row && row.balance < 0 ? Math.abs(row.balance) : 0;
                    } catch (e) {
                        this.depositAvailable = 0;
                    }
                },

                /* ---------------------------------------------------------- payment */

                openPayment() {
                    if (this.items.length === 0) { return; }

                    this.error = '';
                    this.cash = Math.round(this.grandTotal() * 100) / 100;
                    this.posAmount = 0;
                    this.bankAmount = 0;
                    this.useDeposit = false;
                    this.payOpen = true;

                    if (this.isWalkIn) { this.paidBy = '1'; }
                },

                change() {
                    if (this.paidBy !== '1') { return 0; }

                    return Math.max(0, (Number(this.cash) || 0) - this.grandTotal() + (this.useDeposit ? this.depositAvailable : 0));
                },

                async submit() {
                    this.saving = true;
                    this.error = '';

                    const total = Math.round(this.grandTotal() * 100) / 100;
                    const cash = this.paidBy === '1' ? (Number(this.cash) || 0) : 0;
                    const posAmount = this.paidBy === '10' ? (Number(this.posAmount) || 0) : 0;
                    const bankAmount = this.paidBy === '8' ? (Number(this.bankAmount) || 0) : 0;
                    const deposit = this.useDeposit ? Math.min(this.depositAvailable, total) : 0;

                    // A debit sale takes no cash now; everything else is what the cashier
                    // actually took. The server clamps the deposit again.
                    const paid = this.paidBy === '6' ? 0 : Math.max(cash, 0);

                    try {
                        const data = await window.App.request('/api/pos/sale', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': A.csrf || '' },
                            body: {
                                lines: this.items.map((it) => ({ code: it.code, price: it.price, qty: it.qty, set: '' })),
                                discount: this.discount,
                                total: total,
                                tax: Math.round(this.taxAmt() * 100) / 100,
                                customer_id: String(this.customerId),
                                paid_by: this.paidBy,
                                paid: paid,
                                paid_pos: posAmount,
                                paid_bank: bankAmount,
                                deposit_used: deposit,
                                return_change: String(Math.round(this.change() * 100) / 100),
                                walk_in_name: this.walkInName || '',
                                outlet: A.outlet ? A.outlet.id : 0,
                            }
                        });

                        // Straight to the receipt: the cashier's next act is to hand it
                        // over, not to look at a "saved" toast.
                        if (data && data.receipt_url) {
                            window.location.href = data.receipt_url;
                            return;
                        }
                    } catch (e) {
                        this.error = e.message;
                        this.toast(e.message, 'error');
                    } finally {
                        this.saving = false;
                    }
                },

                reset() {
                    this.items = [];
                    this.discount = '';
                    this.discountHint = '';
                    this.walkInName = '';
                    this.customerId = String(A.walk_in_id || '0');
                    this.customerName = '';
                    this.payOpen = false;
                },

                /* ------------------------------------------------------------ toasts */

                toast(message, kind) {
                    const text = String(message || '').trim();
                    if (text === '') { return; }

                    const id = this.nextToastId++;
                    this.toasts.push({ id, message: text, kind: kind || 'ok' });

                    if ((kind || 'ok') !== 'error') {
                        setTimeout(() => this.dismiss(id), 4000);
                    }
                },

                dismiss(id) {
                    this.toasts = this.toasts.filter((t) => t.id !== id);
                }
            };
        });
    });
})();
