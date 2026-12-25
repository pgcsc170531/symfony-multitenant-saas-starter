/**
 * shopadmin.js — the Online Store back office (F6.2).
 *
 * One small component per screen/row, the same shapes the legacy Blade-less
 * views carried: `orderAdmin(id)` (confirm, hold, cancel, payment, shipping),
 * `payRow(id)`, `shipRow(id)`, `accessRow(id)` and `customerRow(id)`.
 *
 * Every write goes through `App.request()`; after a successful action the page
 * reloads so the server-rendered state (status, buttons, POS sale id) is the
 * truth again.
 */
(function () {
    'use strict';

    const A = window.APP || {};
    const S = A.strings || {};

    function csrf() {
        return { 'X-CSRF-Token': A.csrf || '' };
    }

    function errorOf(e) {
        if (!e) {
            return '';
        }

        const msg = e.message || '';

        // Shortfalls ride in `errors.shortfalls` (JSON) — name them in the toast.
        const raw = e.errors && e.errors.shortfalls ? e.errors.shortfalls : null;

        if (!raw) {
            return msg;
        }

        let rows = [];

        try {
            const parsed = JSON.parse(raw);
            rows = Array.isArray(parsed) ? parsed : [];
        } catch (err) {
            rows = [];
        }

        if (!rows.length) {
            return msg;
        }

        const detail = rows.map(function (r) {
            return r.name + ' (' + r.available + '/' + r.requested + ')';
        }).join(', ');

        return msg + ' ' + detail;
    }

    document.addEventListener('alpine:init', function () {

        /* --------------------------------------------------------- orderAdmin */

        Alpine.data('orderAdmin', function (orderId) {
            return {
                orderId: orderId,
                busy: false,
                note: '',
                shipperId: '0',
                notice: '',
                error: '',

                async post(url, extra) {
                    if (this.busy) { return; }

                    this.busy = true;
                    this.notice = '';
                    this.error = '';

                    try {
                        const body = Object.assign({ order_id: this.orderId }, extra || {});
                        const data = await window.App.request(url, {
                            method: 'POST',
                            headers: csrf(),
                            body: body
                        });

                        this.notice = (data && data.pos_order_id ? '' : '') || '';
                        // Reload so the server-rendered status is what is shown.
                        window.location.reload();
                    } catch (e) {
                        this.error = errorOf(e);
                    } finally {
                        this.busy = false;
                    }
                }
            };
        });

        /* ------------------------------------------------------------ payRow */

        Alpine.data('payRow', function (orderId) {
            return {
                orderId: orderId,
                busy: false,
                notice: '',
                error: '',

                async confirmPay() {
                    this.busy = true;
                    this.notice = '';
                    this.error = '';

                    try {
                        await window.App.request('/shopadmin/confirm_payment', {
                            method: 'POST',
                            headers: csrf(),
                            body: { order_id: this.orderId }
                        });
                        window.location.reload();
                    } catch (e) {
                        this.error = errorOf(e);
                    } finally {
                        this.busy = false;
                    }
                },

                async decline() {
                    this.busy = true;
                    this.notice = '';
                    this.error = '';

                    try {
                        await window.App.request('/shopadmin/decline_payment', {
                            method: 'POST',
                            headers: csrf(),
                            body: { order_id: this.orderId, note: '' }
                        });
                        window.location.reload();
                    } catch (e) {
                        this.error = errorOf(e);
                    } finally {
                        this.busy = false;
                    }
                }
            };
        });

        /* ----------------------------------------------------------- shipRow */

        Alpine.data('shipRow', function (orderId) {
            return {
                orderId: orderId,
                shipperId: '0',
                busy: false,
                notice: '',
                error: '',

                async assign() {
                    await this.post('/shopadmin/assign_shipper', { shipper_id: this.shipperId });
                },

                async post(url, extra) {
                    if (this.busy) { return; }

                    this.busy = true;
                    this.notice = '';
                    this.error = '';

                    try {
                        await window.App.request(url, {
                            method: 'POST',
                            headers: csrf(),
                            body: Object.assign({ order_id: this.orderId }, extra || {})
                        });
                        window.location.reload();
                    } catch (e) {
                        this.error = errorOf(e);
                    } finally {
                        this.busy = false;
                    }
                }
            };
        });

        /* --------------------------------------------------------- depositRow */

        // "Deposits": the shopper says they paid; the shop confirms the money
        // arrived, which writes the credit into the customer ledger.
        Alpine.data('depositRow', function (depositId) {
            return {
                depositId: depositId,
                busy: false,
                error: '',

                async confirm() {
                    this.busy = true;
                    this.error = '';

                    try {
                        await window.App.request('/shopadmin/confirm_deposit', {
                            method: 'POST',
                            headers: csrf(),
                            body: { deposit_id: this.depositId }
                        });
                        window.location.reload();
                    } catch (e) {
                        this.error = errorOf(e);
                        this.busy = false;
                    }
                },

                async reject() {
                    this.busy = true;
                    this.error = '';

                    try {
                        await window.App.request('/shopadmin/reject_deposit', {
                            method: 'POST',
                            headers: csrf(),
                            body: { deposit_id: this.depositId }
                        });
                        window.location.reload();
                    } catch (e) {
                        this.error = errorOf(e);
                        this.busy = false;
                    }
                }
            };
        });

        /* --------------------------------------------------------- agencyRow */

        /**
         * 10 — endorse a delivery agency: one POST, then the row says so.
         */
        Alpine.data('agencyRow', function (agencyId, agencyName) {
            return {
                agencyId: agencyId,
                agencyName: agencyName || '',
                open: false,
                busy: false,
                error: '',

                /**
                 * Endorsing is a reference on the shop's name, so the button
                 * opens the dialog instead of sending the POST: the operator
                 * reads what it means, then confirms.
                 */
                ask() {
                    this.error = '';
                    this.open = true;
                },

                confirmBody() {
                    var tpl = ((window.APP || {}).strings || {}).shopadmin_agency_confirm_body || '';

                    return tpl.replace('{name}', this.agencyName);
                },

                async endorse() {
                    this.busy = true;
                    this.error = '';

                    try {
                        await window.App.request('/api/shopadmin/agencies/' + this.agencyId + '/endorse', {
                            method: 'POST',
                            headers: csrf(),
                            body: {}
                        });
                        window.location.reload();
                    } catch (e) {
                        this.error = errorOf(e);
                        this.open = false;
                        this.busy = false;
                    }
                }
            };
        });

        /* --------------------------------------------------------- accessRow */

        Alpine.data('accessRow', function (requestId) {
            return {
                requestId: requestId,
                q: '',
                results: [],
                selectedId: 0,
                selectedName: '',
                busy: false,
                pinIssued: false,
                pin: '',
                error: '',

                async search() {
                    if (!this.q) {
                        this.results = [];
                        return;
                    }

                    try {
                        const data = await window.App.request('/shopadmin/search_customers_json', {
                            method: 'POST',
                            headers: csrf(),
                            body: { q: this.q }
                        });
                        this.results = (data && data.customers) ? data.customers : [];
                    } catch (e) {
                        this.results = [];
                    }
                },

                select(c) {
                    this.selectedId = c.id;
                    this.selectedName = c.fullname;
                    this.results = [];
                },

                async activate() {
                    this.busy = true;
                    this.error = '';

                    try {
                        const data = await window.App.request('/shopadmin/activate', {
                            method: 'POST',
                            headers: csrf(),
                            body: { request_id: this.requestId, customer_id: this.selectedId }
                        });
                        this.pin = data.pin;
                        this.pinIssued = true;
                    } catch (e) {
                        this.error = errorOf(e);
                    } finally {
                        this.busy = false;
                    }
                },

                async reject() {
                    this.busy = true;
                    this.error = '';

                    try {
                        await window.App.request('/shopadmin/reject_request', {
                            method: 'POST',
                            headers: csrf(),
                            body: { request_id: this.requestId }
                        });
                        window.location.reload();
                    } catch (e) {
                        this.error = errorOf(e);
                    } finally {
                        this.busy = false;
                    }
                }
            };
        });

        /* ------------------------------------------------------- customerRow */

        Alpine.data('customerRow', function (customerId, access, mode) {
            return {
                customerId: customerId,
                access: access,
                mode: mode,
                busy: false,
                pin: '',
                error: '',

                async toggleAccess() {
                    await this.post('/shopadmin/toggle_customer_access', {
                        status: this.access === 'active' ? 'disabled' : 'active'
                    }, function (data) {
                        this.access = data.status;
                    });
                },

                async togglePrice() {
                    await this.post('/shopadmin/toggle_customer_price', {
                        mode: this.mode === 'wholesale' ? 'retail' : 'wholesale'
                    }, function (data) {
                        this.mode = data.mode;
                    });
                },

                async resetPin() {
                    this.busy = true;
                    this.error = '';

                    try {
                        const data = await window.App.request('/shopadmin/reset_customer_pin', {
                            method: 'POST',
                            headers: csrf(),
                            body: { customer_id: this.customerId }
                        });
                        this.pin = data.pin;
                    } catch (e) {
                        this.error = errorOf(e);
                    } finally {
                        this.busy = false;
                    }
                },

                async post(url, extra, after) {
                    if (this.busy) { return; }

                    this.busy = true;
                    this.error = '';

                    try {
                        const data = await window.App.request(url, {
                            method: 'POST',
                            headers: csrf(),
                            body: Object.assign({ customer_id: this.customerId }, extra || {})
                        });

                        if (after) { after.call(this, data); }
                    } catch (e) {
                        this.error = errorOf(e);
                    } finally {
                        this.busy = false;
                    }
                }
            };
        });
    });
})();