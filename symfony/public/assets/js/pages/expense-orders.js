/**
 * F5.4 — Expense orders: the one write form.
 *
 * The API answers the standard envelope and redirects to the confirmation; the
 * create button asks for confirmation first, exactly like the legacy form.
 */
(function () {
    'use strict';

    const E = window.App;

    function csrf() {
        const app = window.APP || {};

        return app.csrf || '';
    }

    document.addEventListener('alpine:init', function () {
        Alpine.data('expenseOrderForm', function () {
            return {
                form: { outlet: '', refund_amt: '', remark: '' },
                saving: false,
                error: '',

                async submit() {
                    if (this.saving) { return; }

                    const strings = (window.APP && window.APP.strings) || {};
                    const ask = strings.are_you_confirm_return || 'Are you confirm to create Return Order?';

                    if (!window.confirm(ask)) { return; }

                    this.saving = true;
                    this.error = '';

                    try {
                        await E.request('/api/expense-orders', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': csrf(), Accept: 'application/json' },
                            body: {
                                outlet: this.form.outlet,
                                refund_amt: this.form.refund_amt,
                                remark: this.form.remark
                            }
                        });
                    } catch (e) {
                        this.error = e.message;
                    } finally {
                        this.saving = false;
                    }
                }
            };
        });
    });
})();