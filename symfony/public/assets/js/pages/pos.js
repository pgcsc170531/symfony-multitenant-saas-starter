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

                /* ---- collection sets ---- */
                sets: A.sets || [],
                collectionSale: !!A.collection_sale,
                setRefSeq: 0,
                setReasonOpen: false,
                setReasonTitle: '',
                setReasonText: '',

                /* ---- cart ---- */
                items: [],
                barcode: '',
                discount: '0',
                discountHint: '',

                /* ---- payer ---- */
                customerId: String(A.walk_in_id || '0'),
                customerName: '',
                linkedCustomer: false,
                linkedTenant: '',
                walkInLabel: '',
                walkInName: '',
                paymentMethods: (A.payment_methods && A.payment_methods.length)
                    ? A.payment_methods.map((m) => ({ id: String(m.id), name: String(m.name) }))
                    : [{ id: '1', name: 'Cash' }, { id: '6', name: 'Debit' }, { id: '8', name: 'Transfer' }, { id: '10', name: 'POS' }],
                paidBy: '',
                paid: 0,
                posAmount: 0,
                bankAmount: 0,
                cheque: '',
                cardNumb: '',
                addiCardNumb: '',
                depositUsed: 0,
                selectedDeposit: 0,
                depositAvailable: 0,

                /* ---- ui ---- */
                customerOpen: false,
                customerQ: '',
                // The name the field shows when it is not being typed in, and whether
                // the cashier is searching right now (the field is cleared for them).
                customerLabel: '',
                customerEditing: false,
                customerResults: [],
                customerSearchSeq: 0,
                payOpen: false,
                saving: false,
                error: '',
                // Offline engine (F4.3) — the same one the CodeIgniter till runs.
                offlineMode: false,
                offlineStatus: 'online',
                toasts: [],
                nextToastId: 1,

                /* ---- held bills (open bills) ---- */
                allowHold: !!A.allow_hold,
                holdOpen: false,
                holdRef: String(Math.floor(Math.random() * 9999)),
                holdNote: '',
                // Add customer (the button beside the customer field).
                addCustomerOpen: false,
                savingCustomer: false,
                newCust: { fullname: '', email: '', mobile: '' },

                // Today's takings panel (nav: Today's Sales).
                todayOpen: false,
                today: { todaydate: '', totalCash: 0, totalNett: 0, totalVisa: 0, totalMaster: 0, totalCheque: 0, totalAmt: 0 },
                holdsOpen: false,
                holds: [],
                holdsLoading: false,
                holdsQ: '',
                // The bill we resumed, so completing the sale closes it. Without
                // this the hold would stay open and could be sold twice.
                suspendId: '0',

                // Alpine already calls init(); the template also has x-init="init()",
                // so this guard keeps the second call from wiping restored state.
                _inited: false,

                init() {
                    if (this._inited) { return; }
                    this._inited = true;

                    this.customerId = String(A.walk_in_id || '0');
                    this.customerName = '';

                    if (!this.paidBy && this.paymentMethods.length) {
                        this.paidBy = String(this.paymentMethods[0].id);
                    }
                    this.syncPaymentMethod();

                    // A walk-in buyer is the common case; the till opens on it, exactly
                    // like the legacy screen, so nobody has to pick a customer to sell
                    // a bottle of water.
                    this.searchCustomers().then(() => {
                        const walkIn = (this.customerResults || []).find(
                            (c) => String(c.id) === String(A.walk_in_id || '0')
                        );
                        this.walkInLabel = walkIn ? walkIn.fullname : '';
                        // Only label the field while the sale really is a walk-in: a late
                        // answer must not overwrite a restored or chosen customer.
                        if (this.walkInLabel && this.isWalkIn) {
                            this.customerLabel = this.walkInLabel;
                            if (!this.customerEditing) { this.customerQ = this.walkInLabel; }
                        }
                    });

                    this.restoreAfterDeposit();
                    this.startOffline();
                },

                /* ------------------------------------------------------------ offline */

                /*
                 * Switch on the offline engine (F4.3). Dormant when the script is
                 * absent or the device has no outlet, so a plain online till is
                 * exactly what it was before.
                 */
                startOffline() {
                    const eng = window.PosOffline;
                    if (!eng || typeof eng.start !== 'function') { return; }

                    const apply = (s) => {
                        this.offlineStatus = (s && s.status) ? s.status : 'online';
                        this.offlineMode = this.offlineStatus === 'offline';
                    };
                    apply(eng.state());
                    eng.on('state', apply);
                    eng.on('ready', apply);
                    eng.start();
                },

                /*
                 * What the engine needs to build a queued sale — the same field
                 * names the legacy till's saleContext() hands it.
                 */
                offlineSaleContext(total, paid, posAmount, bankAmount, deposit) {
                    return {
                        clientRef: '',
                        outlet: (A.outlet && A.outlet.id) ? A.outlet.id : ((window.POS && window.POS.outlet) || 0),
                        items: this.items.map((it) => ({
                            pcode: it.code,
                            name: it.name || '',
                            price: Number(it.price) || 0,
                            qty: Number(it.qty) || 0
                        })),
                        customerId: String(this.customerId || ''),
                        walkInName: this.walkInName || '',
                        paidBy: String(this.paidBy || ''),
                        cheque: this.cheque || '',
                        addiCardNumb: this.addiCardNumb || '',
                        cardNumb: this.cardNumb || '',
                        paid: paid,
                        transferPaid: posAmount,
                        transferPaidBank: bankAmount,
                        depositUsed: deposit,
                        taxPercent: this.taxPercent,
                        grossTotal: this.gross(),
                        subtotal: this.net(),
                        discountRaw: this.discount || '0',
                        discountAmt: this.discAmt(),
                        taxAmt: this.taxAmt(),
                        grandTotal: total,
                        returnedChange: Math.max(0, Math.round(this.change() * 100) / 100)
                    };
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
                        category: p.category || '',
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

                /* Whole quantities read as "3"; weights keep their decimals. */
                qtyLabel() {
                    const q = this.qtyTotal();

                    return q % 1 === 0 ? String(q) : q.toFixed(3).replace(/0+$/, '').replace(/\.$/, '');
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

                /*
                 * Opening the field empties it: the cashier should be able to type a
                 * name straight away instead of backspacing over "Walk-in Customer".
                 * The name that was there is kept so it can be put back if they give up.
                 */
                openCustomers() {
                    this.customerOpen = true;

                    if (!this.customerEditing) {
                        if (this.customerQ) { this.customerLabel = this.customerQ; }
                        this.customerQ = '';
                        this.customerEditing = true;
                    }

                    this.searchCustomers().then(() => {
                        const walkIn = (this.customerResults || []).find(
                            (c) => String(c.id) === String(A.walk_in_id || '0')
                        );
                        if (walkIn) { this.walkInLabel = walkIn.fullname; }
                    });
                },

                /* Keystrokes in the field: search as they type. */
                typeCustomer() {
                    this.customerEditing = true;
                    this.customerOpen = true;
                    this.searchCustomers();
                },

                /* Left the field without choosing: show the customer again. */
                closeCustomers() {
                    this.customerOpen = false;

                    if (this.customerEditing) {
                        this.customerEditing = false;
                        this.customerQ = this.customerLabel || this.walkInLabel || '';
                    }
                },

                async searchCustomers() {
                    const seq = ++this.customerSearchSeq;

                    try {
                        const url = new URL('/api/pos/customers', location.origin);
                        if (this.customerQ.trim() !== '') { url.searchParams.set('q', this.customerQ.trim()); }
                        const data = await window.App.request(url.toString());

                        if (seq !== this.customerSearchSeq) { return; }

                        this.customerResults = data.customers || [];
                    } catch (e) {
                        if (seq === this.customerSearchSeq) { this.toast(e.message, 'error'); }
                    }
                },

                /* Tap a row in the inline list: the field becomes the name. */
                pickCustomer(c) {
                    this.customerEditing = false;
                    this.customerQ = c.fullname || '';
                    this.customerLabel = this.customerQ;
                    this.customerOpen = false;
                    this.chooseCustomer(c);
                },

                /* The X inside the field returns the till to a walk-in sale. */
                clearCustomer() {
                    this.customerEditing = false;
                    this.customerQ = this.walkInLabel || '';
                    this.customerLabel = this.customerQ;
                    this.customerId = String(A.walk_in_id || '0');
                    this.customerName = '';
                    this.linkedCustomer = false;
                    this.linkedTenant = '';
                    this.customerOpen = false;
                    this.walkInName = '';
                    this.selectedDeposit = 0;
                    this.depositUsed = 0;
                    this.depositAvailable = 0;
                    this.syncPaymentMethod();
                },

                async chooseCustomer(c) {
                    this.customerId = String(c.id);
                    this.customerName = c.fullname;
                    this.linkedCustomer = !!c.is_linked;
                    this.linkedTenant = c.linked_tenant || '';
                    this.customerOpen = false;
                    this.selectedDeposit = 0;
                    this.depositUsed = 0;
                    this.depositAvailable = c.cust_deposit !== undefined
                        ? (Number(c.cust_deposit) || 0)
                        : 0;

                    // A named customer owns the sale: clear any walk-in name typed
                    // earlier so the payment dialog and the receipt show the customer.
                    if (!this.isWalkIn) { this.walkInName = ''; }

                    if (!this.isWalkIn) {
                        if (c.cust_deposit === undefined) {
                            await this.loadCredit(c.id);
                        } else {
                            this.selectedDeposit = this.depositAvailable;
                            this.applyDeposit();
                        }
                    }
                    this.syncPaymentMethod();
                },

                async loadCredit(id) {
                    try {
                        // The balance the shop holds for this customer, taken from the
                        // same endpoint the customers screen uses.
                        const data = await window.App.request('/api/customers?q=' + encodeURIComponent(this.customerName));
                        const row = (data.customers || []).find((c) => Number(c.id) === Number(id));
                        this.depositAvailable = row && row.balance < 0 ? Math.abs(row.balance) : 0;
                        this.selectedDeposit = this.isWalkIn ? 0 : this.depositAvailable;
                        this.applyDeposit();
                    } catch (e) {
                        this.depositAvailable = 0;
                        this.selectedDeposit = 0;
                    }
                },

                visiblePaymentMethods() {
                    const walkIn = this.isWalkIn;

                    return this.paymentMethods.filter((pm) => {
                        if (String(pm.id) === '6') { return !walkIn; }

                        return true;
                    });
                },

                syncPaymentMethod() {
                    const shown = this.visiblePaymentMethods();
                    if (shown.some((pm) => String(pm.id) === String(this.paidBy))) { return; }
                    this.paidBy = shown.length ? String(shown[0].id) : '';
                },

                onPaymentMethodChange() {
                    // Legacy behavior: switching method clears the tendered amounts.
                    this.paid = 0;
                    this.posAmount = 0;
                    this.bankAmount = 0;
                    this.cheque = '';
                    this.cardNumb = '';
                    this.addiCardNumb = '';
                },

                /* ---------------------------------------------------------- payment */

                openPayment() {
                    if (this.items.length === 0) { return; }

                    this.error = '';
                    this.paid = Math.round(this.grandTotal() * 100) / 100;
                    this.posAmount = 0;
                    this.bankAmount = 0;
                    this.cheque = '';
                    this.cardNumb = '';
                    this.addiCardNumb = '';
                    this.depositUsed = 0;
                    this.selectedDeposit = this.isWalkIn ? 0 : (Number(this.depositAvailable) || 0);
                    this.applyDeposit();
                    this.payOpen = true;
                    this.syncPaymentMethod();
                },

                applyDeposit() {
                    if (!this.selectedDeposit || this.selectedDeposit <= 0) {
                        this.depositUsed = 0;
                        return;
                    }
                    const gt = this.grandTotal();
                    this.depositUsed = Math.min(this.selectedDeposit, gt);
                    // Debit is credit: nothing is "tendered" against it.
                    this.paid = String(this.paidBy) === '6' ? 0 : Math.max(0, gt - this.depositUsed);
                },

                onDepositChange() {
                    const dep = Math.min(Math.max(Number(this.depositUsed) || 0, 0), Number(this.selectedDeposit) || 0);
                    this.depositUsed = dep;
                    const gt = this.grandTotal();
                    const other = (Number(this.posAmount) || 0) + (Number(this.bankAmount) || 0);
                    this.paid = String(this.paidBy) === '6' ? 0 : Math.max(0, gt - dep - other);
                },

                // What stays on the customer's account for a Debit sale: the payable
                // less the deposit applied and any real tender (POS / transfer).
                creditAmount() {
                    const gt = this.grandTotal();
                    const dep = Number(this.depositUsed) || 0;
                    const other = (Number(this.posAmount) || 0) + (Number(this.bankAmount) || 0);

                    return Math.max(0, Math.round((gt - dep - other) * 100) / 100);
                },

                /*
                 * "Take a deposit first": keep the basket in the tab, send the cashier to
                 * Receive Payment with this customer and the credit amount prefilled. The
                 * payment receipt carries "Proceed to complete sale" back to the till, where
                 * restoreAfterDeposit() puts the basket back and reopens the payment dialog
                 * with the new deposit already applied.
                 */
                async takeDepositFirst() {
                    if (this.saving || this.items.length === 0) { return; }
                    this.saving = true;
                    this.error = '';

                    try {
                        const snapshot = {
                            outlet: String(A.outlet ? A.outlet.id : ''),
                            items: this.items,
                            discount: this.discount,
                            customerId: String(this.customerId),
                            customerName: this.customerName,
                            walkInName: this.walkInName || '',
                            suspendId: this.suspendId || '0'
                        };
                        window.sessionStorage.setItem('pos_deposit_resume', JSON.stringify(snapshot));

                        const suggested = this.creditAmount();
                        let url = '/debit/receive_payment?customer_id=' + encodeURIComponent(this.customerId)
                            + '&return=pos';
                        if (suggested > 0) { url += '&amount=' + encodeURIComponent(String(suggested)); }

                        window.location.href = url;
                    } catch (e) {
                        this.error = e.message;
                        this.toast(e.message, 'error');
                        this.saving = false;
                    }
                },

                async restoreAfterDeposit() {
                    let raw = null;

                    try {
                        raw = window.sessionStorage.getItem('pos_deposit_resume');
                        if (raw) { window.sessionStorage.removeItem('pos_deposit_resume'); }
                    } catch (e) {
                        return;
                    }

                    if (!raw) { return; }

                    let snap = null;

                    try { snap = JSON.parse(raw); } catch (e) { return; }

                    if (!snap || !Array.isArray(snap.items) || snap.items.length === 0) { return; }
                    if (String(snap.outlet) !== String(A.outlet ? A.outlet.id : '')) { return; }

                    this.items = snap.items;
                    this.discount = snap.discount || '0';
                    this.customerId = String(snap.customerId || A.walk_in_id || '0');
                    this.customerName = snap.customerName || '';
                    this.customerEditing = false;
                    this.customerQ = this.customerName;
                    this.customerLabel = this.customerName;
                    this.walkInName = snap.walkInName || '';
                    this.suspendId = snap.suspendId || '0';

                    await this.loadCredit(this.customerId);

                    this.openPayment();
                    this.paidBy = '6';
                    this.paid = 0;
                },

                change() {
                    const dep = Number(this.depositUsed) || 0;
                    if (String(this.paidBy) === '6') { return 0; }
                    if (String(this.paidBy) === '7') {
                        const gv = Number(this.paid) || 0;
                        return gv >= this.grandTotal() ? 0 : this.grandTotal() - gv - dep;
                    }
                    const allPaid = (Number(this.paid) || 0) + (Number(this.posAmount) || 0)
                        + (Number(this.bankAmount) || 0) + dep;

                    return this.grandTotal() - allPaid;
                },

                canSubmit() {
                    if (this.items.length === 0) { return false; }

                    return Math.round(this.change() * 100) === 0;
                },

                async checkGiftCard() {
                    if (!this.cardNumb || String(this.paidBy) !== '7') { return; }

                    try {
                        const data = await window.App.request('/api/pos/gift-cards/' + encodeURIComponent(this.cardNumb));
                        if (data && data.value !== undefined) {
                            this.paid = parseFloat(data.value) || 0;
                        } else {
                            this.paid = 0;
                            this.cardNumb = '';
                            this.toast(A.strings?.pos_card_not_valid || 'That gift card cannot be used.', 'error');
                        }
                    } catch (e) {
                        this.paid = 0;
                        this.toast(e.message, 'error');
                    }
                },

                async submit() {
                    this.saving = true;
                    this.error = '';

                    const total = Math.round(this.grandTotal() * 100) / 100;
                    // Debit is credit, never a tender: whatever the hidden field holds is ignored.
                    const paid = String(this.paidBy) === '6' ? 0 : Math.max(Number(this.paid) || 0, 0);
                    const posAmount = Math.max(Number(this.posAmount) || 0, 0);
                    const bankAmount = Math.max(Number(this.bankAmount) || 0, 0);
                    const deposit = Math.min(Math.max(Number(this.depositUsed) || 0, 0), total, Number(this.selectedDeposit) || 0);

                    const ctx = this.offlineSaleContext(total, paid, posAmount, bankAmount, deposit);
                    const eng = (window.PosOffline && window.PosOffline.isEnabled && window.PosOffline.isEnabled())
                        ? window.PosOffline : null;

                    // While the line is proven dead a resumed hold cannot be closed
                    // on the server, and credit / deposit / gift card cannot be
                    // checked — the engine explains why instead of us guessing.
                    if (eng) {
                        if (this.offlineMode && String(this.suspendId) !== '0') {
                            this.error = A.strings?.offline_hold_blocked || '';
                            this.toast(this.error, 'error');
                            this.saving = false;
                            return;
                        }

                        const blocked = eng.checkOfflinePayment(ctx);
                        if (blocked) {
                            this.error = blocked.reason === 'deposit'
                                ? (A.strings?.offline_deposit_blocked || '')
                                : (blocked.reason === 'gift_card'
                                    ? (A.strings?.offline_giftcard_blocked || '')
                                    : (A.strings?.offline_credit_blocked_title || ''));
                            this.toast(this.error, 'error');
                            this.saving = false;
                            return;
                        }
                    }

                    try {
                        const data = await window.App.request('/api/pos/sale', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': A.csrf || '' },
                            body: {
                                lines: this.items.map((it) => ({ code: it.code, price: it.price, qty: it.qty, set: it.setRef || '' })),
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
                                card_number: this.addiCardNumb || '',
                                gift_card: this.cardNumb || '',
                                cheque: this.cheque || '',
                                outlet: A.outlet ? A.outlet.id : 0,
                                suspend_id: this.suspendId || '0',
                            }
                        });

                        // Straight to the receipt: the cashier's next act is to hand it
                        // over, not to look at a "saved" toast.
                        if (data && data.receipt_url) {
                            window.location.href = data.receipt_url;
                            return;
                        }
                    } catch (e) {
                        /*
                         * A request that never reached the server (status 0 = the
                         * browser could not send it at all): the sale is NOT lost.
                         * Queue it on this device with the offline engine, print the
                         * receipt the customer can hold, and clear the cart. It will
                         * upload itself when the line returns.
                         */
                        if (e && Number(e.status) === 0 && eng) {
                            try {
                                const sale = eng.buildSale(ctx);
                                await eng.queueSale(sale);
                                eng.printHtml(eng.receiptHtml(sale));
                                this.reset();
                                this.toast(A.strings?.offline_sale_saved || '', 'info');
                                return;
                            } catch (qe) {
                                this.error = (qe && qe.message) ? qe.message : e.message;
                                this.toast(this.error, 'error');
                                return;
                            }
                        }

                        this.error = e.message;
                        this.toast(e.message, 'error');
                    } finally {
                        this.saving = false;
                    }
                },

                reset() {
                    this.items = [];
                    this.discount = '0';
                    this.discountHint = '';
                    this.walkInName = '';
                    this.customerId = String(A.walk_in_id || '0');
                    this.customerName = '';
                    this.linkedCustomer = false;
                    this.linkedTenant = '';
                    this.suspendId = '0';
                    this.payOpen = false;
                    this.depositAvailable = 0;
                    this.selectedDeposit = 0;
                    this.depositUsed = 0;
                    this.paid = 0;
                    this.posAmount = 0;
                    this.bankAmount = 0;
                    this.cheque = '';
                    this.cardNumb = '';
                    this.addiCardNumb = '';
                    this.syncPaymentMethod();
                },

                /* ------------------------------------------------- collection sets */

                setDef(code) {
                    // A cart line carries "CODE#n" (one ref per set added), so the
                    // definition is looked up by the code in front of the hash.
                    const key = String(code || '').split('#')[0];

                    return this.sets.find((x) => String(x.code) === key) || null;
                },

                /* The price printed on a set tile, in the cashier's price mode. */
                setTotal(code) {
                    const def = this.setDef(code);

                    if (!def) { return 0; }

                    return this.priceMode === 'wholesale' && def.wholesale_total > 0
                        ? Number(def.wholesale_total)
                        : Number(def.retail_total);
                },

                /* Set tiles filter with the product search, like the legacy grid. */
                matchesSet(name, code) {
                    const q = String(this.q || '').trim().toLowerCase();

                    if (q === '') { return true; }

                    return String(name).indexOf(q) >= 0 || String(code).indexOf(q) >= 0;
                },

                setNameOf(ref) {
                    const def = this.setDef(ref);

                    return def ? def.name : String(ref || '');
                },

                /* "2 of 3" — how many sets this line can still build from the shelf. */
                setHeader(ref) {
                    const def = this.setDef(ref);

                    return def ? (def.sets_available + ' ' + (A.strings?.sets || 'sets')) : '';
                },

                /* Only the FIRST cart line of a set gets the amber header. */
                setStart(i) {
                    const it = this.items[i];

                    if (!it || !it.setRef) { return false; }

                    for (let k = 0; k < i; k++) {
                        if (this.items[k].setRef === it.setRef) { return false; }
                    }

                    return true;
                },

                removeSet(ref) {
                    if (!ref) { return; }
                    this.items = this.items.filter((it) => it.setRef !== ref);
                },

                showSetReasonNow(name, reason) {
                    this.setReasonTitle = name || '';
                    this.setReasonText = reason || '';
                    this.setReasonOpen = true;
                },

                /*
                 * Put a whole set in the cart. Every member gets its OWN line and a
                 * shared `setRef`, so "remove set" removes exactly the set and never
                 * a line the cashier added by hand.
                 */
                addSet(code) {
                    const def = this.setDef(code);

                    if (!def) { this.toast(A.strings?.product_not_found || 'Set not found', 'error'); return; }

                    if (!def.sellable) { this.showSetReasonNow(def.name, def.reason); return; }

                    const useWholesale = this.priceMode === 'wholesale';
                    const ref = code + '#' + (++this.setRefSeq);

                    (def.members || []).forEach((m) => {
                        const w = parseFloat(m.wholesale_price) || 0;
                        const price = (useWholesale && w > 0) ? w : (parseFloat(m.price) || 0);

                        this.items.push({
                            code: m.pcode,
                            name: m.name,
                            category: '',
                            price: Math.max(price, 0),
                            qty: Number(m.required_qty) || 1,
                            cost: 0,
                            setRef: ref,
                        });
                    });
                },

                /*
                 * The scanner types into its own box and presses Enter. An exact code
                 * wins immediately; otherwise the server is asked for it (a product
                 * outside the visible grid can still be scanned). Anything else is a
                 * plain "not found" rather than a silent no-op.
                 */
                async addByBarcode() {
                    const code = String(this.barcode || '').trim();

                    if (code === '') { return; }

                    const hit = this.products.find((p) => String(p.code) === code);
                    if (hit) {
                        this.add(hit);
                        this.barcode = '';
                        return;
                    }

                    try {
                        const url = new URL('/api/pos/products', location.origin);
                        url.searchParams.set('outlet', String(A.outlet ? A.outlet.id : 0));
                        url.searchParams.set('q', code);
                        const data = await window.App.request(url.toString());
                        const found = (data.products || []).find((p) => String(p.code) === code);

                        if (found) {
                            this.add(found);
                            this.barcode = '';
                            return;
                        }
                    } catch (e) {
                        this.toast(e.message, 'error');
                        return;
                    }

                    this.toast(A.strings?.product_not_found || 'No product with that code', 'error');
                },

                /* ------------------------------------------------------- held bills */

                openHold() {
                    if (this.items.length === 0 || this.saving) { return; }
                    this.error = '';
                    if (!this.holdRef) { this.holdRef = String(Math.floor(Math.random() * 9999)); }
                    this.holdOpen = true;
                },

                /*
                 * Save the cart as an OPEN BILL.
                 *
                 * The figures are the till's own (gross, discount, tax, payable, qty),
                 * which are the same numbers the sale would send — a hold is the same
                 * basket, just never paid. The server writes `suspend` +
                 * `suspend_items` and nothing else, so nothing here can reach a report.
                 */
                async submitHold() {
                    if (this.saving) { return; }
                    this.saving = true;
                    this.error = '';

                    try {
                        const data = await window.App.request('/api/pos/hold', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': A.csrf || '' },
                            body: {
                                ref: String(this.holdRef || ''),
                                note: String(this.holdNote || ''),
                                customer_id: String(this.customerId),
                                outlet: A.outlet ? A.outlet.id : 0,
                                subtotal: Math.round(this.gross() * 100) / 100,
                                discount_amount: Math.round(this.discAmt() * 100) / 100,
                                tax: Math.round(this.taxAmt() * 100) / 100,
                                total: Math.round(this.grandTotal() * 100) / 100,
                                qty: this.qtyTotal(),
                                lines: this.items.map((it) => ({ code: it.code, price: it.price, qty: it.qty, set: it.setRef || '' })),
                            }
                        });

                        this.holdOpen = false;

                        // Straight to the slip, exactly where the legacy till goes.
                        if (data && data.hold_url) {
                            window.location.href = data.hold_url;
                            return;
                        }
                    } catch (e) {
                        this.error = e.message;
                        this.toast(e.message, 'error');
                    } finally {
                        this.saving = false;
                    }
                },

                openAddCustomer() {
                    this.newCust = { fullname: '', email: '', mobile: '' };
                    this.addCustomerOpen = true;
                },

                /*
                 * Save a customer from the till. One click only: the first press
                 * locks the button, so a double-click cannot create the row twice
                 * (the same rule the legacy modal applies).
                 *
                 * On success the new customer is CHOSEN — that is why the cashier
                 * opened the box — and the sale continues where it was.
                 */
                async saveCustomer() {
                    if (this.savingCustomer) { return; }

                    if (String(this.newCust.fullname || '').trim() === '') {
                        this.toast(A.strings?.enter_customer_name || 'Enter the customer name', 'error');
                        return;
                    }

                    this.savingCustomer = true;

                    try {
                        const data = await window.App.request('/api/pos/customers', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': A.csrf || '' },
                            body: {
                                fn: this.newCust.fullname,
                                em: this.newCust.email,
                                mb: this.newCust.mobile,
                            }
                        });

                        const customer = data && data.customer ? data.customer : null;

                        this.newCust = { fullname: '', email: '', mobile: '' };
                        this.addCustomerOpen = false;

                        if (customer) {
                            this.customerEditing = false;
                            this.customerQ = customer.fullname || '';
                            this.customerLabel = this.customerQ;
                            await this.chooseCustomer(customer);
                            this.customerOpen = false;
                            this.toast((data && data.message) || customer.fullname, 'ok');
                        }
                    } catch (e) {
                        this.toast(e.message, 'error');
                    } finally {
                        this.savingCustomer = false;
                    }
                },

                /*
                 * Today's takings, read from the server — the same six figures the
                 * legacy panel shows, for this outlet only. Never computed on the
                 * till: a till that has not synced would otherwise under-report.
                 */
                async openTodaySales() {
                    this.todayOpen = true;

                    try {
                        const url = new URL('/api/pos/today', location.origin);
                        url.searchParams.set('outlet', String(A.outlet ? A.outlet.id : 0));
                        const data = await window.App.request(url.toString());
                        if (data) { this.today = data; }
                    } catch (e) {
                        this.toast(e.message, 'error');
                    }
                },

                async openHolds() {
                    this.holdsOpen = true;
                    await this.loadHolds();
                },

                async loadHolds() {
                    this.holdsLoading = true;

                    try {
                        const url = new URL('/api/pos/holds', location.origin);
                        url.searchParams.set('outlet', String(A.outlet ? A.outlet.id : 0));
                        if (String(this.holdsQ || '').trim() !== '') { url.searchParams.set('q', this.holdsQ.trim()); }

                        const data = await window.App.request(url.toString());
                        this.holds = (data && data.holds) || [];
                    } catch (e) {
                        this.holds = [];
                        this.toast(e.message, 'error');
                    } finally {
                        this.holdsLoading = false;
                    }
                },

                /*
                 * Put a held bill back in the cart. The lines carry the price that was
                 * frozen when the bill was held — re-pricing them now would silently
                 * change a total the customer was quoted.
                 */
                async resumeHold(h) {
                    try {
                        const data = await window.App.request('/api/pos/hold?id=' + h.id);
                        const hold = data && data.hold ? data.hold : null;

                        if (!hold) { throw new Error('That bill is no longer open.'); }

                        this.items = ((data.items) || []).map((it) => ({
                            code: it.code,
                            name: it.name,
                            price: Number(it.price) || 0,
                            qty: Number(it.qty) || 0,
                            cost: Number(it.cost) || 0,
                        }));
                        this.discount = hold.discount_total > 0 ? String(hold.discount_total) : '';
                        this.discountHint = '';
                        this.suspendId = String(hold.id);
                        this.customerId = String(hold.customer_id || A.walk_in_id || '0');
                        this.customerName = hold.customer || '';
                        this.customerEditing = false;
                        this.customerQ = this.customerName;
                        this.customerLabel = this.customerName;
                        this.holdsOpen = false;
                        this.error = '';
                        this.toast(hold.ref || ('#' + hold.id), 'ok');
                    } catch (e) {
                        this.toast(e.message, 'error');
                    }
                },

                async discardHold(h) {
                    try {
                        await window.App.request('/api/pos/hold/discard', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': A.csrf || '' },
                            body: { id: h.id }
                        });
                        await this.loadHolds();
                    } catch (e) {
                        this.toast(e.message, 'error');
                    }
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
