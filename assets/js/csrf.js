/*
 * CSRF for every write, without touching 50 forms and 30 fetch calls.
 *
 * CodeIgniter's check reads `$_POST['csrf_token']` and compares it with the
 * cookie, so this file does two things:
 *
 *   1. on submit, adds the hidden field to any POST form that lacks it;
 *   2. wraps `window.fetch` so every same-origin non-GET call carries the token
 *      — inside a JSON body, a FormData, a urlencoded body, or the query string.
 *
 * The token comes from <meta name="csrf-token">, which the head partials render.
 * If the tag is missing (print windows), nothing is patched and nothing breaks.
 */
(function () {
	'use strict';

	var meta = document.querySelector('meta[name="csrf-token"]');
	if (!meta) {
		return;
	}

	var token = meta.getAttribute('content') || '';
	var field = meta.getAttribute('data-field') || 'csrf_token';

	function injectForm(form) {
		if (!form || (form.method || '').toLowerCase() !== 'post') {
			return;
		}

		if (form.querySelector('input[name="' + field + '"]')) {
			return;
		}

		var input = document.createElement('input');
		input.type = 'hidden';
		input.name = field;
		input.value = token;
		form.appendChild(input);
	}

	// Capture phase: runs before any handler that might call submit() itself.
	document.addEventListener('submit', function (event) {
		injectForm(event.target);
	}, true);

	// Forms submitted from script (this.form.submit()) never fire the event.
	document.addEventListener('DOMContentLoaded', function () {
		Array.prototype.forEach.call(document.querySelectorAll('form'), injectForm);
	});

	var originalFetch = window.fetch;

	if (typeof originalFetch !== 'function') {
		return;
	}
	window.fetch = function (input, init) {
		init = init || {};

		var method = (init.method || (input && input.method) || 'GET').toUpperCase();

		if (method === 'GET' || method === 'HEAD') {
			return originalFetch.call(window, input, init);
		}

		var url = typeof input === 'string' ? input : ((input && input.url) || '');
		var sameOrigin = url === '' || url.charAt(0) === '/' ||
			url.indexOf(window.location.origin) === 0;

		if (!sameOrigin) {
			return originalFetch.call(window, input, init);
		}

		var headers = new Headers(init.headers || (input && input.headers) || {});
		var contentType = headers.get('Content-Type') || '';

		if (contentType.indexOf('application/json') !== -1 && typeof init.body === 'string') {
			try {
				var payload = JSON.parse(init.body || '{}');
				payload[field] = token;
				init.body = JSON.stringify(payload);
			} catch (e) {
				// Not JSON we can read — fall back to the query string below.
			}
		} else if (typeof FormData !== 'undefined' && init.body instanceof FormData) {
			init.body.append(field, token);
		} else if (typeof URLSearchParams !== 'undefined' && init.body instanceof URLSearchParams) {
			// `fetch(url, { body: new URLSearchParams({...}) })` is the most common
			// shape in the migrated screens (33 views). It is neither a string nor a
			// FormData, so before this branch the token was never added, CodeIgniter
			// found no $_POST[csrf_token], and the write was refused with 403 —
			// "The action you have requested is not allowed" for every such save.
			init.body.append(field, token);
		} else if (typeof init.body === 'string' && contentType.indexOf('application/x-www-form-urlencoded') !== -1) {
			init.body = init.body + (init.body ? '&' : '') + field + '=' + encodeURIComponent(token);
		} else if (init.body && typeof init.body.append === 'function') {
			// Any other body-like object (a FormData polyfill, a search-params clone).
			try { init.body.append(field, token); } catch (e) {}
		}

		// Last resort for a body this script cannot inspect (a Blob, a stream, an
		// empty POST): mirror the token into the query string. CodeIgniter does not
		// read it from there, but the header below and the hook in
		// application/hooks/JsonBody.php do, so the request still carries proof.
		if (!init.body && url.indexOf('?') !== -1) {
			init.url = url + '&' + field + '=' + encodeURIComponent(token);
		}

		headers.set('X-CSRF-Token', token);
		init.headers = headers;

		return originalFetch.call(window, input, init);
	};
})();

/*
 * The legacy jQuery POS (pos_header.php) still posts with $.ajax / $.post.
 * fetch() is patched above; this covers the other transport until that screen
 * is migrated, so turning CSRF on does not silently break holding a bill.
 */
if (window.jQuery && window.jQuery.ajaxPrefilter) {
	window.jQuery.ajaxPrefilter(function (options) {
		var method = (options.type || 'GET').toUpperCase();

		if (method === 'GET' || method === 'HEAD') {
			return;
		}

		if (typeof options.data === 'object' && options.data !== null &&
			!(typeof FormData !== 'undefined' && options.data instanceof FormData)) {
			options.data[field] = token;
		} else {
			options.data = (options.data ? options.data + '&' : '') + field + '=' + encodeURIComponent(token);
		}
	});
}
