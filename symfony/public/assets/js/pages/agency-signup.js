/**
 * 10 §4 — the agency signup form.
 *
 * One form, one POST to /api/agency/signup. The agency's own address is
 * suggested from the company name until the visitor types one (after that it is
 * theirs). The answer names the portal the agency will sign in to.
 */
(function () {
    'use strict';

    document.addEventListener('alpine:init', function () {
        Alpine.data('agencySignup', function () {
            return {
                busy: false,
                error: '',
                ready: false,
                verdict: '',
                portal: '',
                keyTouched: false,

                form: {
                    website: '',
                    company_name: '',
                    tenant_key: '',
                    contact_name: '',
                    city: '',
                    email: '',
                    phone: '',
                    password: '',
                    password_confirm: '',
                },

                get slug() {
                    return String(this.form.company_name || '')
                        .toLowerCase()
                        .replace(/[^a-z0-9]+/g, '-')
                        .replace(/^-+|-+$/g, '')
                        .slice(0, 30);
                },

                async submit() {
                    if (this.busy) {
                        return;
                    }

                    this.error = '';
                    this.ready = false;

                    if (!this.keyTouched || this.form.tenant_key === '') {
                        this.form.tenant_key = this.slug;
                    }

                    this.busy = true;

                    try {
                        const res = await window.App.requestEnvelope('/api/agency/signup', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': (window.APP || {}).csrf || '' },
                            body: this.form
                        });

                        this.verdict = res.message || '';
                        this.portal = (res.data && res.data.portal) ? res.data.portal : '';
                        this.ready = Boolean(this.portal);
                    } catch (e) {
                        this.error = (e && e.message) ? e.message : 'The account could not be created.';
                    } finally {
                        this.busy = false;
                    }
                }
            };
        });
    });
})();
