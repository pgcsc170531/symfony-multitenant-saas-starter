/**
 * F7.1 — the console sign-in form.
 *
 * The only console screen that runs before an operator session exists, so it
 * loads without the console chrome. It talks to `/landlord/login` through
 * `api.js` — the same envelope, CSRF header and readable failure as every other
 * screen — and on success the envelope's `redirect` sends the operator to the
 * dashboard.
 */
(function () {
    'use strict';

    document.addEventListener('alpine:init', function () {
        Alpine.data('landlordLogin', function () {
            return {
                email: '',
                password: '',
                busy: false,
                error: '',

                async submit() {
                    this.busy = true;
                    this.error = '';

                    try {
                        await window.App.request('/landlord/login', {
                            method: 'POST',
                            headers: {
                                'X-CSRF-Token': (window.APP || {}).csrf || ''
                            },
                            body: {
                                email: this.email,
                                password: this.password
                            }
                        });
                    } catch (e) {
                        // api.js already turned the envelope into a sentence.
                        this.error = (e && e.message) ? e.message : 'Sign-in failed.';
                    } finally {
                        this.busy = false;
                    }
                }
            };
        });
    });
})();