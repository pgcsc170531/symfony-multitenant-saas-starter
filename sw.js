/*
 * KYA-HI POS — service worker
 * ============================================================================
 * Deliberately NARROW. Its only job is to make the POS screen open while the
 * internet is down, and to serve the POS assets instantly.
 *
 * Rules:
 *   • Only same-origin GET requests are ever cached.
 *   • Only these paths are cached: the POS page and static assets.
 *     Every other page of the application is untouched — if this worker is
 *     removed tomorrow, the rest of the system must behave exactly as before.
 *   • JSON endpoints (product lookup, bootstrap, sync, heartbeat) are NEVER
 *     cached. Stale stock would be worse than no stock. The offline catalogue
 *     comes from IndexedDB instead (see assets/js/pos-offline.js).
 *   • Network-first for pages, so a deploy is picked up on the next refresh.
 *
 * Bump CACHE when you ship changes to the POS shell.
 * ============================================================================
 */
var CACHE = 'kyahi-pos-v20';

/* v12: a hold no longer posts the sale form - a disabled submit button dropped
 * its own name from the POST, so the hold arrived as an unpaid (debit) sale;
 * it now posts an explicit JSON hold request. Quantities may be fractional
 * (1/2, 1/4) and print as shop fractions, and the printed slips carry their
 * own titles (PAYMENT RECEIPT / ORDER BILL).
 * v11: one card per product. The outlet's stock view can return the same code
 * more than once (two inventory rows for it), and a duplicated x-for key made
 * Alpine re-use the wrong card - on the live data the product search showed
 * cards that did not match what was typed. The list is de-duplicated server
 * side and in the page now.
 * v10: the POS shell carries the shop's whole product list, not only this
 * outlet's stock rows, so the product search finds a product that has no stock
 * row here (it shows Qty 0 instead of "no matching records").
 * v9: the POS page no longer waits for a dead server. A navigation is served
 * from the cache after SHELL_DEADLINE_MS instead of standing still for the
 * TCP/DNS timeout (~20s+) while the cached shell was already there.
 * v8: the offline receipt now mirrors print_invoice.php, and its "NOT SYNCED"
 * note is screen-only (hidden on the printed paper).
 * v7: the POS price-adjust buttons became two fields (− amount / + amount).
 * v6: the application icons were redrawn (the Salepoint S). Bumping the name is
 * what stops an offline device serving the OLD icon out of the v5 cache - the
 * file paths did not change, so a content refresh is not enough on its own. */

/* How long a POS navigation may wait for the live page before the cached shell
 * answers. Long enough for any real LAN/local round trip, short enough that a
 * switched-off server or a black-holed route never keeps the till on a blank
 * tab. The request is NOT cancelled - it keeps running so an alive-but-slow
 * server still refreshes the cache for the next load. */
var SHELL_DEADLINE_MS = 3500;

function afterDeadline(ms) {
	return new Promise(function (resolve) { setTimeout(function () { resolve(null); }, ms); });
}

/* The POS assets. Kept small on purpose.
 * NOTE: './pos' is deliberately NOT precached. If the worker installs while the
 * cashier is signed out, that request would follow the redirect to the login
 * page and cache it under the POS url. The POS html is cached instead by the
 * runtime handler the first time an authenticated cashier actually opens it. */
var PRECACHE = [
	'./assets/css/tailwind.build.css',
	'./assets/js/alpine.min.js',
	'./assets/js/kyahi.js',
	'./assets/js/pos-offline.js',
	'./assets/img/logo/icon-192.png',
	'./assets/img/logo/icon-512.png'
];

/* Anything matching this must never be served from the cache. */
var NEVER_CACHE = [
	'/pos/ping',
	'/pos/device_ping',
	'/pos/offline_bootstrap',
	'/pos/offline_sync',
	'/pos/insertSale',
	'/pos/getProductDetail',
	'/pos/loadCustomer',
	'/pos/loadGiftCardValue',
	'/pos/loadTodaySales',
	'/pos/getopenedBill',
	'/pos/addNewCustomer',
	'/pos/edit_sale',
	'/pos/updateSale',
	'/pos/updateOwnerOutlet',
	/* The client's uploaded business logo keeps the same file name forever, so
	 * a stale-while-revalidate copy would keep showing the OLD artwork on the
	 * till after it is changed in Settings. Never serve it from the cache. */
	'/assets/img/logo/logo.'
];

