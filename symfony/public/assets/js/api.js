/**
 * api.js — the only way this application talks to the server.
 *
 * Replaces assets/js/kyahi.js's Kyahi.post / Kyahi.netError pair from the legacy
 * app, with the same promise: a failure the operator can read, never
 * "Network error" and never an empty box. AGENTS.md §3.3 / docs 01 §5.
 *
 * The envelope is always { ok, message, data, meta, errors, redirect }.
 */
(function () {
    'use strict';

    const MESSAGES = {
        network: 'The server could not be reached. Check your connection, then try again.',
        timeout: 'The server took too long to answer. Nothing was saved — try again.',
        offline: 'You appear to be offline. Reconnect, then try again.',
        server: 'Something went wrong on the server. Nothing was saved.',
        empty: 'The server did not return a readable answer. Nothing was saved.',
        signedOut: 'Your session has ended. Sign in again to continue.',
        forbidden: 'You do not have permission to do that.',
        notFound: 'That record no longer exists.'
    };

    function ApiError(message, status, errors) {
        this.name = 'ApiError';
        this.message = message;
        this.status = status || 0;
        this.errors = errors || {};
    }
    ApiError.prototype = Object.create(Error.prototype);

    /** Turn anything thrown/returned into one honest sentence. */
    function explain(status, payload) {
        // Only OUR envelope's message is fit to show: Symfony's debug page and
        // problem+json documents carry developer text ("No route found for
        // GET http://…") that means nothing on a shop floor.
        const ours = payload && typeof payload.ok === 'boolean' && payload.ok === false;

        if (ours && typeof payload.message === 'string' && payload.message.trim() !== '') {
            return payload.message.trim();
        }

        if (status === 0) {
            return navigator.onLine === false ? MESSAGES.offline : MESSAGES.network;
        }
        if (status === 401) { return MESSAGES.signedOut; }
        if (status === 403) { return MESSAGES.forbidden; }
        if (status === 404) { return MESSAGES.notFound; }
        if (status >= 500) { return MESSAGES.server; }
        if (status >= 400) { return MESSAGES.empty; }

        return MESSAGES.empty;
    }

    /**
     * @param {string} url
     * @param {object} [options] { method, body, headers, timeout }
     * @returns {Promise<object>} the envelope's `data`
     */
    async function raw(url, options) {
        const opts = options || {};
        const controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
        const timer = controller ? setTimeout(() => controller.abort(), opts.timeout || 20000) : null;

        const headers = Object.assign({
            'X-Requested-With': 'XMLHttpRequest',
            'Accept': 'application/json'
        }, opts.headers || {});

        let body = opts.body;
        if (body !== undefined && body !== null && typeof body !== 'string' && !(body instanceof FormData)) {
            headers['Content-Type'] = 'application/json';
            body = JSON.stringify(body);
        }

        let response;
        try {
            response = await fetch(url, {
                method: opts.method || (body !== undefined ? 'POST' : 'GET'),
                headers,
                body,
                credentials: 'same-origin',
                signal: controller ? controller.signal : undefined
            });
        } catch (e) {
            clearTimeout(timer);
            throw new ApiError(
                e && e.name === 'AbortError' ? MESSAGES.timeout : explain(0, null),
                0,
                {}
            );
        } finally {
            clearTimeout(timer);
        }

        let payload = null;
        const text = await response.text();

        if (text !== '') {
            try {
                payload = JSON.parse(text);
            } catch (e) {
                // A PHP notice printed before the JSON, a proxy error page, a PDF…
                payload = null;
            }
        }

        if (!response.ok || !payload || payload.ok !== true) {
            /*
             * A read-only shop tried to write. The answer is the same sentence
             * everywhere ("This shop is read-only right now…") but the surface
             * is ONE centred dialog with a way to renew — not an inline box on
             * the form plus a toast behind the modal. The shell listens for the
             * event; the error it raises is silent (empty message) so the page
             * that made the call adds nothing of its own.
             */
            if (payload && payload.ok === false && payload.meta && payload.meta.reason === 'subscription_expired') {
                const gate = new ApiError('', response.status, {});
                gate.silent = true;
                gate.reason = 'subscription_expired';
                gate.subscribeUrl = payload.meta.subscribe_url || '/subscription';
                window.dispatchEvent(new CustomEvent('sp:subscription-required', { detail: payload.meta }));

                throw gate;
            }

            throw new ApiError(explain(response.status, payload), response.status, (payload && payload.errors) || {});
        }

        if (payload.redirect) {
            window.location.href = payload.redirect;
        }

        return payload;
    }

    /** The common case: the `data` of a successful envelope. */
    async function request(url, options) {
        const payload = await raw(url, options);

        return payload.data === undefined ? payload : payload.data;
    }

    /**
     * The whole envelope, for the screens that need `meta` (page, total) as well as
     * the payload. `request()` stays the common case: it hands back `data` only, so
     * most callers never learn the envelope exists.
     */
    async function requestEnvelope(url, options) {
        try {
            const payload = await raw(url, options);

            return { data: payload.data === undefined ? null : payload.data, meta: payload.meta || {}, message: payload.message || '' };
        } catch (e) {
            throw e;
        }
    }

    window.App = window.App || {};
    window.App.request = request;
    window.App.requestEnvelope = requestEnvelope;
    window.App.explain = explain;
    window.App.ApiError = ApiError;

    // Kept for the legacy views that still call Kyahi.netError(e) during the
    // migration; both apps must never be live on the same page, so this is a
    // one-line compatibility shim, not a second implementation.
    window.Kyahi = window.Kyahi || {};
    window.Kyahi.netError = function (e) {
        return (e && e.message) ? e.message : MESSAGES.network;
    };
})();
