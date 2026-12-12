/**
 * business-profile.js — Settings → Business Profile (F1.5).
 *
 * One form for four cards. It posts multipart FormData (the logo is a file), so
 * the server sees exactly what the operator filled in; the accent colour is bound
 * both ways so the swatch updates as the hex is typed.
 *
 * The response's `redirect` decides where we land: the dashboard on a first run,
 * this screen afterwards — api.js follows it, so a wizard cannot dump the operator
 * back into the form.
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
        Alpine.data('businessProfile', function (options) {
            const opts = options || {};

            return {
                colour: opts.colour || '#0F766E',
                firstRun: Boolean(opts.firstRun),
                finishLabel: opts.finishLabel || 'Save',
                saveLabel: opts.saveLabel || 'Save',
                saving: false,
                error: '',

                async submit() {
                    const form = this.$refs.form;

                    if (!form || this.saving) {
                        return;
                    }

                    const name = String(form.elements.site_name.value || '').trim();

                    if (name === '') {
                        this.error = (A.strings && A.strings.bp_enter_name)
                            ? A.strings.bp_enter_name
                            : 'Please enter your business name.';

                        return;
                    }

                    this.error = '';

                    const data = new FormData(form);
                    data.set('primary_color', String(this.colour || ''));

                    this.saving = true;

                    try {
                        const res = await window.App.requestEnvelope('/api/business-profile', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': A.csrf || '' },
                            body: data
                        });

                        toast(res.message || 'Saved.', 'ok');

                        // A save answers with a redirect (the dashboard on a first
                        // run, this screen afterwards) and api.js follows it. If it
                        // ever does not, reload so the screen shows the stored
                        // values instead of silently keeping the typed ones.
                        window.setTimeout(function () {
                            window.location.reload();
                        }, 900);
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
