/**
 * outlets.js — the outlet register (F1.1).
 *
 * The list and the form are server-rendered; this file carries the two writes
 * that need an in-place refusal: delete (from either page) and the add/edit
 * form. Both go through api.js, so CSRF and the JSON envelope are handled once.
 */
(function () {
    'use strict';

    const A = window.APP || {};

    function toast(message, kind) {
        const root = document.querySelector('[x-data^="shell"]');

        if (root && window.Alpine) {
            try {
                window.Alpine.$data(root).toast(message, kind || 'ok');
            } catch (e) { /* the shell is not on this page in a print window */ }
        }
    }

    function deleteWord() {
        return (A.strings && A.strings.delete) ? A.strings.delete : 'Delete';
    }

    document.addEventListener('alpine:init', function () {
        /* ------------------------------------------------------------- list */

        Alpine.data('outletList', function () {
            return {
                async remove(id, name) {
                    if (!confirm(deleteWord() + ' ' + name + '?')) {
                        return;
                    }

                    try {
                        const res = await window.App.requestEnvelope('/api/outlets/' + encodeURIComponent(id), {
                            method: 'DELETE',
                            headers: { 'X-CSRF-Token': A.csrf || '' }
                        });

                        toast(res.message || 'Deleted.', 'ok');
                        window.setTimeout(function () {
                            window.location.href = '/setting/outlets';
                        }, 600);
                    } catch (e) {
                        toast(e.message || 'Error', 'error');
                    }
                }
            };
        });

        /* ------------------------------------------------------------- form */

        Alpine.data('outletForm', function () {
            return {
                saving: false,
                error: '',

                clearFieldErrors() {
                    const form = this.$refs.form;

                    if (!form) {
                        return;
                    }

                    Array.prototype.forEach.call(form.elements, function (el) {
                        el.classList.remove('border-red-400');
                    });
                },

                async submit() {
                    const form = this.$refs.form;

                    if (!form || this.saving) {
                        return;
                    }

                    this.error = '';
                    this.clearFieldErrors();

                    const id = Number(form.elements.id.value || 0);
                    const url = id > 0 ? '/api/outlets/' + id : '/api/outlets';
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
                            window.location.href = '/setting/outlets';
                        }, 600);
                    } catch (e) {
                        this.error = e.message || 'Error';

                        Object.keys((e && e.errors) || {}).forEach(function (name) {
                            if (form.elements[name]) {
                                form.elements[name].classList.add('border-red-400');
                            }
                        });
                    } finally {
                        this.saving = false;
                    }
                },

                async remove() {
                    const form = this.$refs.form;
                    const id = form ? String(form.elements.id.value || '') : '';
                    const name = form ? String(form.elements.outlet_name.value || '') : '';

                    if (!id || !confirm(deleteWord() + ' ' + name + '?')) {
                        return;
                    }

                    try {
                        const res = await window.App.requestEnvelope('/api/outlets/' + encodeURIComponent(id), {
                            method: 'DELETE',
                            headers: { 'X-CSRF-Token': A.csrf || '' }
                        });

                        toast(res.message || 'Deleted.', 'ok');
                        window.setTimeout(function () {
                            window.location.href = '/setting/outlets';
                        }, 600);
                    } catch (e) {
                        this.error = e.message || 'Error';
                    }
                }
            };
        });
    });
})();