function isNeverCache(url) {
	for (var i = 0; i < NEVER_CACHE.length; i++) {
		if (url.indexOf(NEVER_CACHE[i]) !== -1) { return true; }
	}
	return false;
}

/* Which HTML pages may be cached. Only the POS shell. */
function isPosPage(pathname) {
	if (/\/pos\/?$/.test(pathname)) { return true; }
	if (/\/pos\/offline_queue\/?$/.test(pathname)) { return true; }
	return false;
}

function isAsset(pathname) {
	/* manifest.json lives at the app root, not under /assets/, but the browser
	 * asks for it on every POS load. Cached like an asset so an offline load
	 * does not sit on that request either. */
	return /\/assets\//.test(pathname)
		|| /\/manifest\.json$/.test(pathname)
		|| /\.(css|js|png|jpg|jpeg|gif|svg|webp|woff2?|ttf|eot|ico)$/i.test(pathname);
}

/* ============================================================================
 * Background flush of the offline queue
 * ============================================================================
 * The queue is flushed by the POS PAGE today. That is the defect: a cashier who
 * closes the tab (or walks away and the tablet sleeps) leaves the sales sitting in
 * IndexedDB until somebody opens the POS on that device again, so the day report is
 * short and nobody knows.
 *
 * This worker reads the SAME IndexedDB queue (`kyahi_pos` -> `queue`) and posts the
 * SAME payload to the SAME endpoint (`pos/offline_sync`) that `pos-offline.js` uses.
 * It is not a second sync implementation: it is the same contract, run by a process
 * that survives the page.
 *
 * Rules carried over from the engine and NOT relaxed here:
 *   • a sale is removed ONLY after the server says "imported" or "duplicate";
 *   • anything else stays queued and the browser is told to retry later;
 *   • a queue belonging to another installation is left alone.
 * ========================================================================== */

var OFFLINE_DB = 'kyahi_pos';
var OFFLINE_BATCH = 50;

function offlineDb() {
	return new Promise(function (resolve, reject) {
		var req = indexedDB.open(OFFLINE_DB);
		req.onsuccess = function () { resolve(req.result); };
		req.onerror = function () { reject(req.error); };
	});
}

function offlineRead(db, store, key) {
	return new Promise(function (resolve, reject) {
		var tx = db.transaction(store, 'readonly');
		var req = key === undefined ? tx.objectStore(store).getAll() : tx.objectStore(store).get(key);
		req.onsuccess = function () { resolve(req.result); };
		req.onerror = function () { reject(req.error); };
	});
}

function offlineDelete(db, store, key) {
	return new Promise(function (resolve, reject) {
		var tx = db.transaction(store, 'readwrite');
		tx.objectStore(store).delete(key);
		tx.oncomplete = function () { resolve(); };
		tx.onerror = function () { reject(tx.error); };
	});
}

function offlinePut(db, store, value) {
	return new Promise(function (resolve, reject) {
		var tx = db.transaction(store, 'readwrite');
		tx.objectStore(store).put(value);
		tx.oncomplete = function () { resolve(); };
		tx.onerror = function () { reject(tx.error); };
	});
}

function offlineBase() {
	return self.registration.scope;
}

function pad(n) { return (n < 10 ? '0' : '') + n; }

function offlineNow() {
	var d = new Date();
	return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate())
		+ ' ' + pad(d.getHours()) + ':' + pad(d.getMinutes()) + ':' + pad(d.getSeconds());
}

/**
 * Flush what is queued. Resolves with a summary; THROWS when work remains, which is
 * how Background Sync is told to try again when the network comes back.
 */
