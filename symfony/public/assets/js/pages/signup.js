/**
 * F7.4 — the signup form and its waiting page.
 *
 * Two Alpine components, one file, because both are the same promise: "tell us
 * the name and you get a shop".
 *
 *   signupForm()     — six fields, one POST. The shop address is suggested from
 *                      the business name until the visitor touches it (after
 *                      that it is theirs).
 *   signupWaiting()  — asks /signup/status every three seconds until the shop is
 *                      live or has failed, then stops. The ready state is
 *                      usually already on the page, so this never runs for the
 *                      common case.
 *
 * Requests go through api.js, which attaches the CSRF header and follows the
 * envelope's `redirect`.
 */
(function () {
    'use strict';

    document.addEventListener('alpine:init', function () {
        Alpine.data('signupForm', function () {
            return {
                busy: false,
                error: '',
                keyTouched: false,

                form: {
                    business_name: '',
                    tenant_key: '',
                    owner_name: '',
                    phone: '',
                    email: '',
                    business_type: 'general_merchant',
                    password: '',
                    password_confirm: '',
                    website: ''
                },

                suggestKey() {
                    if (this.keyTouched) {
                        return;
                    }

                    this.form.tenant_key = this.form.business_name
                        .toLowerCase()
                        .replace(/[^a-z0-9]+/g, '-')
                        .replace(/^-+|-+$/g, '')
                        .slice(0, 26);
                },

                async submit() {
                    if (this.busy) {
                        return;
                    }

                    this.error = '';

                    if (this.form.password !== this.form.password_confirm) {
                        this.error = 'The two passwords do not match.';

                        return;
                    }

                    this.busy = true;

                    try {
                        await window.App.request('/signup/submit', {
                            method: 'POST',
                            headers: {
                                'X-CSRF-Token': (window.APP || {}).csrf || ''
                            },
                            body: this.form
                        });
                    } catch (e) {
                        this.error = (e && e.message) ? e.message : 'The request failed. Check your connection and try again.';
                    } finally {
                        this.busy = false;
                    }
                }
            };
        });

        Alpine.data('signupWaiting', function (config) {
            return {
                key: (config && config.key) || '',
                state: (config && config.state) || 'requesting',
                reason: (config && config.reason) || '',
                timer: null,

                init() {
                    if (this.state === 'active' || this.state === 'failed' || !this.key) {
                        return;
                    }

                    this.timer = setInterval(() => this.poll(), 3000);
                },

                destroy() {
                    if (this.timer) {
                        clearInterval(this.timer);
                        this.timer = null;
                    }
                },

                async poll() {
                    if (this.key === '') {
                        return;
                    }

                    try {
                        const data = await window.App.request('/signup/status?key=' + encodeURIComponent(this.key));

                        this.state = data.state || this.state;
                        this.reason = data.reason || '';
                    } catch (e) {
                        // A poll that fails must not shout at the visitor: the
                        // next tick tries again and the page stays calm.
                    }

                    if (this.state === 'active' || this.state === 'failed') {
                        this.destroy();
                    }
                }
            };
        });
    });
})();
