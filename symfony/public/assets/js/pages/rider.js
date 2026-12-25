/**
 * 10 §7 A3 — the rider's phone page.
 *
 * Two components, nothing else:
 *   riderCode(token)  type the six digits the dispatcher read out
 *   riderJob(token)   the job, and the three moves (picked / delivered / failed)
 *
 * No session, so no CSRF header: there is no signed-in authority to borrow, and
 * the link plus the typed code are the whole gate. Plain fetch, one shape of
 * answer `{ok, message}` (the server's Json envelope).
 */
(function () {
    'use strict';

    const strings = ((window.APP || {}).strings) || {};

    async function post(url, body) {
        const res = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify(body || {})
        });

        let payload = null;

        try {
            payload = await res.json();
        } catch (e) {
            payload = null;
        }

        if (!res.ok || !payload || payload.ok !== true) {
            throw new Error((payload && (payload.message || payload.error)) || 'HTTP ' + res.status);
        }

        return payload;
    }

    document.addEventListener('alpine:init', function () {
        /* ------------------------------------------------------- the six digits */

        Alpine.data('riderCode', function (token) {
            return {
                token: token,
                otp: '',
                busy: false,
                error: '',

                async verify() {
                    if (this.busy) {
                        return;
                    }

                    this.busy = true;
                    this.error = '';

                    try {
                        await post('/api/rider/' + this.token + '/verify', { otp: this.otp });
                        window.location.reload();
                    } catch (e) {
                        this.error = (e && e.message) ? e.message : (strings.rider_msg_bad_code || '');
                        this.busy = false;
                    }
                }
            };
        });

        /* ------------------------------------------------------------ the job */

        Alpine.data('riderJob', function (token, initialStatus) {
            return {
                token: token,
                status: initialStatus || '',
                busy: false,
                error: '',
                done: '',

                async move(status) {
                    if (this.busy) {
                        return;
                    }

                    this.busy = true;
                    this.error = '';

                    try {
                        await post('/api/rider/' + this.token + '/status', { status: status });

                        this.status = status;

                        if (status === 'delivered') {
                            this.done = strings.rider_done_delivered || '';
                        } else if (status === 'failed') {
                            this.done = strings.rider_done_failed || '';
                        } else {
                            window.location.reload();
                            return;
                        }
                    } catch (e) {
                        this.error = (e && e.message) ? e.message : (strings.rider_msg_status_bad || '');
                    } finally {
                        this.busy = false;
                    }
                }
            };
        });
    });
})();
