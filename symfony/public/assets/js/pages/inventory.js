/**
 * inventory.js — the stock screens (P4).
 *
 *   invList()     the stock-level table: live search over the existing filters
 *   invProduct()  one product's stock and the per-outlet adjustment form
 *
 * Two things are deliberate:
 *
 *   • the live search keeps the outlet filter that is already on the page — a
 *     search that silently widened to every outlet would quote wrong quantities;
 *   • the adjustment boxes are ADDITIONS. Sending 5 means "5 more", never "5 in
 *     total", and the server adds them to the outlet's oldest stock row.
 */
(function () {
    'use strict';

    const A = window.APP || {};

    function money(n) {
        return Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    document.addEventListener('alpine:init', function () {
        Alpine.data('invList', function (config) {
            const root = () => document.querySelector('[data-rows-url]');

            return {
                term: '',
                results: [],
                searched: false,
                searching: false,
                outlet: (config && config.outlet) || 'all',
                canView: (root()?.dataset.canDetail || '0') === '1',

                init() {
                    this.outlet = root()?.dataset.outlet || this.outlet || 'all';
                },

                async search() {
                    const term = (this.term || '').trim();

                    if (term === '') {
                        this.results = [];
                        this.searched = false;
                        return;
                    }

                    this.searching = true;
                    this.searched = true;

                    try {
                        const data = await window.App.request(
                            '/api/inventory?q=' + encodeURIComponent(term) + '&outlet=' + encodeURIComponent(this.outlet)
                        );
                        this.results = data.products || [];
                    } catch (e) {
                        this.results = [];
                        this.toast(e.message, 'error');
                    }

                    this.searching = false;
                },

                num(n) {
                    return money(n);
                },

                fmt(n) {
                    return (parseFloat(n) || 0).toFixed(2);
                },

                retailValue(p) {
                    return ((parseFloat(p.qty) || 0) * (parseFloat(p.retail_price) || 0)).toFixed(2);
                },

                wholesaleValue(p) {
                    return ((parseFloat(p.qty) || 0) * (parseFloat(p.wholesale_price) || 0)).toFixed(2);
                },

                toast(message, kind) {
                    const root = document.querySelector('[x-data^="shell"]');
                    if (root && window.Alpine) {
                        window.Alpine.$data(root).toast(message, kind);
                    }
                }
            };
        });

        Alpine.data('invProduct', function (config) {
            return {
                code: (config && config.code) || '',
                loading: false,
                error: '',

                async submit() {
                    if (!window.confirm('Do you want to update Inventory?')) { return; }

                    this.loading = true;
                    this.error = '';

                    const form = document.querySelector('[data-adjust-form]');
                    const body = { pcode: this.code };

                    new FormData(form).forEach(function (value, key) {
                        body[key] = String(value);
                    });

                    try {
                        const res = await window.App.requestEnvelope('/api/inventory/adjust', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': A.csrf || '' },
                            body: body
                        });

                        this.toast(res.message || 'Stock updated.', 'ok');
                        window.setTimeout(function () {
                            window.location.href = res.redirect || '/inventory/view';
                        }, 1200);
                    } catch (e) {
                        this.error = e.message;
                        this.loading = false;
                    }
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
