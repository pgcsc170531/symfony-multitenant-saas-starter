/**
 * F0.1 — the sign-in form.
 *
 * The only screen that runs before a session exists, so it is also the only one
 * that loads without the shell. It uses `api.js` for the same envelope, CSRF
 * header and readable failure as every other screen; on success the API's
 * `redirect` sends the operator to /dashboard.
 */
(function () {
    'use strict';

    document.addEventListener('alpine:init', function () {
        Alpine.data('loginForm', function () {
            return {
                email: '',
                password: '',
                loading: false,
                error: '',

                async submit() {
                    this.loading = true;
                    this.error = '';

                    try {
                        await window.App.request('/auth/login', {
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
                        this.error = (e && e.message) ? e.message : 'Login failed.';
                    } finally {
                        this.loading = false;
                    }
                }
            };
        });
    });
})();
