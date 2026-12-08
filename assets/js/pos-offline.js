/*
 * KYA-HI POS — Offline engine (PWA)
 * ============================================================================
 * Client side of docs/OFFLINE_POS_PROPOSAL.md.
 *
 * Design rules this file obeys:
 *   • AUTOMATIC. There is no "offline mode" for the cashier to forget. We
 *     detect the state from navigator.onLine + a real ping + fail-over on
 *     write, and we switch the UI ourselves.
 *   • ONE WRITER. A queued sale is not a different kind of sale: the server
 *     replays it through Pos::insertSale(). Here we only carry the payload.
 *   • NOTHING IS EVER DROPPED. A queued sale is removed only after the server
 *     says "imported" or "duplicate". Everything else stays and is retryable.
 *   • CREDIT IS REFUSED OFFLINE. A credit sale depends on a balance we cannot
 *     verify without a network, so we block it and explain why (§7.1).
 *
 * Storage: IndexedDB database `kyahi_pos`
 *   meta    (keyPath 'k')  -> device_uuid, device_label, bootstrap, last_sync
 *   queue   (keyPath 'offline_ref') -> one record per unsynced sale
 * ============================================================================
 */
(function (window, document) {
	'use strict';

	var DB_NAME = 'kyahi_pos';
	var DB_VERSION = 1;
	var APP_VERSION = '1.1';

	/* ------------------------------------------------------------------ *
	 * Small IndexedDB promise wrapper
	 * ------------------------------------------------------------------ */
	function openDb() {
		return new Promise(function (resolve, reject) {
			if (!('indexedDB' in window)) {
				reject(new Error('no-indexeddb'));
				return;
			}
			var req = indexedDB.open(DB_NAME, DB_VERSION);

			req.onupgradeneeded = function (e) {
				var db = e.target.result;
				if (!db.objectStoreNames.contains('meta')) {
					db.createObjectStore('meta', { keyPath: 'k' });
				}
				if (!db.objectStoreNames.contains('queue')) {
					var q = db.createObjectStore('queue', { keyPath: 'offline_ref' });
					q.createIndex('created', 'created', { unique: false });
				}
			};

			req.onsuccess = function () { resolve(req.result); };
			req.onerror = function () { reject(req.error); };
		});
	}

	function tx(db, store, mode) {
		return db.transaction(store, mode).objectStore(store);
	}

	function idbGet(store, key) {
		return openDb().then(function (db) {
			return new Promise(function (resolve, reject) {
				var r = tx(db, store, 'readonly').get(key);
				r.onsuccess = function () { resolve(r.result); };
				r.onerror = function () { reject(r.error); };
			});
		});
	}

	function idbPut(store, value) {
		return openDb().then(function (db) {
			return new Promise(function (resolve, reject) {
				var r = tx(db, store, 'readwrite').put(value);
				r.onsuccess = function () { resolve(value); };
				r.onerror = function () { reject(r.error); };
			});
		});
	}

	/**
	 * The CSRF token, for the SERVICE WORKER.
	 *
	 * CodeIgniter reads $_POST, and a worker has no DOM to read the <meta> tag
	 * from. The page therefore stores the token beside the device identity, and
	 * the worker sends it with the replayed sale. Without it a worker flush is
	 * refused 403 and the queue can never drain while the tab is closed.
	 */
	function storeCsrfToken() {
		try {
			var meta = document.querySelector('meta[name="csrf-token"]');
			var token = meta ? String(meta.getAttribute('content') || '') : '';

			if (token === '') { return Promise.resolve(); }

			return idbPut('meta', { k: 'csrf', v: token });
		} catch (e) {
			return Promise.resolve();
		}
	}

	/**
	 * Ask the service worker to drain the queue once the network returns, even
	 * if this page is long closed. Browsers without Background Sync get a
	 * one-off message instead; silence is fine because the page still syncs.
	 */
	function requestBackgroundFlush() {
		try {
			if (!navigator.serviceWorker || !navigator.serviceWorker.ready) { return; }
			navigator.serviceWorker.ready.then(function (reg) {
				if (reg.sync && typeof reg.sync.register === 'function') {
					reg.sync.register('pos-flush')['catch'](function () {});
					return;
				}
				if (navigator.serviceWorker.controller) {
					navigator.serviceWorker.controller.postMessage({ type: 'pos-flush' });
				}
			})['catch'](function () {});
		} catch (e) { /* no worker, no problem */ }
	}

	function idbDelete(store, key) {
		return openDb().then(function (db) {
			return new Promise(function (resolve, reject) {
				var r = tx(db, store, 'readwrite').delete(key);
				r.onsuccess = function () { resolve(key); };
				r.onerror = function () { reject(r.error); };
			});
		});
	}

	function idbAll(store) {
		return openDb().then(function (db) {
			return new Promise(function (resolve, reject) {
				var r = tx(db, store, 'readonly').getAll();
				r.onsuccess = function () { resolve(r.result || []); };
				r.onerror = function () { reject(r.error); };
			});
		});
	}

	/* ------------------------------------------------------------------ *
	 * State
	 * ------------------------------------------------------------------ */
	var listeners = {};

	var state = {
		enabled: false,
		/** 'online' | 'offline' | 'syncing' | 'error' */
		status: 'online',
		pending: 0,
		failed: 0,
		/** May a sale be HELD when the server is unreachable? (db_upgrade_039) */
		queueSales: true,
		/** Amount (not only count) the till is holding — reconciles the books. */
		pendingTotal: 0,
		pendingOldest: '',
		/** Identity of the installation this queue belongs to (db_upgrade_038). */
		installId: '',
		deviceUuid: '',
		deviceLabel: '',
		bootstrap: null,
		lastSync: null,
		lastError: '',
		// When the line was last proven dead (ms). submitSale() uses this so a
		// FRESH failure queues instantly while a STALE 'offline' flag is retried.
		lastFailureAt: 0
	};

	function emit(name, payload) {
		(listeners[name] || []).forEach(function (fn) {
			try { fn(payload); } catch (e) { /* a bad listener must not break the POS */ }
		});
	}

	function setStatus(s, message) {
		var changed = (state.status !== s);

		if (changed) {
			state.status = s;
		}
		// EVERY transition to 'offline' is a real failure signal, so remember
		// when it happened. submitSale() trusts a recent one and retries a stale
		// one — see the comment there.
		if (s === 'offline') {
			state.lastFailureAt = Date.now();
		}
		// An empty string CLEARS the reason, so a recovered till stops showing a
		// stale error next to a green pill.
		if (typeof message === 'string' && message !== state.lastError) {
			state.lastError = message;
			changed = true;
		}
		if (changed) {
			emit('state', snapshot());
		}
	}

	function snapshot() {
		return {
			enabled: state.enabled,
			status: state.status,
			pending: state.pending,
			failed: state.failed,
			pending_total: state.pendingTotal,
			pending_oldest: state.pendingOldest,
			queue_sales: state.queueSales,
			install_id: state.installId,
			device_label: state.deviceLabel,
			last_sync: state.lastSync,
			message: state.lastError
		};
	}

	function on(name, fn) {
		(listeners[name] = listeners[name] || []).push(fn);
	}

	/* ------------------------------------------------------------------ *
	 * Identity
	 * ------------------------------------------------------------------ */
	function uuid4() {
		if (window.crypto && typeof window.crypto.randomUUID === 'function') {
			return window.crypto.randomUUID();
		}
		// Short, human-readable device token: 4 chars from a safe alphabet.
		var alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789', out = '';
		var buf = new Uint8Array(4);
		if (window.crypto && window.crypto.getRandomValues) {
			window.crypto.getRandomValues(buf);
		} else {
			for (var i = 0; i < 4; i++) { buf[i] = Math.floor(Math.random() * 256); }
		}
		for (var j = 0; j < 4; j++) { out += alphabet[buf[j] % alphabet.length]; }
		return out;
	}

	/**
	 * Identity of an offline sale (§5.1):
	 *   OUT-<outlet>-<device>-<epoch_ms>-<counter>
	 * The counter makes it unique even for two sales inside the same
	 * millisecond, and the whole string is the server-side idempotency key.
	 */
	var counter = 0;
	function makeRef(outletId, deviceToken) {
		counter = (counter + 1) % 10000;
		var pad = ('0000' + counter).slice(-4);
		return 'OUT-' + outletId + '-' + deviceToken + '-' + Date.now() + '-' + pad;
	}

	/* ------------------------------------------------------------------ *
	 * Formatting helpers
	 * ------------------------------------------------------------------ */
	function money(n, symbol) {
		var v = parseFloat(n) || 0;
		var s = v.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
		return symbol ? symbol + ' ' + s : s;
	}

	/**
	 * A quantity written the way a shop writes it: 0.5 -> "1/2", 0.25 -> "1/4",
	 * 1.5 -> "1 1/2". Anything that is not a conventional fraction (0.7) stays a
	 * plain decimal. Display only — quantities are still carried as numbers.
	 */
	function qtyLabel(q) {
		var v = parseFloat(q);
		if (!v || isNaN(v)) { return '0'; }

		var sign = (v < 0) ? '-' : '';
		var abs = Math.abs(v);
		var whole = Math.floor(abs);
		var frac = abs - whole;

		if (frac < 0.0001) { return sign + String(whole); }

		// Smallest denominator first, so 0.5 reads "1/2" and never "2/4".
		var dens = [2, 3, 4, 5, 6, 8];
		for (var k = 0; k < dens.length; k++) {
			var den = dens[k];
			var num = Math.round(frac * den);
			if (num < 1 || num >= den) { continue; }
			if (Math.abs(frac - (num / den)) > 0.01) { continue; }
			var div = gcd(num, den);
			return sign + (whole > 0 ? whole + ' ' : '') + (num / div) + '/' + (den / div);
		}

		return sign + String(Math.round(abs * 1000) / 1000);
	}

	function gcd(a, b) {
		a = Math.abs(a);
		b = Math.abs(b);
		while (b) { var t = a % b; a = b; b = t; }
		return a || 1;
	}

	function esc(s) {
		return String(s === null || s === undefined ? '' : s)
			.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
	}

	function pad2(n) { return (n < 10 ? '0' : '') + n; }

	function fmtDateTime(d) {
		return d.getFullYear() + '-' + pad2(d.getMonth() + 1) + '-' + pad2(d.getDate()) +
			' ' + pad2(d.getHours()) + ':' + pad2(d.getMinutes()) + ':' + pad2(d.getSeconds());
	}

	function fmtDisplay(d) {
		return pad2(d.getDate()) + '/' + pad2(d.getMonth() + 1) + '/' + d.getFullYear() +
			' ' + pad2(d.getHours()) + ':' + pad2(d.getMinutes());
	}

	/* ------------------------------------------------------------------ *
	 * Network
	 * ------------------------------------------------------------------ */
	/*
	 * Resolve the application base URL from THIS script's own src, so the engine
	 * never depends on another script having run first. It is also loaded on the
	 * outlet chooser, where window.POS does not exist.
	 *   .../assets/js/pos-offline.js?v=2  ->  .../
	 */
	var SCRIPT_SRC = (function () {
		var s = document.currentScript;
		if (!s || !s.src) {
			var all = document.getElementsByTagName('script');
			for (var i = all.length - 1; i >= 0; i--) {
				if (all[i].src && all[i].src.indexOf('pos-offline.js') !== -1) { s = all[i]; break; }
			}
		}
		return (s && s.src) ? s.src : '';
	})();

	function base() {
		var i = SCRIPT_SRC.indexOf('assets/js/');
		if (i !== -1) { return SCRIPT_SRC.substring(0, i); }
		return (window.POS && window.POS.base) ? window.POS.base : '/';
	}

	/*
	 * res.json() used to be called directly, which made a NON-JSON reply
	 * indistinguishable from "the internet is down". A PHP notice or warning
	 * printed before the JSON (display_errors=On on a shared host, a PHP 8
	 * warning, an Apache error document, a redirect to the login page...) made
	 * the promise reject, so the engine flipped to Offline and started queueing
	 * every sale — even though the line was perfectly fine.
	 *
	 * readJson() reads the body as TEXT and recovers the JSON object from it.
	 * When there is no JSON at all it throws a SERVER error carrying the HTTP
	 * status, which is never mistaken for a network failure.
	 */
	function snippet(text) {
		return String(text || '').replace(/\s+/g, ' ').trim().slice(0, 200);
	}

	function serverError(status, text) {
		var err = new Error('The server replied with HTTP ' + status + ' instead of JSON.');
		err.server = true;
		err.httpStatus = status;
		err.body = snippet(text);
		return err;
	}

	function readJson(res) {
		return res.text().then(function (text) {
			if (res.status === 401) {
				var e401 = new Error('unauthenticated');
				e401.unauth = true;
				throw e401;
			}

			if (text) {
				try { return JSON.parse(text); } catch (e) { /* stray output before the JSON? */ }

				// Keep the JSON even when something was printed around it.
				var a = text.indexOf('{');
				var b = text.lastIndexOf('}');
				if (a !== -1 && b > a) {
					try { return JSON.parse(text.substring(a, b + 1)); } catch (e2) { /* not JSON */ }
				}
			}

			throw serverError(res.status, text);
		});
	}

	/*
	 * ONLY a request that never reached the server may count as "offline".
	 * If the server ANSWERED — a 500, a login redirect, a body that is not JSON,
	 * or an explicit success:false — the till is online, and claiming otherwise
	 * hides the fault and queues a sale the server may already have stored.
	 */
	function isNetworkFailure(err) {
		if (!err) { return false; }
		if (err.server || err.httpStatus || err.unauth) { return false; }
		if (err.name === 'AbortError' || err.name === 'TimeoutError') { return true; }
		return (err instanceof TypeError); // fetch() could not reach the server
	}

	/*
	 * "The server could not be reached and this deployment does not hold sales".
	 *
	 * A local / LAN server never queues: if the request fails, the SERVER is down,
	 * so the sale was not saved and saying otherwise would hide the fault and flood
	 * the books later. The cart stays on screen and the retry is safe because the
	 * till re-sends the same client_ref (orders.client_ref, db_upgrade_039).
	 */
	function unreachableError() {
		var err = new Error('The server could not be reached.');
		err.networkUnreachable = true;
		return err;
	}

	function postJSON(url, body, timeoutMs) {
		var ctrl = ('AbortController' in window) ? new AbortController() : null;
		var timer = null;

		if (ctrl) {
			timer = setTimeout(function () { ctrl.abort(); }, timeoutMs || 15000);
		}

		return fetch(url, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-Requested-With': 'XMLHttpRequest'
			},
			body: JSON.stringify(body || {}),
			signal: ctrl ? ctrl.signal : undefined
		}).then(function (res) {
			if (timer) { clearTimeout(timer); }
			return readJson(res);
		})['catch'](function (err) {
			if (timer) { clearTimeout(timer); }
			throw err;
		});
	}

	function getJSON(url, timeoutMs) {
		var ctrl = ('AbortController' in window) ? new AbortController() : null;
		var timer = null;

		if (ctrl) {
			timer = setTimeout(function () { ctrl.abort(); }, timeoutMs || 15000);
		}

		return fetch(url, {
			method: 'GET',
			credentials: 'same-origin',
			headers: { 'X-Requested-With': 'XMLHttpRequest' },
			signal: ctrl ? ctrl.signal : undefined
		}).then(function (res) {
			if (timer) { clearTimeout(timer); }
			return readJson(res);
		});
	}

	/* ------------------------------------------------------------------ *
	 * Device identity + registry
	 * ------------------------------------------------------------------ */
	function loadIdentity() {
		return openDb().then(function () {
			return idbGet('meta', 'device_uuid');
		}).then(function (row) {
			if (row && row.v) {
				state.deviceUuid = row.v;
			} else {
				state.deviceUuid = uuid4();
				return idbPut('meta', { k: 'device_uuid', v: state.deviceUuid });
			}
		}).then(function () {
			return idbGet('meta', 'device_label');
		}).then(function (row) {
			state.deviceLabel = (row && row.v) ? row.v : '';
		}).then(function () {
			// Cached identity of this installation, so a sale queued before the
			// first bootstrap still carries the right install_id.
			return idbGet('meta', 'install_id');
		}).then(function (row) {
			state.installId = (row && row.v) ? String(row.v) : '';
		});
	}

	/** The short device token used inside an offline_ref. */
	function deviceToken() {
		return String(state.deviceUuid || 'dev').replace(/-/g, '').slice(0, 4).toUpperCase();
	}

	function outletId() {
		if (window.POS && window.POS.outlet) {
			return parseInt(window.POS.outlet, 10) || 0;
		}
		return (state.bootstrap && state.bootstrap.outlet_id) ? state.bootstrap.outlet_id : 0;
	}

	/* ------------------------------------------------------------------ *
	 * Queue
	 * ------------------------------------------------------------------ */
	function refreshCounts() {
		return idbAll('queue').then(function (rows) {
			state.pending = rows.length;
			state.failed = rows.filter(function (r) { return r.status === 'failed'; }).length;

			// The AMOUNT held, not just how many: this is the figure the office
			// reads when it reconciles, and the one the heartbeat reports.
			var total = 0;
			var oldest = '';
			rows.forEach(function (r) {
				total += parseFloat(r.grandtotal) || 0;
				var created = String(r.created_datetime || '');
				if (created && (!oldest || created < oldest)) { oldest = created; }
			});
			state.pendingTotal = Math.round(total * 100) / 100;
			state.pendingOldest = oldest;

			emit('queue', snapshot());
			return snapshot();
		});
	}

	function queueSale(sale) {
		sale.status = 'queued';
		return idbPut('queue', sale).then(function () {
			return refreshCounts();
		}).then(function () {
			ping(); // tell the registry straight away: "this till is holding N"
			// ...and let the WORKER drain it if the network returns after this tab
			// is closed: the cashier must not have to keep the POS open.
			requestBackgroundFlush();
			return sale.offline_ref;
		});
	}

	function allQueued() {
		return idbAll('queue').then(function (rows) {
			return rows.sort(function (a, b) {
				return String(a.created).localeCompare(String(b.created));
			});
		});
	}

	function dropFromQueue(ref) {
		return idbDelete('queue', ref).then(function () { return refreshCounts(); });
	}

	/* ------------------------------------------------------------------ *
	 * Heartbeat
	 * ------------------------------------------------------------------ */
	var lastPing = 0;

	function ping(force, timeoutMs) {
		var now = Date.now();
		if (!force && (now - lastPing) < 55000) { return Promise.resolve(); }
		lastPing = now;

		return postJSON(base() + 'pos/device_ping', {
			device_uuid: state.deviceUuid,
			device_label: state.deviceLabel,
			outlet_id: outletId(),
			pending_count: state.pending,
			// How much is still held (sum of queued totals) and since when, so
			// the office can reconcile without touching the till.
			pending_total: state.pendingTotal,
			pending_oldest: state.pendingOldest,
			app_version: APP_VERSION
		}, timeoutMs || 8000).then(function () {
			if (state.status === 'offline' || state.status === 'error') {
				setStatus('online', '');
			} else {
				setStatus(state.status, ''); // just clear any stored reason
			}
		})['catch'](function (err) {
			// navigator.onLine is not trusted: it lies on captive portals and it
			// can stay "true" while every request fails (e.g. DNS is gone but the
			// network interface is still up).
			//
			// BUT only a request that never arrived proves the line is down. A
			// server-side fault (PHP warning before the JSON, 500, dead session)
			// must NOT be reported as "offline", or every later sale would be
			// queued instead of saved.
			if (isNetworkFailure(err)) {
				setStatus('offline');
			} else {
				setStatus(state.status, err.message + (err.body ? ' — ' + err.body : ''));
			}
		});
	}

	/* ------------------------------------------------------------------ *
	 * Bootstrap (cache the catalogue so the POS opens with no network)
	 * ------------------------------------------------------------------ */
	function bootstrap(force) {
		return idbGet('meta', 'bootstrap').then(function (row) {
			if (row && row.v) {
				state.bootstrap = row.v;
				state.enabled = !!(row.v.offline && row.v.offline.enabled);
				if (row.v.offline && row.v.offline.queue_sales === false) { state.queueSales = false; }
				if (row.v.install_id) { state.installId = String(row.v.install_id); }
				emit('catalog', state.bootstrap);
			}

			// Serve the cache instantly, then refresh in the background.
			var fresh = getJSON(base() + 'pos/offline_bootstrap'
				+ '?outlet_id=' + encodeURIComponent(outletId())
				+ '&device_uuid=' + encodeURIComponent(state.deviceUuid)
				+ '&device_label=' + encodeURIComponent(state.deviceLabel)
				+ '&pending_count=' + state.pending
				+ '&app_version=' + APP_VERSION, 20000)
				.then(function (json) {
					if (json && json.success && json.data) {
						state.bootstrap = json.data;
						state.enabled = !!(json.data.offline && json.data.offline.enabled);

						// Fast load and "may queue a sale" are decided by the SERVER
						// (db_upgrade_039): a local/LAN server reports queue_sales=false.
						state.queueSales = !(json.data.offline && json.data.offline.queue_sales === false);

						// Identity of the database this till belongs to. It is stamped
						// into every queued sale, so a queue can never be flushed into a
						// different installation (db_upgrade_038).
						if (json.data.install_id) {
							state.installId = String(json.data.install_id);
							idbPut('meta', { k: 'install_id', v: state.installId });
						}

						// The registry names the till ("Till 3"); remember it so every
						// later heartbeat and sale carries that label.
						if (json.data.device_label) {
							state.deviceLabel = json.data.device_label;
							idbPut('meta', { k: 'device_label', v: state.deviceLabel });
						}

						return idbPut('meta', { k: 'bootstrap', v: json.data }).then(function () {
							emit('catalog', json.data);
							setStatus('online');
							return json.data;
						});
					}
					return state.bootstrap;
				})['catch'](function (err) {
					// The cache is served either way, but only a request that truly
					// could not reach the server means the line is down. A server-side
					// error is NOT an offline event — treating it as one queues sales
					// that should have been posted.
					if (isNetworkFailure(err)) {
						setStatus('offline');
					} else {
						setStatus(state.status, err.message + (err.body ? ' — ' + err.body : ''));
					}
					return state.bootstrap;
				});

			if (!row || !row.v || force) { return fresh; }
			return state.bootstrap;
		});
	}

	/* ------------------------------------------------------------------ *
	 * Sync
	 * ------------------------------------------------------------------ */
	var syncing = false;

	function syncNow() {
		if (syncing) { return Promise.resolve(snapshot()); }

		return allQueued().then(function (rows) {
			if (!rows.length) { return refreshCounts(); }

			syncing = true;
			setStatus('syncing');

			// FIFO, capped so one request stays small (§5.4).
			var batch = rows.slice(0, 50);

			return postJSON(base() + 'pos/offline_sync', {
				install_id: state.installId || '',
				device_uuid: state.deviceUuid,
				device_label: state.deviceLabel,
				// The device's own clock, so the server can detect a badly set
				// clock. This is NOT compared against how old a sale is.
				device_time: fmtDateTime(new Date()),
				sales: batch
			}, 45000).then(function (json) {
				// A queue built against ANOTHER database is refused by the server
				// (nothing is written). Say so plainly and keep every receipt.
				if (json && json.success === false && json.data && json.data.foreign_install) {
					syncing = false;
					setStatus('error',
						'These receipts belong to another installation ('
						+ (json.data.queue_install_id || '?') + '), not to this server ('
						+ (json.data.install_id || '?') + '). Nothing was uploaded; export them instead.');
					return refreshCounts();
				}

				var results = (json && json.data && json.data.results) ? json.data.results : [];

				var removals = [];
				var retries = [];

				results.forEach(function (r) {
					// Only an explicit server ack removes a sale from the queue.
					if (r.status === 'imported' || r.status === 'duplicate') {
						removals.push(dropFromQueue(r.ref));
					} else {
						retries.push({ ref: r.ref, message: r.message || 'Import failed.' });
					}
				});

				return Promise.all(removals).then(function () {
					return Promise.all(retries.map(function (r) {
						return idbGet('queue', r.ref).then(function (rec) {
							if (rec) {
								rec.status = 'failed';
								rec.error = r.message;
								return idbPut('queue', rec);
							}
						});
					}));
				}).then(function () {
					state.lastSync = fmtDateTime(new Date());
					return idbPut('meta', { k: 'last_sync', v: state.lastSync });
				}).then(function () {
					return refreshCounts();
				}).then(function () {
					syncing = false;
					setStatus(retries.length ? 'error' : 'online');
					if (retries.length) {
						state.lastError = retries.length + ' sale(s) could not be imported.';
					}
					return bootstrap(true); // stock moved — refresh the catalogue
				});
			})['catch'](function (err) {
				syncing = false;
				if (err && err.unauth) {
					// Session gone (logout / disabled account). NEVER drop the
					// queue — ask the cashier to sign in and try again (§7.4).
					setStatus('error', 'Please sign in again to sync your pending sales.');
					return refreshCounts();
				}
				// The queue is kept either way; only a genuine network failure means
				// the till is offline. Everything else is a server fault worth
				// showing to the cashier instead of hiding behind "Offline".
				if (isNetworkFailure(err)) {
					setStatus('offline');
				} else {
					setStatus('error', err.message + (err.body ? ' — ' + err.body : ''));
				}
				return refreshCounts();
			});
		});
	}

	/* ------------------------------------------------------------------ *
	 * Client-side receipt (§7.3)
	 *
	 * Deliberately mirrors application/views/print_invoice.php: the same
	 * letterhead box, the same 5-column item table, the same 4-column totals
	 * table and the same footer, so an offline slip and a synced slip are
	 * indistinguishable on paper. The CSS is inlined and self-contained on
	 * purpose: a till with no network must never depend on Tailwind being
	 * cached inside the print frame. The online slip's logo is deliberately
	 * left out — no network means no guarantee the image is on the device.
	 *
	 * The "NOT SYNCED" note is screen-only. @media print hides it, so the paper
	 * the customer walks away with matches a synced sale exactly, while the
	 * cashier still sees the warning on screen (and in the shared image).
	 * ------------------------------------------------------------------ */
	function receiptHtml(sale) {
		var b = state.bootstrap || {};
		var outlet = b.outlet || {};

		var created = new Date(String(sale.created_datetime || '').replace(' ', 'T'));
		if (isNaN(created.getTime())) { created = new Date(); }

		/* print_invoice.php prints item prices without decimals (number_format(.., 0)). */
		function num0(n) {
			return Math.round(parseFloat(n) || 0).toLocaleString('en-US');
		}

		var rows = '';
		var totalItems = 0;
		var gross = 0;
		(sale.items || []).forEach(function (it, i) {
			var qty = parseFloat(it.qty) || 0;
			var price = parseFloat(it.price) || 0;
			totalItems += qty;
			gross += qty * price;
			rows += '<tr>'
				+ '<td class="c">' + (i + 1) + '</td>'
				+ '<td class="l brk">' + esc(it.name || it.pcode) + '</td>'
				+ '<td class="c">' + qtyLabel(qty) + '</td>'
				+ '<td class="c">' + num0(price) + '</td>'
				+ '<td class="r b">' + num0(qty * price) + '</td>'
				+ '</tr>';
		});

		var payName = '';
		(b.payment_methods || []).forEach(function (pm) {
			if (String(pm.id) === String(sale.payment_method)) { payName = pm.name; }
		});

		var discount = parseFloat(sale.discount_amt) || 0;
		var change = parseFloat(sale.returned_change) || 0;

		return '<!doctype html><html><head><meta charset="utf-8" />'
			+ '<meta name="viewport" content="width=device-width, initial-scale=1" />'
			+ '<title>Sale Ref : ' + esc(sale.offline_ref || '') + '</title>'
			+ '<style>'
			+ 'html,body{margin:0;padding:0;background:#f3f4f6;color:#111827;'
			+ 'font-family:ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,"Helvetica Neue",Arial,sans-serif;'
			+ 'font-size:16px;font-weight:700;line-height:1.5;}'
			+ '#receipt{position:relative;width:80mm;max-width:100%;margin:16px auto;box-sizing:border-box;'
			+ 'background:#fff;border:1px solid #e5e7eb;border-radius:16px;padding:16px;'
			+ 'box-shadow:0 10px 15px -3px rgba(0,0,0,.1);overflow:hidden;}'
			// 80 mm thermal paper prints lighter than the screen: the whole slip is
			// 900 weight in pure black, plus a hair of text-stroke, so the dots land
			// solid instead of dithering away to grey.
			+ '#receipt,#receipt *{font-weight:900;color:#000;}'
			+ '#receipt{-webkit-text-stroke:0.35px #000;-webkit-print-color-adjust:exact;print-color-adjust:exact;}'
			+ '.hdr{border:1px solid #000;}'
			+ '.hdr-row{display:flex;align-items:center;justify-content:center;gap:8px;'
			+ 'border-bottom:1px solid #000;padding:8px;}'
			+ '.hdr-row h2{padding:0 4px;}'
			+ '#receipt h2{margin:0;text-align:center;font-size:18px;font-weight:900;line-height:1.2;}'
			+ '.hdr-info{padding:4px 8px;font-size:10px;line-height:1.375;}'
			+ '.c{text-align:center;}.l{text-align:left;}.r{text-align:right;}.b{font-weight:900;}'
			+ 'table{width:100%;border-collapse:collapse;table-layout:fixed;}'
			+ '.items{border:1px solid #000;font-size:10px;}'
			+ '.items th,.items td{border:1px solid #000;padding:4px;word-break:break-word;}'
			+ '.items thead tr{text-transform:uppercase;}'
			+ '.brk{overflow-wrap:anywhere;white-space:normal;}'
			+ '.tot{border-left:1px solid #000;border-right:1px solid #000;'
			+ 'border-bottom:1px solid #000;font-size:10px;}'
			+ '.tot td{padding:4px;}'
			+ '.br{border-right:1px solid #000;}.bt{border-top:1px solid #000;}'
			+ '.note{margin-top:8px;border:1px dashed #000;border-radius:8px;'
			+ 'padding:8px;font-size:10px;text-align:center;}'
			+ '.ftr{border-top:1px solid #000;padding:4px 8px;text-align:center;font-size:10px;}'
			+ '@media print{'
			+ '@page{size:80mm auto;margin:0;}'
			+ 'html,body{width:80mm;margin:0 !important;padding:0 !important;background:#fff !important;}'
			+ 'body *{visibility:hidden;}'
			+ '#receipt,#receipt *{visibility:visible;}'
			+ '#receipt{position:absolute;left:0;top:0;margin:0;width:80mm;border:0 !important;'
			+ 'border-radius:0 !important;box-shadow:none !important;padding:4mm !important;'
			+ 'font-size:10px;font-weight:900;text-transform:uppercase;}'
			+ '.hdr{border-bottom:0;}'
			+ '.note{display:none !important;}'
			+ '}'
			+ '</style></head><body><div id="receipt">'
			+ '<div class="hdr">'
			+ '<div class="hdr-row">'
			+ '<h2>' + esc(outlet.name || b.site_name || '') + '</h2></div>'
			+ '<div class="hdr-info">'
			+ '<div class="c">' + esc(outlet.address || '') + '</div>'
			+ '<div class="c">' + esc(outlet.contact || '') + '</div>'
			+ '<div class="l">Sale Ref : ' + esc(sale.offline_ref || '') + '</div>'
			+ '<div class="l">Date : ' + esc(fmtDisplay(created)) + '</div>'
			+ '<div class="l">Customer Name : ' + esc(sale.customer_name || sale.walk_in_name || '') + '</div>'
			+ '<div class="l">Mobile : ' + esc(customerMobile(sale.customer_id) || '-') + '</div>'
			+ '<div class="l">Sales Person : ' + esc(sale.cashier_name || '') + '</div>'
			+ '</div></div>'
			+ '<div class="note"><b>NOT SYNCED — OFFLINE RECEIPT</b><br />'
			+ 'This sale is not yet on the server. It will upload automatically.</div>'
			+ '<table class="items">'
			+ '<colgroup><col style="width:8%" /><col style="width:44%" /><col style="width:12%" />'
			+ '<col style="width:18%" /><col style="width:18%" /></colgroup>'
			+ '<thead><tr><th class="c">#</th>'
			+ '<th class="l">Products</th><th class="c">Qty</th>'
			+ '<th class="c">Per Item</th><th class="r">Total</th></tr></thead>'
			+ '<tbody>' + rows + '</tbody></table>'
			+ '<table class="tot"><tbody>'
			+ '<tr><td class="l">Total Items</td><td class="br r b">' + qtyLabel(totalItems) + '</td>'
			+ '<td class="l">Total</td><td class="r b">' + money(gross) + '</td></tr>'
			+ (discount > 0
				? '<tr><td class="l"></td><td class="br"></td><td class="l">Discount</td>'
					+ '<td class="r b">-' + money(discount) + '</td></tr>'
				: '')
			+ '<tr><td class="l">&nbsp;</td><td class="br">&nbsp;</td><td class="l">Sub Total</td>'
			+ '<td class="r b">' + money(sale.subtotal) + '</td></tr>'
			+ '<tr><td class="l">&nbsp;</td><td class="br">&nbsp;</td><td class="l">Tax</td>'
			+ '<td class="r b">' + money(sale.tax_amt) + '</td></tr>'
			+ '<tr><td colspan="2" class="bt l b">Grand Total</td>'
			+ '<td colspan="2" class="bt r b">' + money(sale.grandtotal) + '</td></tr>'
			+ '<tr><td colspan="2" class="l b">Paid Amount</td>'
			+ '<td colspan="2" class="r b">' + money(sale.paid_total) + '</td></tr>'
			+ (change > 0
				? '<tr><td colspan="2" class="l b">Return Change</td>'
					+ '<td colspan="2" class="r b">' + money(change) + '</td></tr>'
				: '')
			+ (payName
				? '<tr><td colspan="3" class="bt l b">Paid By : ' + esc(payName) + '</td>'
					+ '<td class="bt r b">' + money(sale.paid_total) + '</td></tr>'
				: '')
			+ '</tbody></table>'
			+ '<div class="ftr">' + esc(outlet.receipt_footer || '') + '</div>'
			+ '<div class="ftr"><img src="' + base() + 'assets/img/logo/favicon.svg" width="12" height="12" alt="" '
			+ 'style="display:inline-block;vertical-align:-1px;margin-right:3px;" />'
			+ esc(b.brand || 'Salepoint') + '.ng | 08066620283</div>'
			+ '</div></body></html>';
	}

	/** Print through a hidden iframe — pop-ups are blocked more often (§7.3). */
	function printHtml(html) {
		var frame = document.createElement('iframe');
		frame.setAttribute('aria-hidden', 'true');
		frame.style.position = 'fixed';
		frame.style.right = '0';
		frame.style.bottom = '0';
		frame.style.width = '0';
		frame.style.height = '0';
		frame.style.border = '0';
		document.body.appendChild(frame);

		var doc = frame.contentWindow.document;
		doc.open();
		doc.write(html);
		doc.close();

		var printed = false;
		var done = function () {
			if (printed) { return; }
			printed = true;
			try {
				frame.contentWindow.focus();
				frame.contentWindow.print();
			} catch (e) { /* the cashier can still use the on-screen copy */ }
			setTimeout(function () {
				if (frame.parentNode) { frame.parentNode.removeChild(frame); }
			}, 60000);
		};

		if (frame.contentWindow.document.readyState === 'complete') {
			setTimeout(done, 120);
		} else {
			frame.onload = function () { setTimeout(done, 120); };
			// The receipt carries the shop logo. If that request stalls the load
			// event the till would print nothing at all, so print regardless.
			setTimeout(done, 2000);
		}
	}

	/* ------------------------------------------------------------------ *
	 * Cache lookups for the POS screen
	 * ------------------------------------------------------------------ */
	function findProduct(code) {
		var list = (state.bootstrap && state.bootstrap.products) ? state.bootstrap.products : [];
		var want = String(code || '').toLowerCase();
		for (var i = 0; i < list.length; i++) {
			if (String(list[i].code).toLowerCase() === want) { return list[i]; }
		}
		return null;
	}

	function customerName(id) {
		var list = (state.bootstrap && state.bootstrap.customers) ? state.bootstrap.customers : [];
		for (var i = 0; i < list.length; i++) {
			if (String(list[i].cust_id) === String(id)) { return list[i].cust_name; }
		}
		return '';
	}

	function customerMobile(id) {
		var list = (state.bootstrap && state.bootstrap.customers) ? state.bootstrap.customers : [];
		for (var i = 0; i < list.length; i++) {
			if (String(list[i].cust_id) === String(id)) { return list[i].cust_mobile || ''; }
		}
		return '';
	}

	/* ------------------------------------------------------------------ *
	 * Build the queued payload from the on-screen cart
	 * ------------------------------------------------------------------ */
	/**
	 * @param {object} ctx  everything the Alpine component knows
	 * @return {object} the record we store in the queue AND send to the server
	 */
	function buildSale(ctx) {
		var now = new Date();
		var items = (ctx.items || []).map(function (it) {
			return {
				pcode: String(it.pcode),
				name: String(it.name || ''),
				price: parseFloat(it.price) || 0,
				qty: parseFloat(it.qty) || 0
			};
		});

		var paid = 0;
		if (String(ctx.paidBy) === '7') {
			// Gift card: redeemed value counts as paid (§7.2 blocks it offline
			// anyway, but the maths must still be right if it slips through).
			paid = parseFloat(ctx.paid) || 0;
		} else {
			paid = (parseFloat(ctx.paid) || 0)
				+ (parseFloat(ctx.transferPaid) || 0)
				+ (parseFloat(ctx.transferPaidBank) || 0)
				+ (parseFloat(ctx.depositUsed) || 0);
		}
		paid = Math.round(paid * 100) / 100;

		var grand = Math.round((parseFloat(ctx.grandTotal) || 0) * 100) / 100;
		var disc = Math.round((parseFloat(ctx.discountAmt) || 0) * 100) / 100;
		var gross = Math.round((parseFloat(ctx.grossTotal) || 0) * 100) / 100;

		return {
				offline_ref: makeRef(ctx.outlet, deviceToken()),
			// Idempotency of THIS cart: re-sent unchanged when the cashier retries
			// after "server unreachable" (orders.client_ref, db_upgrade_039).
			client_ref: ctx.clientRef || '',
			// Which installation this sale belongs to, and from which origin it was
			// sold. The server refuses a queue whose install_id is not its own.
			install_id: state.installId || '',
			origin: (window.location && window.location.origin) ? window.location.origin : '',
			created_datetime: fmtDateTime(now),
			outlet_id: parseInt(ctx.outlet, 10) || 0,
			customer_id: ctx.customerId || '',
			customer_name: ctx.customerId ? customerName(ctx.customerId) : (ctx.walkInName || ''),
			walk_in_name: ctx.walkInName || '',
			cashier_name: (state.bootstrap && state.bootstrap.cashier) ? state.bootstrap.cashier.name : '',
			payment_method: String(ctx.paidBy || ''),
			cheque_number: ctx.cheque || '',
			card_number: ctx.addiCardNumb || '',
			gift_card: ctx.cardNumb || '',
			items: items,
			total_items: items.reduce(function (s, it) { return s + it.qty; }, 0),
			gross_total: gross,
			// orders.subtotal holds the AFTER-discount figure, matching what the
			// online form posts as subTotal. Keep the two identical.
			subtotal: Math.round((parseFloat(ctx.subtotal) || 0) * 100) / 100,
			discount_total: ctx.discountRaw || '0',
			discount_amt: disc,
			tax: parseFloat(ctx.taxPercent) || 0,
			tax_amt: Math.round((parseFloat(ctx.taxAmt) || 0) * 100) / 100,
			grandtotal: grand,
			paid: parseFloat(ctx.paid) || 0,
			transfer_paid: parseFloat(ctx.transferPaid) || 0,
			transfer_paid_bank: parseFloat(ctx.transferPaidBank) || 0,
			deposit_used: parseFloat(ctx.depositUsed) || 0,
			paid_total: paid,
			returned_change: Math.round((parseFloat(ctx.returnedChange) || 0) * 100) / 100
		};
	}

	/* ------------------------------------------------------------------ *
	 * Public API
	 * ------------------------------------------------------------------ */
	var PosOffline = {
		state: snapshot,
		on: on,
		isEnabled: function () { return state.enabled; },
		isOffline: function () { return state.status === 'offline'; },

		/**
		 * Turn a submitSale() rejection into something the cashier can act on.
		 * Every failure used to produce the same vague "please try again", which
		 * threw away the only clue about what the server actually said.
		 */
			errorText: function (err) {
			if (!err) { return 'Could not save the sale. Please try again.'; }
			if (err.networkUnreachable) {
				return 'The server could not be reached, so the sale was NOT saved. Do not release the goods — press Payment again.';
			}
			if (err.unauth) {
				return 'Your session has ended, so the sale was NOT saved. Please sign in again.';
			}
			if (err.server || err.httpStatus) {
				var why = err.body || err.message || '';
				var code = (err.httpStatus && err.httpStatus !== 200) ? (' (HTTP ' + err.httpStatus + ')') : '';
				return 'The server did not accept the sale, so it was NOT saved.' + code + (why ? ' ' + why : '');
			}
			return 'Could not save the sale. Please try again.';
		},

		/**
		 * Tell the engine a request just failed, so the NEXT tap takes the cache
		 * fast path instead of waiting on another DNS/TCP timeout.
		 * Called by the POS whenever a lookup rejects.
		 */
		markOffline: function () {
			if (state.status !== 'offline') { setStatus('offline'); }
		},
		deviceUuid: function () { return state.deviceUuid; },
		deviceToken: deviceToken,
		bootstrap: bootstrap,
		syncNow: syncNow,
		ping: ping,
		queueSale: queueSale,
		requestBackgroundFlush: requestBackgroundFlush,
		storeCsrfToken: storeCsrfToken,
		allQueued: allQueued,
		dropFromQueue: dropFromQueue,
		counts: refreshCounts,
		findProduct: findProduct,
		customers: function () { return (state.bootstrap && state.bootstrap.customers) || []; },
		products: function () { return (state.bootstrap && state.bootstrap.products) || []; },
		buildSale: buildSale,
		receiptHtml: receiptHtml,
		printHtml: printHtml,
		money: money,
		qtyLabel: qtyLabel,
		esc: esc,
		config: function () { return state.bootstrap; },

		/**
		 * Handle the Payment submit.
		 *
		 * Online  -> POST the real form; on any network failure the sale is
		 *            queued instead of lost (fail-over on write).
		 * Offline -> the POST is still attempted whenever the browser has a
		 *            network; only a line proven dead moments ago queues at once.
		 *
		 * @return Promise<{offline:boolean, order_id:number|null, ref:string}>
		 */
		submitSale: function (form, ctx) {
			var sale = buildSale(ctx);

			/*
			 * navigator.onLine is deliberately NOT consulted here any more (§ RC4).
			 *
			 * It is false whenever the machine has no network LINK - which includes a
			 * local host where the server sits in the same box, and a LAN till whose
			 * server is one hop away with no internet on the WAN. Short-circuiting on
			 * it queued every sale on those installs even though the server was
			 * perfectly reachable. Only a request that actually fails to leave the
			 * browser (see isNetworkFailure) may be treated as offline.
			 */

			/*
			 * Otherwise the sale is ALWAYS attempted against the server, even when the
			 * engine believes the till is offline.
			 *
			 * It used to short-circuit on `state.status === 'offline'`, so ONE bad
			 * probe — the short start-up ping on a slow host, a heartbeat that lost a
			 * race, a flag nothing ever refreshed — queued EVERY later sale even with
			 * a perfectly good connection. That is the "online POS still saves
			 * offline" report, and it showed up on live/HTTPS because the service
			 * worker is only installed there.
			 *
			 * The status is a hint about the LAST request, not a fact about THIS one,
			 * so it may only decide how long we wait:
			 *   • line proven dead moments ago -> queue at once (no waiting)
			 *   • a stale 'offline' flag       -> try, with a short deadline
			 *   • believed online              -> try, with the normal deadline
			 */
			var believedOffline = (state.status === 'offline');
			var provenDead = believedOffline && (Date.now() - state.lastFailureAt) < 30000;

			if (provenDead) {
				// The line is proven dead. Hold the sale ONLY where this deployment
				// is allowed to (db_upgrade_039); otherwise say it plainly.
				if (!state.queueSales) {
					throw unreachableError();
				}

				return queueSale(sale).then(function (ref) {
					return { offline: true, order_id: null, ref: ref, sale: sale };
				});
			}

			// sendBeacon-free, with a hard timeout so a stalled connection cannot
			// freeze the till.
			var body = new FormData(form);

			// Idempotency of a retried cart (db_upgrade_039): the server answers
			// with the existing order if this exact cart already landed.
			if (sale.client_ref) { body.set('client_ref', sale.client_ref); }
			var ctrl = ('AbortController' in window) ? new AbortController() : null;
			var timer = null;

			if (ctrl) {
				timer = setTimeout(function () { ctrl.abort(); }, believedOffline ? 8000 : 20000);
			}

			return fetch(form.action, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'X-Requested-With': 'XMLHttpRequest' },
				body: body,
				signal: ctrl ? ctrl.signal : undefined
			}).then(function (res) {
				if (timer) { clearTimeout(timer); }
				return readJson(res);
			}).then(function (json) {
				if (json && json.success && json.data && json.data.order_id) {
					// A sale just went through, so the line is up whatever the last
					// probe said. Clearing this stops a stale 'offline' flag from
					// queueing the next sale.
					setStatus('online', '');
					return { offline: false, order_id: json.data.order_id, ref: null, redirect: json.redirect };
				}

				// The server ANSWERED and refused the sale (validation, stock, a PHP
				// error, an expired session...). Queueing it as an "offline" sale
				// would post it a SECOND time on the next sync AND hide the reason.
				var refused = new Error((json && json.message) ? json.message : 'The server did not accept the sale.');
				refused.server = true;
				refused.body = (json && json.message) ? json.message : '';
				throw refused;
			})['catch'](function (err) {
				if (timer) { clearTimeout(timer); }

				// Only a request that never reached the server may be queued.
				if (!isNetworkFailure(err)) { throw err; }

				// A local/LAN server never holds a sale: the request failing means the
				// SERVER is down, so answer honestly and keep the cart on screen. The
				// status stays out of 'offline' on purpose — this till is NOT in
				// offline mode, there is simply nothing to save to.
				if (!state.queueSales) {
					throw unreachableError();
				}

				setStatus('offline');

				// Could not reach the server -> keep the sale.
				return queueSale(sale).then(function (ref) {
					return { offline: true, order_id: null, ref: ref, sale: sale, queuedAfterFailure: true };
				});
			});
		},

		/**
		 * Is this sale allowed while offline? (§7.1)
		 * Credit, partial payment and deposit are refused — the balance cannot
		 * be verified without a network.
		 */
		checkOfflinePayment: function (ctx) {
			// This deployment never holds a sale, so there is nothing to verify
			// against a cached balance: the server decides, as it always did.
			if (!state.queueSales) { return null; }

			// Only a CONFIRMED offline state blocks credit. navigator.onLine is not
			// trusted: on a local/LAN install it can be false while the server is
			// reachable, and refusing a legitimate credit sale there would be wrong.
			if (state.status !== 'offline') {
				return null; // online: unchanged behaviour
			}

			var grand = parseFloat(ctx.grandTotal) || 0;
			var paid = (parseFloat(ctx.paid) || 0)
				+ (parseFloat(ctx.transferPaid) || 0)
				+ (parseFloat(ctx.transferPaidBank) || 0)
				+ (parseFloat(ctx.depositUsed) || 0);

			if (String(ctx.paidBy) === '7') {
				paid = parseFloat(ctx.paid) || 0; // gift card
			}

			if ((parseFloat(ctx.depositUsed) || 0) > 0) {
				return { reason: 'deposit', amount: grand - paid };
			}
			if (paid + 0.01 < grand) {
				return { reason: 'credit', amount: grand - paid };
			}
			if (String(ctx.paidBy) === '7') {
				return { reason: 'gift_card', amount: grand - paid };
			}
			return null;
		},

		/** Start the heartbeat + the periodic sync + the wake-up listeners. */
		start: function () {
			// navigator.onLine is NOT used to seed the status: it is false on a local
			// host (server in the same box) and on a LAN with no internet, where the
			// server is still reachable. The startup ping / bootstrap below decide,
			// and they only mark the till offline on a request that never arrived.

			// No POS on this page (e.g. the outlet chooser): nothing to cache and
			// nothing to sync, so stay completely dormant.
			if (!outletId()) {
				state.enabled = false;
				emit('unavailable', { reason: 'no-outlet' });
				return Promise.resolve(snapshot());
			}

			return loadIdentity().then(function () {
				return refreshCounts();
			}).then(function () {
				// A cheap probe with a SHORT deadline, before the (larger) bootstrap
				// payload, so an outage is known before the cashier's first tap.
				// NOT too short though: on a slow host behind TLS the handshake plus
				// the device write can easily pass 3s, and timing out here used to
				// mark the till offline for the rest of the session.
				return ping(true, 6000);
			}).then(function () {
				return bootstrap(true);
			}).then(function () {
				// A heartbeat only exists to report (and later drain) a queue. With
				// queueing switched off and nothing held, stay silent.
				setInterval(function () {
					if (!state.queueSales && state.pending === 0) { return; }
					ping();
				}, 60000);

				setInterval(function () {
					if (state.pending > 0) { syncNow(); return; }
					// While we believe we are offline, keep probing. A device with a
					// working interface but no DNS keeps navigator.onLine === true,
					// so the 'online' event never fires and nothing else would retry.
					if (state.status === 'offline') { ping(true); }
				}, 20000);

				window.addEventListener('online', function () {
					storeCsrfToken();
					requestBackgroundFlush();
					// navigator.onLine lies on captive portals, so verify first.
					ping(true).then(function () {
						return syncNow();
					});
				});

				window.addEventListener('offline', function () {
					// The OS says the link is down, but the server may still be reachable
					// (a local host, or a LAN with no internet). Verify with a real round
					// trip instead of trusting the flag; a genuine failure marks us offline.
					ping(true);
				});

				document.addEventListener('visibilitychange', function () {
					if (!document.hidden) {
						ping();
						storeCsrfToken();

				if (state.pending > 0) {
					requestBackgroundFlush();
					syncNow();
				}
					}
				});

				if (state.pending > 0) { syncNow(); }

				emit('ready', snapshot());
				return snapshot();
			})['catch'](function (err) {
				// IndexedDB unavailable (private window / old browser). Stay
				// online-only rather than pretending to be safe (§11).
				state.enabled = false;
				state.lastError = 'Offline storage is unavailable in this browser window.';
				emit('unavailable', { reason: String(err && err.message) });
				return snapshot();
			});
		}
	};

	window.PosOffline = PosOffline;
})(window, document);
