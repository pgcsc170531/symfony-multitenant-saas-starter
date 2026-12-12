/**
 * change-password.js — Settings → Change Password (F1.6).
 *
 * The screen is server-rendered; this file only carries the write. The three
 * refusals the operator is most likely to hit are checked here first (current
 * blank, new blank, the two boxes disagreeing) so the answer arrives without a
 * round trip — but the server checks all of them again, including the current
 * password itself, which this file never sees.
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
        Alpine.data('changePassword', function (options) {
            const opts = options || {};

            return {
                needsCurrent: Boolean(opts.needsCurrent),
                saving: false,
                error: '',

                async submit() {
                    const form = this.$refs.form;

                    if (!form || this.saving) {
                        return;
                    }

                    const current = form.elements.current ? String(form.elements.current.value || '') : '';
                    const pass = String(form.elements.pass.value || '');
                    const conpass = String(form.elements.conpass.value || '');

                    if (this.needsCurrent && current === '') {
                        this.error = opts.enterCurrent || 'Enter your current password.';

                        return;
                    }

                    if (pass === '') {
                        this.error = opts.enterNew || 'Enter a new password.';

                        return;
                    }

                    if (conpass === '') {
                        this.error = opts.enterConfirm || 'Enter the new password again.';

                        return;
                    }

                    if (pass !== conpass) {
                        this.error = opts.mismatch || 'The two passwords must be the same.';

                        return;
                    }

                    this.error = '';

                    const body = { id: String(form.elements.id.value || '') };

                    new FormData(form).forEach(function (value, key) {
                        body[key] = String(value);
                    });

                    this.saving = true;

                    try {
                        const res = await window.App.requestEnvelope('/api/password', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': A.csrf || '' },
                            body: body
                        });

                        toast(res.message || 'Saved.', 'ok');
                    } catch (e) {
                        this.error = e.message || 'Error';
                    } finally {
                        this.saving = false;
                    }
                }
            };
        });
    });
})();
