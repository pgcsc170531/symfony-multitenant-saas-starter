/**
 * stock-take.js — the counting screen.
 *
 * One component. The counter stands at the shelf with a scanner: type or scan,
 * type the counted quantity, press Confirm, and the row flips to `taken` with its
 * variance — no page reload, because a reload loses the filter and the cursor.
 *
 * The outlet is sent with every count. The server never guesses it from a
 * remembered session value: a count written to the wrong outlet is invisible stock.
 */
(function () {
    'use strict';

    const A = window.APP || {};

    document.addEventListener('alpine:init', function () {
        Alpine.data('stockCount', function (config) {
            return {
                takeId: (config && config.takeId) || 0,
                outletId: (config && config.outletId) || 0,
                products: (config && config.products) || [],
                search: '',
                saving: '',
                applying: false,
                error: '',

                get filtered() {
                    const q = (this.search || '').trim().toLowerCase();

                    if (!q) {
                        return this.products;
                    }

                    return this.products.filter((p) =>
                        String(p.code).toLowerCase().indexOf(q) !== -1
                        || String(p.name).toLowerCase().indexOf(q) !== -1
                    );
                },

                async confirmRow(p) {
                    if (p.counted_qty === null || p.counted_qty === '' || p.counted_qty === undefined) {
                        this.error = A.strings?.enter_counted_qty || 'Enter the counted quantity.';
                        return;
                    }

                    this.saving = p.code;
                    this.error = '';

                    try {
                        const res = await window.App.requestEnvelope('/api/stock-take/count', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': A.csrf || '' },
                            body: {
                                stock_take_id: this.takeId,
                                product_code: p.code,
                                counted_qty: p.counted_qty,
                                outlet_id: this.outletId
                            }
                        });

                        p.variance = res.data.variance;
                        p.current_qty = res.data.system_qty;
                        p.counted_qty = Number(p.counted_qty);
                        p.status = 'taken';
                        this.search = '';
                    } catch (e) {
                        this.error = e.message;
                    }

                    this.saving = '';
                },

                async applyAll() {
                    const sure = window.confirm(
                        A.strings?.apply_confirm
                        || 'Apply the counted quantities to live stock and close this count?'
                    );

                    if (!sure) { return; }

                    this.applying = true;
                    this.error = '';

                    try {
                        const res = await window.App.requestEnvelope('/api/stock-take/apply', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': A.csrf || '' },
                            body: { stock_take_id: this.takeId }
                        });

                        window.setTimeout(function () {
                            window.location.href = res.redirect || '/stock_take';
                        }, 800);
                    } catch (e) {
                        this.error = e.message;
                        this.applying = false;
                    }
                }
            };
        });
    });
})();
