/**
 * users.js — the add/edit user form (F1.2).
 *
 * The list is server-rendered and has no write of its own. The form posts JSON
 * through api.js so the server's own refusal ("Email Address … is already
 * registered") is shown in place, and Delete asks for confirmation before the
 * only irreversible action on the screen.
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

    document.addEventListener('alpine:init', function () {
        Alpine.data('userForm', function () {
            return {
                // Bound to the role <select>; the outlet field follows it.
                role: '',
                saving: false,
                error: '',

                async submit() {
                    const form = this.$refs.form;

                    if (!form || this.saving) {
                        return;
                    }

                    this.error = '';

                    const id = Number(form.elements.id.value || 0);
                    const url = id > 0 ? '/api/users/' + id : '/api/users';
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
                            window.location.href = '/setting/users';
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
                    const name = form ? String(form.elements.fullname.value || '') : '';

                    if (!id) {
                        return;
                    }

                    const word = (A.strings && A.strings.delete_user) ? A.strings.delete_user : 'Delete';

                    if (!confirm(word + ' "' + name + '"?')) {
                        return;
                    }

                    try {
                        const res = await window.App.requestEnvelope('/api/users/' + encodeURIComponent(id), {
                            method: 'DELETE',
                            headers: { 'X-CSRF-Token': A.csrf || '' }
                        });

                        toast(res.message || 'Deleted.', 'ok');
                        window.setTimeout(function () {
                            window.location.href = '/setting/users';
                        }, 600);
                    } catch (e) {
                        this.error = e.message || 'Error';
                    }
                }
            };
        });
    });
})();
