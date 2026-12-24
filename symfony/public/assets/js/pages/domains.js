/**
 * domains.js — Settings → Domains (08).
 *
 * Three writes, all through api.js so the CSRF header and the JSON envelope are
 * handled once:
 *   • add a domain       POST /api/domains
 *   • check it now       POST /api/domains/{id}/check
 *   • make it the main   POST /api/domains/{id}/primary
 *
 * A refusal is said in place (next to the control that caused it): "that domain
 * is taken" is the answer to a story, not a page reload.
 */
(function () {
    'use strict';

    const A = window.APP || {};

    function post(url, body) {
        return window.App.request(url, {
            method: 'POST',
            headers: { 'X-CSRF-Token': A.csrf || '' },
            body: body || {}
        });
    }

    function toast(message, kind) {
        const root = document.querySelector('[x-data^="shell"]');

        if (root && window.Alpine) {
            try {
                window.Alpine.$data(root).toast(message, kind || 'ok');
            } catch (e) { /* nothing to toast into */ }
        }
    }

    document.addEventListener('alpine:init', function () {
        Alpine.data('domainSettings', function () {
            return {
                host: '',
                busy: false,
                error: '',
                notice: '',

                async add() {
                    if (this.busy) {
                        return;
                    }

                    this.busy = true;
                    this.error = '';
                    this.notice = '';

                    try {
                        const data = await post('/api/domains', { host: this.host });
                        this.notice = (data && data.message) ? data.message : 'Added.';
                        window.setTimeout(function () { window.location.reload(); }, 500);
                    } catch (e) {
                        this.error = e.message || 'Could not add that domain.';
                    } finally {
                        this.busy = false;
                    }
                },

                async check(id) {
                    if (this.busy) {
                        return;
                    }

                    this.busy = true;
                    this.error = '';
                    this.notice = '';

                    try {
                        const data = await post('/api/domains/' + id + '/check', {});
                        const ok = data && data.ok;

                        this.notice = (data && data.message) ? data.message : '';

                        if (!ok) {
                            this.error = this.notice;
                            this.notice = '';
                        }

                        window.setTimeout(function () { window.location.reload(); }, ok ? 700 : 1400);
                    } catch (e) {
                        this.error = e.message || 'Could not check that domain.';
                    } finally {
                        this.busy = false;
                    }
                },

                async makePrimary(id) {
                    if (this.busy) {
                        return;
                    }

                    this.busy = true;
                    this.error = '';

                    try {
                        const data = await post('/api/domains/' + id + '/primary', {});
                        toast((data && data.message) || 'Saved.', 'ok');
                        window.setTimeout(function () { window.location.reload(); }, 500);
                    } catch (e) {
                        this.error = e.message || 'Could not set that as the main address.';
                    } finally {
                        this.busy = false;
                    }
                },

                /** Copy the DNS line — the owner pastes it into their provider's form. */
                async copy(text) {
                    try {
                        await navigator.clipboard.writeText(text);
                        this.notice = (A.strings && A.strings.domain_copied) ? A.strings.domain_copied : 'Copied.';
                        this.error = '';
                    } catch (e) {
                        this.notice = text;
                    }
                }
            };
        });
    });
})();
