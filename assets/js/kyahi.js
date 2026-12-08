/**
 * KYA-HI POS — shared Alpine.js helpers.
 *
 * Loaded BEFORE the Alpine CDN script (both with `defer`, in this order)
 * so that `alpine:init` listeners register before Alpine starts.
 *
 * Provides:
 *   - Alpine.data('kyahiAlert', ...)  -> shared alert/toast component
 *   - Kyahi.alert(type, message)      -> dispatch a global alert event
 *   - Kyahi.postJSON(url, data)       -> fetch() wrapper returning the
 *                                        standard { success, message, data, redirect } shape
 */
(function () {
    'use strict';

    var Kyahi = window.Kyahi = window.Kyahi || {};

    // ---- Global alert trigger -------------------------------------------------
    // An error toast may never be empty or bare: a blank one looks like a bug and
    // a one-word one ("Error", "Failed.") is indistinguishable between ten
    // different causes. Kyahi.msg() supplies the professional fallback.
    Kyahi.alert = function (type, message) {
        var kind = type || 'success';
        var text = message;

        if (text === undefined || text === null || String(text).trim() === '') {
            text = (kind === 'error') ? Kyahi.msg('unknown') : '';
        } else if (kind === 'error' && /^(error|failed|failure|failed\.|error\.)$/i.test(String(text).trim())) {
            text = Kyahi.msg('unknown');
        }

        window.dispatchEvent(new CustomEvent('kyahi-alert', {
            detail: { type: kind, message: text }
        }));
    };

    // ---- Toast, then navigate -------------------------------------------------
    // Any "save, show a toast, then leave the page" flow MUST give the toast time
    // to be read: navigating away immediately wipes it out mid-animation, which
    // looks like the toast "hid too fast". Use these helpers instead of pairing
    // Kyahi.alert() with a hand-rolled setTimeout, so the lead time lives in
    // exactly one place and never drifts between pages.
    Kyahi.ALERT_LEAD_MS = 2000;

    /**
     * Show a toast, then run `after` once it has been readable.
     * @param {string}   type    'success' | 'error'
     * @param {string}   message
     * @param {Function} [after] runs after the lead time
     * @param {number}   [delay] optional override in milliseconds
     */
    Kyahi.alertThen = function (type, message, after, delay) {
        Kyahi.alert(type, message);
        var wait = (typeof delay === 'number') ? delay : Kyahi.ALERT_LEAD_MS;
        setTimeout(function () {
            if (typeof after === 'function') { after(); }
        }, wait);
    };

    /** Toast, then navigate to `url` (no-op if url is falsy). */
    Kyahi.alertAndGo = function (type, message, url, delay) {
        Kyahi.alertThen(type, message, function () {
            if (url) { window.location.href = url; }
        }, delay);
    };

    /** Toast, then reload the current page. */
    Kyahi.alertAndReload = function (type, message, delay) {
        Kyahi.alertThen(type, message, function () { window.location.reload(); }, delay);
    };

    // ---- Failure vocabulary ---------------------------------------------------
    // Every failed request must end in a sentence a shopkeeper can act on: what
    // happened, whether the work was saved, and what to do next.
    //
    // "Network error." answered none of that. It read exactly the same for a dead
    // link, a 403, an expired session and a database crash — four problems with
    // four different fixes — and it told the user nothing about their sale. So the
    // sentence is now chosen from the FAILURE, not from the catch block.
    //
    // The literals below are English on purpose: this file cannot read the
    // language packs. tailwind_header.php and pos_tw_header.php overwrite
    // Kyahi.T with the translated copy for the active language, so a business
    // running in French or Arabic never sees English.
    Kyahi.T = Kyahi.T || {};

    Kyahi.ERROR_TEXT = {
        unreachable: 'The server could not be reached, so nothing was saved. Check your internet connection and try again.',
        timeout: 'The server took too long to answer, so the action was stopped. Try again — if it keeps happening, the connection is slow right now.',
        offline: 'You are offline, so nothing was saved. Reconnect and try again.',
        forbidden: 'Your account is not allowed to do this. Ask an administrator for the permission.',
        session: 'Your session has expired. Sign in again, then repeat the last action — nothing was saved.',
        notfound: 'The record you were working on no longer exists. Reload the page to see the current list.',
        conflict: 'Someone else changed this record while you were editing it. Reload the page and apply your change again.',
        server: 'The server could not complete the action, so nothing was saved. Try again; if it repeats, tell support the time it happened.',
        invalid: 'Some of the details entered are not valid. Check the fields marked in red and try again.',
        unknown: 'The action did not complete. Try again; if it repeats, tell support the time it happened.'
    };

    /** Translated sentence for a failure kind (English fallback). */
    Kyahi.msg = function (kind) {
        return Kyahi.T[kind] || Kyahi.ERROR_TEXT[kind] || Kyahi.ERROR_TEXT.unknown;
    };

    /**
     * Classify anything fetch()/postJSON throws into a failure kind.
     * @param  {*} err
     * @return {string} a key of ERROR_TEXT
     */
    Kyahi.errorKind = function (err) {
        if (!err) { return 'unknown'; }
        if (err.kind && Kyahi.ERROR_TEXT[err.kind]) { return err.kind; }

        var status = err.status || 0;

        if (!status) {
            var raw = String(err.message || err);
            if (err.name === 'AbortError' || /timeout|timed?\s*out/i.test(raw)) { return 'timeout'; }
            // fetch() rejects with a TypeError for "the request never left the
            // building" — no status, no body. That is the only real network fault;
            // everything else has an HTTP answer and must not be described as one.
            if (err instanceof TypeError
                || /failed to fetch|networkerror|load failed|network error/i.test(raw)) {
                return 'unreachable';
            }
            return 'unknown';
        }

        if (status === 401 || status === 419) { return 'session'; }
        if (status === 403) {
            // CI3 answers a stale CSRF token with 403 too. That is a session
            // problem, not a permission problem, and the fix is different.
            var body = String(err.serverMessage || '');
            return /csrf|not allowed|session/i.test(body) ? 'session' : 'forbidden';
        }
        if (status === 404) { return 'notfound'; }
        if (status === 409) { return 'conflict'; }
        if (status === 422) { return 'invalid'; }
        if (status >= 500) { return 'server'; }

        return 'unknown';
    };

    /** The professional sentence for anything thrown. */
    Kyahi.errorText = function (err) {
        var kind = Kyahi.errorKind(err);
        // A refusal the server explained itself (api_response(false, 'Customer
        // already exists')) is more useful than any generic sentence.
        if (err && err.serverMessage && (kind === 'invalid' || kind === 'conflict')) {
            return err.serverMessage;
        }
        return Kyahi.msg(kind);
    };

    /**
     * Report a failed request correctly.
     *
     * Replaces `Kyahi.alert('error', 'Network error.')` everywhere. Always returns
     * the sentence, so a caller that shows it inline (a form error slot) can use
     * the same words as a caller that shows a toast.
     *
     * @param {*}      err    whatever the catch block caught
     * @param {Object} [opts] { prefix: 'Customer not saved.', silent: true }
     * @return {string}
     */
    Kyahi.netError = function (err, opts) {
        opts = opts || {};
        var text = Kyahi.errorText(err);
        if (opts.prefix) { text = opts.prefix + ' ' + text; }
        if (!opts.silent) { Kyahi.alert('error', text); }
        return text;
    };

    // ---- Permission mirror ----------------------------------------------------
    // tailwind_header.php injects window.Kyahi.perms (permission key => bool) once
    // per page. Views use Kyahi.can() to hide controls; the controller re-checks
    // every write server-side, so this is UX only and never security.
    Kyahi.perms = Kyahi.perms || {};

    Kyahi.can = function (permission) {
        return Kyahi.perms[permission] === true;
    };

    // ---- Date helpers for report filters --------------------------------------
    // One definition of "today", "last 7 days", "this month" so every report
    // offers the same presets and the same ISO values the endpoints expect.
    Kyahi.dates = {
        iso: function (d) {
            return d.getFullYear() + '-' +
                String(d.getMonth() + 1).padStart(2, '0') + '-' +
                String(d.getDate()).padStart(2, '0');
        },
        today: function () { return Kyahi.dates.iso(new Date()); },
        daysAgo: function (n) { var d = new Date(); d.setDate(d.getDate() - n); return Kyahi.dates.iso(d); },
        monthStart: function () { var d = new Date(); return Kyahi.dates.iso(new Date(d.getFullYear(), d.getMonth(), 1)); },
        monthEnd: function () { var d = new Date(); return Kyahi.dates.iso(new Date(d.getFullYear(), d.getMonth() + 1, 0)); },
        lastMonthStart: function () { var d = new Date(); return Kyahi.dates.iso(new Date(d.getFullYear(), d.getMonth() - 1, 1)); },
        lastMonthEnd: function () { var d = new Date(); return Kyahi.dates.iso(new Date(d.getFullYear(), d.getMonth(), 0)); },
        pretty: function (iso) {
            if (!iso) { return ''; }
            var p = String(iso).split('-');
            return (p.length === 3) ? (p[2] + '/' + p[1] + '/' + p[0]) : iso;
        }
    };

    // Remember the last filter a user chose for a report (per browser).
    Kyahi.rememberReport = function (key, data) {
        try { localStorage.setItem('kyahi.report.' + key, JSON.stringify(data)); } catch (e) {}
    };
    Kyahi.recallReport = function (key) {
        try {
            var raw = localStorage.getItem('kyahi.report.' + key);
            return raw ? JSON.parse(raw) : null;
        } catch (e) { return null; }
    };

    // ---- JSON post wrapper ----------------------------------------------------
    // Sends JSON in the body AND mirrors scalar params in the query string, so
    // the data still arrives even if the server follows a redirect (which drops
    // the POST body) or the host cannot read the JSON body.
    Kyahi.postJSON = function (url, data) {
        data = data || {};

        var parts = [];
        Object.keys(data).forEach(function (k) {
            var v = data[k];
            if (v === null || typeof v === 'object') { return; }
            parts.push(encodeURIComponent(k) + '=' + encodeURIComponent(v));
        });

        var fullUrl = url;
        if (parts.length > 0) {
            fullUrl += (url.indexOf('?') === -1 ? '?' : '&') + parts.join('&');
        }

        return fetch(fullUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify(data)
        }).then(function (res) {
            // Read the body as TEXT first: a refused request often answers with an
            // HTML error page (CI3's 403/500 screens), and `res.json()` on that
            // throws a parse error which the caller then reports as a network
            // fault — which is the wrong advice, and the reason "Network error."
            // appeared for permission and server problems too.
            return res.text().then(function (body) {
                var json = null;
                try { json = body ? JSON.parse(body) : null; } catch (e) { json = null; }

                if (!res.ok) {
                    var err = new Error('HTTP ' + res.status);
                    err.status = res.status;
                    err.serverMessage = (json && json.message) ? String(json.message) : '';
                    err.kind = Kyahi.errorKind(err);
                    throw err;
                }

                if (json === null) {
                    // 200 but not JSON: the request was answered by a redirect or
                    // an error page, so the action did NOT happen. Saying so is the
                    // whole point — a silent `undefined` here used to read as
                    // "Network error" later, on a screen that had saved nothing.
                    var bad = new Error('Unreadable response');
                    bad.status = res.status;
                    bad.kind = 'server';
                    throw bad;
                }

                return json;
            });
        });
    };

    // ---- Alpine component registration ---------------------------------------
    document.addEventListener('alpine:init', function () {
        if (window.Alpine && Alpine.data) {
            Alpine.data('kyahiAlert', function () {
                return {
                    show: false,
                    type: 'success',
                    message: '',
                    timer: null,
                    flash: function (type, message) {
                        this.type = type || 'success';
                        this.message = message || '';
                        this.show = true;

                        if (this.timer) {
                            clearTimeout(this.timer);
                        }

                        var self = this;
                        this.timer = setTimeout(function () {
                            self.show = false;
                        }, 5000);
                    },
                    hide: function () {
                        this.show = false;
                        if (this.timer) {
                            clearTimeout(this.timer);
                        }
                    }
                };
            });
        }
    });
})();