function flushOfflineQueue() {
	var db = null;

	return offlineDb().then(function (opened) {
		db = opened;

		return Promise.all([
			offlineRead(db, 'meta', 'device_uuid'),
			offlineRead(db, 'meta', 'device_label'),
			offlineRead(db, 'meta', 'install_id'),
			offlineRead(db, 'meta', 'csrf'),
			offlineRead(db, 'queue')
		]);
	}).then(function (r) {
		// A browser that has never opened the POS has no database at all.
		if (!r) { return { flushed: 0, remaining: 0 }; }

		var meta = function (row) { return (row && row.v) ? String(row.v) : ''; };
		var deviceUuid = meta(r[0]);
		var deviceLabel = meta(r[1]);
		var installId = meta(r[2]);
		var token = meta(r[3]);
		var queue = r[4] || [];

		if (!queue.length) { return { flushed: 0, remaining: 0 }; }
		if (!deviceUuid || !token) {
			// No identity or no CSRF token: a page has to run once. Do not drop
			// anything, and do not pretend it worked.
			return { flushed: 0, remaining: queue.length, reason: 'needs_page' };
		}

		queue.sort(function (a, b) {
			return String(a.created_datetime).localeCompare(String(b.created_datetime));
		});

		var batch = queue.slice(0, OFFLINE_BATCH);

		return fetch(offlineBase() + 'pos/offline_sync', {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
			// `csrf_token` travels in the body: CodeIgniter's check reads $_POST, and
			// application/hooks/JsonBody.php mirrors a JSON body into it.
			body: JSON.stringify({
				csrf_token: token,
				install_id: installId,
				device_uuid: deviceUuid,
				device_label: deviceLabel,
				device_time: offlineNow(),
				sales: batch
			})
		}).then(function (res) {
			return res.json().then(function (json) { return { status: res.status, json: json }; });
		}).then(function (out) {
			var json = out.json || {};
			var data = json.data || {};

			// A queue built against another database: leave every receipt alone.
			if (json.success === false && data.foreign_install) {
				return { flushed: 0, remaining: queue.length, reason: 'foreign_install' };
			}

			if (out.status === 403) {
				return { flushed: 0, remaining: queue.length, reason: 'stale_token' };
			}

			var results = data.results || [];
			var deletions = [];

			results.forEach(function (r) {
				if (r && (r.status === 'imported' || r.status === 'duplicate')) {
					deletions.push(offlineDelete(db, 'queue', r.ref));
				}
			});

			return Promise.all(deletions).then(function () {
				return offlinePut(db, 'meta', { k: 'last_sync', v: offlineNow() });
			}).then(function () {
				var remaining = queue.length - deletions.length;

				if (remaining > 0) {
					var err = new Error('offline queue still has ' + remaining + ' sale(s)');
					err.remaining = remaining;
					throw err;
				}

				return { flushed: deletions.length, remaining: 0 };
			});
		});
	})['catch'](function (e) {
		if (e && typeof e.remaining === 'number') { throw e; }

		// A network failure must reach the caller so the browser retries later.
		throw new Error('offline flush failed: ' + (e && e.message ? e.message : e));
	})['finally'](function () {
		if (db) { db.close(); }
	});
}

self.addEventListener('sync', function (event) {
	if (event.tag !== 'pos-flush') { return; }

	event.waitUntil(flushOfflineQueue());
});

/* The page can also ask for a flush (browsers without Background Sync, and the
 * verification harness). Same function, same rules. */
self.addEventListener('message', function (event) {
	var data = event.data || {};

	if (data.type !== 'pos-flush') { return; }

	event.waitUntil(
		flushOfflineQueue().then(function (summary) {
			if (event.source && event.source.postMessage) {
				event.source.postMessage({ type: 'pos-flush-done', summary: summary });
			}
		})['catch'](function (e) {
			if (event.source && event.source.postMessage) {
				event.source.postMessage({ type: 'pos-flush-done', error: String(e && e.message ? e.message : e) });
			}
		})
	);
});

self.addEventListener('install', function (event) {
	event.waitUntil(
		caches.open(CACHE).then(function (cache) {
			// addAll() rejects the whole install if ONE url 404s, which would
			// leave the POS with no worker at all — add them one by one.
			return Promise.all(PRECACHE.map(function (url) {
				return cache.add(new Request(url, { credentials: 'same-origin' }))['catch'](function () {
					return null;
				});
			}));
		}).then(function () {
			return self.skipWaiting();
		})
	);
});

