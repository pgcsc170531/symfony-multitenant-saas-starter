/**
 * F7.1 — the console's two bits of Alpine: the sign-in form and the rail.
 *
 * `landlordLogin` is the only console component that runs before an operator
 * session exists, so it loads without the console chrome. It talks to
 * `/landlord/login` through `api.js` — the same envelope, CSRF header and
 * readable failure as every other screen — and on success the envelope's
 * `redirect` sends the operator to the dashboard.
 *
 * `landlordNav` is the console rail's filter, the same behaviour as the
 * business rail (`shell.js`): sticky 44px field, filters the links as you type,
 * and a translated no-match line. The entries come from the server already
 * prepared (`LandlordAuthController::consoleNav()`).
 */
(function () {
    'use strict';

    document.addEventListener('alpine:init', function () {
        Alpine.data('landlordNav', function (nav, route) {
            return {
                q: '',
                items: Array.isArray(nav) ? nav : [],
                route: route || '',

                match(label) {
                    const q = this.q.trim().toLowerCase();

                    return q === '' || String(label || '').toLowerCase().includes(q);
                },

                hit(item) {
                    return this.match(item.label);
                },

                /** Drives the translated "no match" line. */
                anyHit() {
                    return this.items.some((item) => this.hit(item));
                }
            };
        });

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