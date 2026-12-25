/**
 * agency.js — the delivery agency's portal (10).
 *
 * Four small Alpine components, one per thing an agency can do:
 *   agencyJob(id)    accept a request from the board, assign a rider, report
 *                    picked / delivered / failed
 *   agencyUpload()   send a document (multipart: kind + file)
 *   agencyRider()    add a rider
 *
 * Every request goes through api.js, so the CSRF header and the JSON envelope
 * are handled once, and a refusal is shown next to the button that caused it.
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

    document.addEventListener('alpine:init', function () {
        /* ------------------------------------------------------- the board / job */

        Alpine.data('agencyJob', function (requestId, initialStatus) {
            return {
                id: requestId,
                status: initialStatus || '',
                riderId: '',
                busy: false,
                error: '',
                linkUrl: '',
                linkOtp: '',

                async accept() {
                    this.busy = true;
                    this.error = '';

                    try {
                        await post('/api/agency/jobs/' + this.id + '/accept', {});
                        window.location.reload();
                    } catch (e) {
                        this.error = e.message || 'Could not accept that delivery.';
                        this.busy = false;
                    }
                },

                async assignRider() {
                    this.busy = true;
                    this.error = '';

                    try {
                        await post('/api/agency/jobs/' + this.id + '/rider', { rider_id: this.riderId });
                        window.location.reload();
                    } catch (e) {
                        this.error = e.message || 'Could not assign that rider.';
                        this.busy = false;
                    }
                },

                async move(status) {
                    this.busy = true;
                    this.error = '';

                    try {
                        await post('/api/agency/jobs/' + this.id + '/status', { status: status });
                        window.location.reload();
                    } catch (e) {
                        this.error = e.message || 'Could not record that.';
                        this.busy = false;
                    }
                },

                /* A3 — the rider's phone page: a link for this job and the
                   six-digit code the dispatcher reads out beside it. */
                async makeRiderLink() {
                    this.busy = true;
                    this.error = '';

                    try {
                        // App.request() hands back the envelope's `data`, not
                        // the envelope itself.
                        const data = await post('/api/agency/jobs/' + this.id + '/rider-link', {});
                        this.linkUrl = (data && data.url) || '';
                        this.linkOtp = (data && data.otp) || '';
                    } catch (e) {
                        this.error = e.message || 'Could not create the rider link.';
                    } finally {
                        this.busy = false;
                    }
                }
            };
        });

        /* ---------------------------------------------------------- documents */

        Alpine.data('agencyUpload', function () {
            return {
                kind: 'cac',
                busy: false,
                error: '',

                async upload() {
                    const file = this.$refs.file && this.$refs.file.files ? this.$refs.file.files[0] : null;

                    if (!file) {
                        this.error = 'Choose a file first.';
                        return;
                    }

                    this.busy = true;
                    this.error = '';

                    try {
                        const body = new FormData();
                        body.append('kind', this.kind);
                        body.append('file', file);

                        await window.App.request('/api/agency/documents', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': A.csrf || '' },
                            body: body
                        });

                        window.location.reload();
                    } catch (e) {
                        this.error = e.message || 'The document could not be uploaded.';
                        this.busy = false;
                    }
                }
            };
        });

        /* ------------------------------------------------------------- riders */

        Alpine.data('agencyRider', function () {
            return {
                fullname: '',
                phone: '',
                busy: false,
                error: '',

                async add() {
                    this.busy = true;
                    this.error = '';

                    try {
                        await post('/api/agency/riders', { fullname: this.fullname, phone: this.phone });
                        window.location.reload();
                    } catch (e) {
                        this.error = e.message || 'Could not add that rider.';
                        this.busy = false;
                    }
                }
            };
        });
    });
})();
