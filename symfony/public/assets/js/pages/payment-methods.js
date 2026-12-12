/**
 * payment-methods.js — the payment-method register and its add/edit form (F1.4).
 *
 * Both screens are server-rendered; this file carries the two writes that need an
 * in-place refusal: delete (from either screen) and the form. Everything goes
 * through api.js, so CSRF and the JSON envelope are handled once.
 */
(function () {
    'use strict';

    const A = window.APP || {};

    function toast(message, kind) {
        const root = document.querySelector('[x-data^="shell"]');

        if (root && window.Alpine) {
            try {
                window.Alpine.$data(root).toast(message, kind || 'ok');
            } catch (e) { /* print windows have no shell */ }
        }
    }

    function deleteWord() {
        if (A.strings && A.strings.delete_payment_method) {
            return A.strings.delete_payment_method;
        }

        return (A.strings && A.strings.delete) ? A.strings.delete : 'Delete';
    }

    document.addEventListener('alpine:init', function () {
        /* ------------------------------------------------------------- list */

        Alpine.data('paymentMethodList', function () {
            return {
                async remove(id, name) {
                    if (!confirm(deleteWord() + ' ' + name + '?')) {
                        return;
                    }

                    try {
                        const res = await window.App.requestEnvelope('/api/payment-methods/' + encodeURIComponent(id), {
                            method: 'DELETE',
                            headers: { 'X-CSRF-Token': A.csrf || '' }
                        });

                        toast(res.message || 'Deleted.', 'ok');
                        window.setTimeout(function () {
                            window.location.href = '/setting/payment_methods';
                        }, 600);
                    } catch (e) {
                        // A method already used by a payment comes back here.
                        toast(e.message || 'Error', 'error');
                    }
                }
            };
        });

        /* ------------------------------------------------------------- form */

        Alpine.data('paymentMethodForm', function () {
            return {
                saving: false,
                error: '',

                async submit() {
                    const form = this.$refs.form;

                    if (!form || this.saving) {
                        return;
                    }

                    const name = String(form.elements.name.value || '').trim();

                    if (name === '') {
                        this.error = (A.strings && A.strings.pm_enter_name)
                            ? A.strings.pm_enter_name
                            : 'Enter the payment method name.';

                        return;
                    }

                    this.error = '';

                    const id = Number(form.elements.id.value || 0);
                    const url = id > 0 ? '/api/payment-methods/' + id : '/api/payment-methods';
                    const body = {};

                    new FormData(form).forEach(function (value, key) {
                        body[key] = String(value);
                    });

                    this.saving = true;

                    try {
                        const res = await window.App.requestEnvelope(url, {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': A.csrf || '' },
                            body: body
                        });

                        toast(res.message || 'Saved.', 'ok');
                        window.setTimeout(function () {
                            window.location.href = '/setting/payment_methods';
                        }, 600);
                    } catch (e) {
                        this.error = e.message || 'Error';
                    } finally {
                        this.saving = false;
                    }
                },

                async remove() {
                    const form = this.$refs.form;
                    const id = form ? String(form.elements.id.value || '') : '';
                    const name = form ? String(form.elements.name.value || '') : '';

                    if (!id || !confirm(deleteWord() + ' ' + name + '?')) {
                        return;
                    }

                    try {
                        const res = await window.App.requestEnvelope('/api/payment-methods/' + encodeURIComponent(id), {
                            method: 'DELETE',
                            headers: { 'X-CSRF-Token': A.csrf || '' }
                        });

                        toast(res.message || 'Deleted.', 'ok');
                        window.setTimeout(function () {
                            window.location.href = '/setting/payment_methods';
                        }, 600);
                    } catch (e) {
                        this.error = e.message || 'Error';
                    }
                }
            };
        });
    });
})();
