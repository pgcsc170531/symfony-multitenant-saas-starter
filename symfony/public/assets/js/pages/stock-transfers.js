/**
 * stock-transfers.js — B3 stock transfers between linked businesses.
 *
 * First paint is server-rendered. Alpine owns the create modal, the detail
 * modal, dispatch/cancel/receive actions, and refreshes the list from
 * `/api/stock-transfers` after every write so nothing reloads the page.
 */
(function () {
    'use strict';

    document.addEventListener('alpine:init', function () {
        Alpine.data('stockTransfersPage', function (options) {
            const opts = options || {};
            const s = opts.strings || {};

            return {
                strings: s,
                transfers: opts.transfers || [],
                partners: opts.partners || [],
                outlets: opts.outlets || [],
                products: opts.products || [],
                canSend: !!opts.canSend,
                canReceive: !!opts.canReceive,
                currency: opts.currency || '',
                csrf: opts.csrf || '',

                loaded: false,
                busy: false,
                createOpen: false,
                detailOpen: false,
                detail: null,
                receiveOutlet: 0,
                receiveQty: {},

                form: {
                    link_id: 0,
                    outlet_id: 0,
                    note: '',
                    lines: []
                },

                /* ---------------------------------------------------- helpers */

                async post(url, body) {
                    return window.App.request(url, {
                        method: 'POST',
                        headers: { 'X-CSRF-Token': this.csrf },
                        body: body
                    });
                },

                async load() {
                    const data = await window.App.request('/api/stock-transfers');

                    this.transfers = data.transfers || [];
                    this.loaded = true;
                },

                async refreshDetail() {
                    if (!this.detail) {
                        return;
                    }

                    const data = await window.App.request('/api/stock-transfers/' + this.detail.id);

                    this.detail = data;
                    this.seedReceive(data);
                },

                seedReceive(detail) {
                    const map = {};

                    (detail.items || []).forEach(function (item) {
                        map[item.id] = item.qty_sent;
                    });

                    this.receiveQty = map;
                    this.receiveOutlet = Number(detail.outlet_id) > 0
                        ? Number(detail.outlet_id)
                        : (this.outlets[0] ? this.outlets[0].id : 0);
                },

                /* --------------------------------------------------- create */

                openCreate() {
                    if (!this.partners.length) {
                        this.toast(s.noPartner, 'error');
                        return;
                    }

                    const firstOutlet = this.outlets.length ? this.outlets[0].id : 0;

                    this.form = {
                        link_id: this.partners[0].id,
                        outlet_id: firstOutlet,
                        note: '',
                        lines: [{ product_code: '', name: '', qty: 1, unit_cost: 0 }]
                    };
                    this.createOpen = true;
                },

                addLine() {
                    this.form.lines.push({ product_code: '', name: '', qty: 1, unit_cost: 0 });
                },

                pickProduct(line) {
                    const code = String(line.product_code || '').trim();
                    const product = this.products.find(function (p) {
                        return String(p.code) === code;
                    });

                    if (!product) {
                        line.name = '';
                        return;
                    }

                    line.name = product.name;

                    if (line.unit_cost === 0 || line.unit_cost === null || line.unit_cost === '') {
                        line.unit_cost = Number(product.cost || 0);
                    }
                },

                lineAmount(line) {
                    return Number(line.qty || 0) * Number(line.unit_cost || 0);
                },

                formTotal() {
                    return this.form.lines.reduce((sum, line) => sum + this.lineAmount(line), 0);
                },

                async saveDraft() {
                    if (this.busy) {
                        return;
                    }

                    const lines = this.form.lines.filter(function (line) {
                        return String(line.product_code || '').trim() !== '';
                    });

                    if (!lines.length) {
                        this.toast(s.noItems, 'error');
                        return;
                    }

                    for (const line of lines) {
                        if (Number(line.qty || 0) <= 0) {
                            this.toast(s.qtyPositive, 'error');
                            return;
                        }
                    }

                    if (!this.form.link_id) {
                        this.toast(s.noPartner, 'error');
                        return;
                    }

                    if (!this.form.outlet_id) {
                        this.toast(s.chooseOutlet, 'error');
                        return;
                    }

                    this.busy = true;

                    try {
                        const created = await this.post('/api/stock-transfers', {
                            link_id: this.form.link_id,
                            outlet_id: this.form.outlet_id,
                            note: this.form.note,
                            lines: lines.map(function (line) {
                                return {
                                    product_code: line.product_code,
                                    qty_sent: line.qty,
                                    unit_cost: line.unit_cost
                                };
                            })
                        });

                        this.createOpen = false;
                        this.toast(s.created, 'ok');
                        await this.load();
                        await this.openDetail(created.id);
                    } catch (e) {
                        this.toast(e.message, 'error');
                    } finally {
                        this.busy = false;
                    }
                },

                /* --------------------------------------------------- detail */

                async openDetail(id) {
                    this.detail = null;
                    this.detailOpen = true;

                    try {
                        const data = await window.App.request('/api/stock-transfers/' + id);

                        this.detail = data;
                        this.seedReceive(data);
                    } catch (e) {
                        this.toast(e.message || s.notFound, 'error');
                        this.detailOpen = false;
                    }
                },

                async dispatch() {
                    if (this.busy || !this.detail) {
                        return;
                    }

                    this.busy = true;

                    try {
                        await this.post('/api/stock-transfers/' + this.detail.id + '/dispatch', {});
                        this.toast(s.dispatchedOk, 'ok');
                        await this.refreshDetail();
                        await this.load();
                    } catch (e) {
                        this.toast(e.message, 'error');
                    } finally {
                        this.busy = false;
                    }
                },

                async cancelTransfer() {
                    if (this.busy || !this.detail) {
                        return;
                    }

                    this.busy = true;

                    try {
                        await this.post('/api/stock-transfers/' + this.detail.id + '/cancel', {});
                        this.toast(s.cancelledOk, 'ok');
                        await this.refreshDetail();
                        await this.load();
                    } catch (e) {
                        this.toast(e.message, 'error');
                    } finally {
                        this.busy = false;
                    }
                },

                async receive() {
                    if (this.busy || !this.detail) {
                        return;
                    }

                    if (!this.receiveOutlet) {
                        this.toast(s.chooseOutlet, 'error');
                        return;
                    }

                    this.busy = true;

                    try {
                        await this.post('/api/stock-transfers/' + this.detail.id + '/receive', {
                            outlet_id: this.receiveOutlet,
                            items: this.receiveQty
                        });
                        this.toast(s.receivedOk, 'ok');
                        await this.refreshDetail();
                        await this.load();
                    } catch (e) {
                        this.toast(e.message, 'error');
                    } finally {
                        this.busy = false;
                    }
                },

                /* ------------------------------------------------ rendering */

                directionLabel(row) {
                    return row.direction === 'out' ? s.out : s.in;
                },

                statusLabel(row) {
                    if (row.status === 'received') {
                        return s.received;
                    }

                    if (row.status === 'cancelled') {
                        return s.cancelled;
                    }

                    return row.status === 'dispatched' ? s.dispatched : s.draft;
                },

                statusClass(row) {
                    if (row.status === 'received') {
                        return 'bg-emerald-100 text-emerald-800';
                    }

                    if (row.status === 'dispatched') {
                        return 'bg-amber-100 text-amber-800';
                    }

                    return 'bg-gray-100 text-gray-700';
                },

                dateLabel(row) {
                    return row.dispatched_datetime || row.created_datetime || '';
                },

                money(value) {
                    return this.currency + ' ' + Number(value || 0).toLocaleString(undefined, {
                        minimumFractionDigits: 2,
                        maximumFractionDigits: 2
                    });
                },

                qty(value) {
                    return Number(value || 0).toLocaleString(undefined, {
                        maximumFractionDigits: 3
                    });
                },

                toast(message, kind) {
                    const root = document.querySelector('[x-data^="shell"]');

                    if (root && window.Alpine) {
                        try {
                            window.Alpine.$data(root).toast(message, kind || 'ok');
                        } catch (e) { /* printing */ }
                    }
                }
            };
        });
    });
})();