self.addEventListener('activate', function (event) {
	event.waitUntil(
		caches.keys().then(function (keys) {
			return Promise.all(keys.map(function (k) {
				if (k !== CACHE) { return caches.delete(k); }
				return null;
			}));
		}).then(function () {
			return self.clients.claim();
		})
	);
});

self.addEventListener('fetch', function (event) {
	var req = event.request;

	// Never touch a write.
	if (req.method !== 'GET') { return; }

	var url;
	try {
		url = new URL(req.url);
	} catch (e) {
		return;
	}

	if (url.origin !== self.location.origin) { return; }
	if (isNeverCache(url.pathname)) { return; }

	var cacheable = isAsset(url.pathname) || (req.mode === 'navigate' && isPosPage(url.pathname));

	// Not our business — behave exactly like no service worker at all.
	if (!cacheable) { return; }

	// ---- Static assets: stale-while-revalidate ---------------------------
	// The cached copy is served instantly, and a fresh copy is fetched in the
	// background so a changed asset is picked up on the NEXT load.
	//
	// Matching is EXACT first, then "any query string". ignoreSearch on its own
	// was a trap: every asset URL now carries ?v=<filemtime>, so the very first
	// request after such a change matched the older query-less entry, was stored
	// again under the new key, and the older entry kept winning every match.
	// A changed file (csrf.js, kyahi.js) could then stay stale for good — which
	// is how a fixed CSRF script kept 403-ing writes. Exact-first means the new
	// key wins as soon as the background refresh has stored it, and the
	// query-less fallback still serves a precached asset offline.
	if (isAsset(url.pathname)) {
		event.respondWith(
			caches.open(CACHE).then(function (cache) {
				return cache.match(req).then(function (exact) {
					if (exact) {
						// Already fresh for this exact version: refresh quietly.
						fetch(req).then(function (res) {
							if (res && res.ok && res.type === 'basic' && !res.redirected) {
								cache.put(req, res.clone());
							}
						})['catch'](function () {});
						return exact;
					}

					return cache.match(req, { ignoreSearch: true }).then(function (hit) {
						var network = fetch(req).then(function (res) {
							if (res && res.ok && res.type === 'basic' && !res.redirected) {
								cache.put(req, res.clone());
							}
							return res;
						})['catch'](function (err) {
							if (hit) { return hit; }
							throw err;
						});

						return hit || network;
					});
				});
			})
		);
		return;
	}

	// ---- POS pages: quick network try, then the cached shell ---------------
	// Network-first, so a deploy is still picked up - but never at the cost of
	// standing still. A till whose server is switched off waits on the TCP
	// connect (and a dead DNS/router black-holes it) for far longer than anyone
	// will look at a blank tab, while the cached shell was already in hand.
	// Past the deadline the cache answers; the request stays in flight, so a
	// slow-but-alive server still refreshes that cache for the next load.
	event.respondWith(
		caches.open(CACHE).then(function (cache) {
			var live = fetch(req);

			live.then(function (res) {
				// !res.redirected: a logged-out visit bounces to the login page —
				// that must never end up cached under the POS url.
				if (res && res.ok && res.type === 'basic' && !res.redirected) {
					cache.put(req, res.clone());
				}
			})['catch'](function () { /* offline: the cached shell answers */ });

			return Promise.race([
				live.then(function (res) { return res; }, function () { return null; }),
				afterDeadline(SHELL_DEADLINE_MS)
			]).then(function (res) {
				if (res) { return res; }

				return cache.match(req, { ignoreSearch: true }).then(function (hit) {
					if (hit) { return hit; }
					// Nothing cached for this URL yet: fall back to the POS shell
					// (how ./pos/offline_queue behaved before), and only if even
					// that is missing, wait for the network.
					return cache.match('./pos', { ignoreSearch: true }).then(function (shell) {
						return shell || live;
					});
				});
			});
		})
	);
});
