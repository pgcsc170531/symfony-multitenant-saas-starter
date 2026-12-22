/**
 * shop.js — the customer storefront (F6.1).
 *
 * Four small Alpine components, the same four the legacy views carried inline:
 * `portal()` (catalogue + cart + checkout), `shopLogin()` (phone → PIN →
 * request access), `shopOrder()` (payment proof on the order page), the
 * `notifBell()` and the `notifyPrompt()`.
 *
 * Every write goes through `App.request()` so the CSRF token and the JSON
 * envelope are handled the way every other screen handles them.
 *
 * The cart lives in localStorage under the legacy key (`kyahi_shop_cart`) so a
 * shopper who started on a CI3-served page keeps the same cart when the
 * storefront moves.
 */
(function () {
    'use strict';

    const A = window.APP || {};
    const S = A.strings || {};
    const CART_KEY = 'kyahi_shop_cart';
    const ICON = '/assets/img/logo/icon-192.png';

    // The storefront installs as an app: register the worker that scopes /shop
    // (offline shell + notifications drawn in the phone's own bar).
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () {
            navigator.serviceWorker.register('/shop/sw.js', { scope: '/shop' }).catch(function () {
                /* an http:// page cannot host a worker — the shop still works */
            });
        });
    }

    /** Is the shop already opened as an installed app (standalone window)? */
    function isStandalone() {
        return (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches)
            || window.navigator.standalone === true;
    }

    /** iPhone / iPad Safari — the one browser that has no install event. */
    function isIos() {
        return /iPad|iPhone|iPod/.test(navigator.userAgent || '') && !window.MSStream;
    }

    function installDismissed() {
        try {
            const at = Number(localStorage.getItem('kyahi_shop_install_dismissed') || 0);

            return at > 0 && (Date.now() - at) < 7 * 86400000;
        } catch (e) {
            return false;
        }
    }

    /**
     * Draw an order update in the phone's notification bar. The service worker
     * does the drawing (it still works while the tab is in the background); a
     * plain Notification is the fallback where no worker is registered.
     */
    function notify(title, body, url, tag) {
        if (!('Notification' in window) || Notification.permission !== 'granted') {
            return;
        }

        const options = {
            body: body || '',
            icon: ICON,
            badge: '/assets/img/logo/favicon.png',
            tag: tag || 'sp-shop',
            renotify: true,
            data: { url: url || '/shop' }
        };

        const fallback = function () {
            try { new Notification(title, options); } catch (e) { /* not allowed here */ }
        };

        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.getRegistration('/shop').then(function (reg) {
                if (reg && reg.showNotification) {
                    reg.showNotification(title, options).catch(fallback);
                    return;
                }

                fallback();
            }).catch(fallback);

            return;
        }

        fallback();
    }

    function text(key, fallback) {
        return (typeof S[key] === 'string' && S[key] !== '') ? S[key] : (fallback || '');
    }

    function money(amount) {
        const value = Number(amount || 0);
        const text = value.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

        return (A.currency || '') + text;
    }

    function csrf() {
        return { 'X-CSRF-Token': A.csrf || '' };
    }

    /** The cart lives in the browser, under the legacy key (see the file header). */
    function readCart() {
        try {
            const raw = JSON.parse(localStorage.getItem(CART_KEY) || '[]');
            return Array.isArray(raw) ? raw : [];
        } catch (e) {
            return [];
        }
    }

    function writeCart(items) {
        try {
            localStorage.setItem(CART_KEY, JSON.stringify(items));
        } catch (e) { /* private mode: the cart simply is not remembered */ }

        // The header badge (and anything else listening) reads it back.
        window.dispatchEvent(new CustomEvent('shop-cart-changed'));
    }

    function cartCountOf(items) {
        return items.reduce(function (n, i) { return n + Number(i.qty || 0); }, 0);
    }

    /** The sentence the server refused with, or nothing — never a raw stack. */
    function errorOf(e) {
        return (e && e.message) ? e.message : '';
    }

    /**
     * "Set your PIN later" — the prompt may never stand between a customer and
     * an order, so it is asked once per browser session and then stays quiet.
     * `pinChangeLater(true)` sets the flag, no argument reads it.
     */
    function pinChangeLater(set) {
        const key = 'sp_shop_pin_later';

        try {
            if (set === true) {
                sessionStorage.setItem(key, '1');
                return true;
            }

            return sessionStorage.getItem(key) === '1';
        } catch (e) {
            return false;
        }
    }

    document.addEventListener('alpine:init', function () {

        /* --------------------------------------------------------- cart badge */

        // The header's cart button: how many pieces are in the browser's cart.
        Alpine.data('shopCartBadge', function () {
            return {
                count: 0,

                init() {
                    this.sync();
                    window.addEventListener('shop-cart-changed', () => this.sync());
                    window.addEventListener('storage', () => this.sync());
                },

                sync() {
                    this.count = cartCountOf(readCart());
                }
            };
        });

        /* --------------------------------------------------------- shopProduct */

        // The product page: a quantity stepper that writes the same cart row the
        // grid does, so a product added from its own page shows up everywhere.
        Alpine.data('shopProduct', function (product) {
            return {
                qty: 1,
                added: false,
                error: '',
                max: Number((product && product.stock) || 0),
                priceVisible: !!(A.shop && A.shop.showPrices),

                bump(by) {
                    let next = Number(this.qty || 1) + by;

                    if (next < 1) { next = 1; }
                    if (this.max > 0 && next > this.max) { next = this.max; }

                    this.qty = next;
                },

                clamp() {
                    let next = Math.floor(Number(this.qty || 1));

                    if (next < 1) { next = 1; }
                    if (this.max > 0 && next > this.max) { next = this.max; }

                    this.qty = next;
                },

                add() {
                    if (!product) {
                        return;
                    }

                    const items = readCart();
                    const hit = items.find(function (i) { return Number(i.product_id) === Number(product.id); });

                    if (hit) {
                        hit.qty = Number(hit.qty) + Number(this.qty || 1);
                    } else {
                        items.push({
                            product_id: Number(product.id),
                            name: product.name,
                            price: Number(product.price),
                            code: product.code,
                            qty: Number(this.qty || 1),
                            blocked: false,
                            available: this.max > 0 ? this.max : null
                        });
                    }

                    if (this.max > 0 && hit) {
                        hit.qty = Math.min(Number(hit.qty), this.max);
                    }

                    writeCart(items);
                    this.added = true;
                }
            };
        });

        /* --------------------------------------------------------- installApp */

        // "Install the shop" — the browser's own install prompt, or the iOS
        // Share-sheet instruction where no install event exists.
        Alpine.data('installApp', function () {
            return {
                show: false,
                iosHint: false,

                init() {
                    if (isStandalone() || installDismissed()) {
                        return;
                    }

                    if (window.__spInstallPrompt) {
                        this.show = true;
                    } else if (isIos()) {
                        this.iosHint = true;
                        this.show = true;
                    }

                    window.addEventListener('sp-install-ready', () => {
                        if (!isStandalone() && !installDismissed()) {
                            this.show = true;
                        }
                    });

                    window.addEventListener('appinstalled', () => { this.show = false; });
                },

                async install() {
                    const prompt = window.__spInstallPrompt;

                    if (!prompt) {
                        return;   // iOS: the hint above is the instruction
                    }

                    this.show = false;
                    window.__spInstallPrompt = null;

                    try {
                        prompt.prompt();
                        await prompt.userChoice;
                    } catch (e) { /* the shopper closed it */ }
                },

                dismiss() {
                    this.show = false;

                    try { localStorage.setItem('kyahi_shop_install_dismissed', String(Date.now())); } catch (e) {}
                }
            };
        });

        /* --------------------------------------------------------- shopDeposit */

        // "Pay towards my balance": the shop confirms the money, so this only
        // sends the request and then shows the account page again.
        Alpine.data('shopDeposit', function (init) {
            const data = init || {};

            return {
                amount: Number(data.amount || 0) || null,
                method: 'bank_transfer',
                note: '',
                busy: false,
                error: '',

                async send() {
                    this.busy = true;
                    this.error = '';

                    try {
                        await window.App.request('/shop/deposit', {
                            method: 'POST',
                            headers: csrf(),
                            body: { amount: this.amount, method: this.method, note: this.note }
                        });
                        // App.request followed the redirect back to /shop/account.
                    } catch (e) {
                        this.error = errorOf(e);
                        this.busy = false;
                    }
                }
            };
        });

        /* -------------------------------------------------------- shopOrderLive */

        // The order page asks the server every few seconds, so the track ticks over
        // (payment confirmed → ready → picked up) without the shopper reloading.
        // Deliberately gentle: ~9 s with jitter, nothing at all while the tab is
        // hidden or the order has reached its end, and a slow back-off on errors.
        Alpine.data('shopOrderLive', function (init) {
            const data = init || {};

            return {
                id: Number(data.id || 0),
                number: String(data.order_number || ''),
                fulfillment: String(data.fulfillment || 'pickup'),
                status: String(data.status || ''),
                statusLabel: String(data.status_label || ''),
                statusClass: String(data.status_class || ''),
                paymentStatus: String(data.payment_status || ''),
                paymentLabel: String(data.payment_label || ''),
                paymentClass: String(data.payment_class || ''),
                current: Number(data.track_current || 0),
                labels: Array.isArray(data.labels) ? data.labels : [],
                timer: null,
                misses: 0,

                init() {
                    if (!this.id || this.finished()) {
                        return;   // an ended order never changes again
                    }

                    // Spread the shoppers out so they never all ask on the same tick.
                    this.timer = window.setTimeout(() => this.tick(), 3000 + Math.floor(Math.random() * 2000));
                    document.addEventListener('visibilitychange', () => {
                        if (!document.hidden && !this.finished()) { this.poll(); }
                    });
                },

                /**
                 * Has this order reached its end? A pickup ends when the customer
                 * collects it; a delivery only when it is DELIVERED — the courier
                 * collecting it (`picked_up`) is still on the road, so the page keeps
                 * watching. Cancelled is the end either way.
                 */
                finished() {
                    if (this.status === 'cancelled' || this.status === 'delivered') {
                        return true;
                    }

                    if (this.status === 'picked_up') {
                        return this.fulfillment !== 'delivery';
                    }

                    return false;
                },

                tick() {
                    if (this.finished()) {
                        return;   // picked up / delivered / cancelled — nothing left to watch
                    }

                    if (document.hidden) {
                        this.timer = window.setTimeout(() => this.tick(), 9000);
                        return;
                    }

                    this.poll().then(() => {
                        if (this.finished()) {
                            return;
                        }

                        const wait = this.misses > 0
                            ? Math.min(60000, 8000 * Math.pow(2, Math.min(3, this.misses - 1)))
                            : 8000 + Math.floor(Math.random() * 2000);

                        this.timer = window.setTimeout(() => this.tick(), wait);
                    });
                },

                cancelled() {
                    return this.current === -1;
                },

                stepDone(i) {
                    return i < this.current || this.current >= this.labels.length;
                },

                stepActive(i) {
                    return i === this.current;
                },

                stepDot(i) {
                    return this.stepDone(i)
                        ? 'bg-emerald-500 text-white'
                        : (this.stepActive(i) ? 'bg-accent text-white ring-4 ring-accent-soft' : 'bg-gray-100 text-gray-400');
                },

                stepText(i) {
                    return this.stepDone(i)
                        ? 'font-medium text-emerald-700'
                        : (this.stepActive(i) ? 'font-semibold text-gray-900' : 'text-gray-400');
                },

                async poll() {
                    try {
                        const res = await fetch('/shop/order_state_json?id=' + this.id, {
                            headers: { Accept: 'application/json' },
                            credentials: 'same-origin',
                            cache: 'no-store'
                        });
                        const body = await res.json();
                        const row = body && body.ok && body.data && body.data.orders ? body.data.orders[0] : null;

                        if (!row) {
                            this.misses++;
                            return;
                        }

                        this.misses = 0;

                        const changed = row.status !== this.status || row.payment_status !== this.paymentStatus;

                        this.current = Number(row.track_current);

                        if (!changed) {
                            return;
                        }

                        this.status = row.status;
                        this.statusLabel = row.status_label;
                        this.statusClass = row.status_class;
                        this.paymentStatus = row.payment_status;
                        this.paymentLabel = row.payment_label;
                        this.paymentClass = row.payment_class;

                        if (this.number !== '') {
                            notify(
                                text('shop_order_update', 'Order update') + ' · #' + this.number.slice(-4),
                                this.statusLabel + ' · ' + this.paymentLabel,
                                '/shop/order/' + this.id,
                                'sp-order-' + this.id
                            );
                        }
                    } catch (e) {
                        // offline or signed out — back off, the next tick tries again
                        this.misses++;
                    }
                }
            };
        });

        /* ------------------------------------------------------------- portal */

        Alpine.data('portal', function () {
            return {
                search: '',
                category: 0,
                products: [],
                loadingCatalog: false,
                showImages: !!(A.shop && A.shop.showImages),
                showPrices: !!(A.shop && A.shop.showPrices),
                discount: Number((A.shop && A.shop.discount) || 0),
                currency: A.currency || '',
                tab: 'shop',
                cart: [],
                fulfillment: 'pickup',
                address: '',
                city: '',
                paymentMode: 'cod',
                placing: false,
                blockedModal: false,
                blockedItems: [],
                changePinOpen: !!(A.shop && A.shop.mustChangePin) && pinChangeLater() === false,
                newPin: '',
                newPin2: '',
                error: '',
                // Category rail: arrows when it overflows, a toggle to show them all.
                catsOpen: false,
                catOverflow: false,
                catAtStart: true,
                catAtEnd: false,
                // The cart is a slide-over drawer.
                cartOpen: false,

                init() {
                    try {
                        this.cart = JSON.parse(localStorage.getItem(CART_KEY) || '[]');
                    } catch (e) {
                        this.cart = [];
                    }
                    this.loadCatalog();
                    this.$nextTick(() => this.hookCats());

                    // Another page can deep-link to the cart (/shop#shop-cart).
                    if (window.location.hash === '#shop-cart') {
                        this.cartOpen = true;
                    }
                },

                /** Watch the chip rail so the arrows appear only when they are needed. */
                hookCats() {
                    const rail = this.$refs.catRail;

                    if (!rail) {
                        return;
                    }

                    this.measureCats();
                    rail.addEventListener('scroll', () => this.measureCats(), { passive: true });
                    window.addEventListener('resize', () => this.measureCats());
                    window.addEventListener('orientationchange', () => this.measureCats());
                },

                measureCats() {
                    const rail = this.$refs.catRail;

                    if (!rail) {
                        return;
                    }

                    if (this.catsOpen) {
                        this.catOverflow = true;
                        return;
                    }

                    this.catOverflow = rail.scrollWidth > rail.clientWidth + 4;
                    this.catAtStart = rail.scrollLeft <= 2;
                    this.catAtEnd = rail.scrollLeft + rail.clientWidth >= rail.scrollWidth - 2;
                },

                /** Slide the chip rail one page-ish to the left (-1) or right (1). */
                scrollCats(dir) {
                    const rail = this.$refs.catRail;

                    if (!rail) {
                        return;
                    }

                    const step = Math.max(140, Math.round(rail.clientWidth * 0.7));
                    rail.scrollBy({ left: dir * step, behavior: 'smooth' });
                },

                toggleCats() {
                    this.catsOpen = !this.catsOpen;
                    this.$nextTick(() => this.measureCats());
                },

                /** After a search the grid may be off-screen: bring it into view. */
                revealGrid() {
                    const el = document.getElementById('shop-grid');

                    if (!el) {
                        return;
                    }

                    const top = el.getBoundingClientRect().top;

                    if (top < 80 || top > window.innerHeight - 120) {
                        el.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }
                },

                price(p) {
                    return this.showPrices ? money(p) : text('shop_signin_for_price', 'Sign in to see price');
                },

                /** The most of this product the shop can actually give (0 = unknown). */
                stockFor(id) {
                    const hit = this.products.find(function (p) { return Number(p.id) === Number(id); });
                    return (hit && hit.stock_qty) ? Number(hit.stock_qty) : 0;
                },

                cartCount() {
                    return this.cart.reduce(function (n, i) { return n + Number(i.qty); }, 0);
                },

                scrollToCart() {
                    this.openCart();
                },

                openCart() {
                    this.cartOpen = true;
                },

                closeCart() {
                    this.cartOpen = false;

                    if (window.location.hash === '#shop-cart') {
                        history.replaceState(null, '', window.location.pathname);
                    }
                },

                dismissPin() {
                    pinChangeLater(true);
                    this.changePinOpen = false;
                },

                money(v) {
                    return money(v);
                },

                onlyX(n) {
                    return text('shop_only_x', 'Only {n} available').replace('{n}', String(n));
                },

                blockedLine(b) {
                    return text('shop_blocked_line', 'Requested {r} · Available {a}')
                        .replace('{r}', String(b.requested))
                        .replace('{a}', String(b.available));
                },

                async loadCatalog() {
                    this.loadingCatalog = true;
                    try {
                        const data = await window.App.request('/shop/catalog_json', {
                            method: 'POST',
                            headers: csrf(),
                            body: {
                                search: this.search,
                                category: this.category,
                                offset: 0,
                                limit: 200
                            }
                        });
                        this.products = (data && data.items) ? data.items : [];

                        if (this.search !== '') {
                            // Typing while scrolled down would otherwise filter a grid
                            // the shopper cannot see.
                            this.$nextTick(() => this.revealGrid());
                        }
                    } catch (e) {
                        this.products = [];
                    } finally {
                        this.loadingCatalog = false;
                    }
                },

                addToCart(id, name, price, code) {
                    if (!this.showPrices || price === null || price === undefined) {
                        window.location.href = '/shop/login';
                        return;
                    }

                    const existing = this.cart.find(function (i) { return Number(i.product_id) === Number(id); });
                    const max = this.stockFor(id);

                    if (existing) {
                        if (max > 0 && Number(existing.qty) >= max) {
                            existing.qty = max;
                        } else {
                            existing.qty = Number(existing.qty) + 1;
                        }
                    } else {
                        this.cart.push({
                            product_id: Number(id),
                            name: name,
                            price: Number(price),
                            code: code,
                            qty: 1,
                            blocked: false,
                            available: max > 0 ? max : null
                        });
                    }

                    this.persistCart();
                },

                /** Keep a typed quantity inside what the shelf holds. */
                qtyChanged(item) {
                    const max = this.stockFor(item.product_id) || Number(item.available) || 0;
                    let qty = Math.floor(Number(item.qty) || 1);

                    if (qty < 1) { qty = 1; }
                    if (max > 0 && qty > max) { qty = max; }

                    item.qty = qty;
                    this.persistCart();
                },

                removeFromCart(idx) {
                    this.cart.splice(idx, 1);
                    this.persistCart();
                },

                persistCart() {
                    writeCart(this.cart);
                },

                clearCart() {
                    this.cart = [];
                    writeCart(this.cart);
                },

                cartTotal() {
                    return this.cart.reduce(function (sum, i) {
                        return sum + (Number(i.price) * Number(i.qty));
                    }, 0);
                },

                async placeOrder() {
                    this.error = '';

                    if (!(A.shop && A.shop.isLoggedIn)) {
                        window.location.href = '/shop/login';
                        return;
                    }

                    if (this.fulfillment === 'delivery' && (!this.address || !this.city)) {
                        this.error = text('shop_msg_delivery_required');
                        return;
                    }

                    this.placing = true;

                    try {
                        const items = this.cart.map(function (i) {
                            return { product_id: i.product_id, qty: Number(i.qty) };
                        });

                        await window.App.request('/shop/checkout', {
                            method: 'POST',
                            headers: csrf(),
                            body: {
                                items: items,
                                fulfillment: this.fulfillment,
                                delivery_address: this.address,
                                delivery_city: this.city,
                                payment_mode: this.paymentMode
                            }
                        });

                        // App.request follows `redirect` itself; reaching here means
                        // the page is about to change, so the cart is done.
                        try { localStorage.removeItem(CART_KEY); } catch (e) {}
                        this.cart = [];
                    } catch (e) {
                        const blocked = this.blockedFrom(e);

                        if (blocked.length) {
                            this.blockedItems = blocked;
                            blocked.forEach(function (b) {
                                const item = this.cart.find(function (i) {
                                    return Number(i.product_id) === Number(b.product_id);
                                });
                                if (item) {
                                    item.blocked = true;
                                    item.available = b.available;
                                }
                            }.bind(this));
                            this.blockedModal = true;
                        }

                        this.error = errorOf(e);
                    } finally {
                        this.placing = false;
                    }
                },

                /** The blocked lines the server refused with, when there are any. */
                blockedFrom(e) {
                    const raw = e && e.errors ? e.errors.blocked : null;

                    if (!raw) {
                        return [];
                    }

                    if (Array.isArray(raw)) {
                        return raw;
                    }

                    try {
                        const parsed = JSON.parse(raw);
                        return Array.isArray(parsed) ? parsed : [];
                    } catch (err) {
                        return [];
                    }
                },

                async changePassword() {
                    this.error = '';

                    try {
                        await window.App.request('/shop/change_password', {
                            method: 'POST',
                            headers: csrf(),
                            body: { pin: this.newPin, pin2: this.newPin2 }
                        });
                        this.changePinOpen = false;
                        this.newPin = '';
                        this.newPin2 = '';
                    } catch (e) {
                        this.error = errorOf(e);
                    }
                }
            };
        });

        /* ---------------------------------------------------------- shopLogin */

        Alpine.data('shopLogin', function (prefill = '') {
            return {
                step: 'phone',
                mobile: prefill || '',
                pin: '',
                fullname: '',
                remember: true,
                loading: false,
                error: '',

                async checkPhone() {
                    this.loading = true;
                    this.error = '';

                    try {
                        const data = await window.App.request('/shop/check_phone', {
                            method: 'POST',
                            headers: csrf(),
                            body: { mobile: this.mobile }
                        });
                        const status = data && data.status;

                        // A brand-new number with instant accounts on: just ask
                        // for the name — the account is live on submit.
                        this.step = (status === 'pin' || status === 'new') ? status : 'request';
                    } catch (e) {
                        this.error = errorOf(e);
                    } finally {
                        this.loading = false;
                    }
                },

                async signup() {
                    this.loading = true;
                    this.error = '';

                    try {
                        await window.App.request('/shop/quick_signup', {
                            method: 'POST',
                            headers: csrf(),
                            body: {
                                fullname: this.fullname,
                                mobile: this.mobile,
                                remember: this.remember ? '1' : '0'
                            }
                        });
                        // App.request followed the redirect (signed in, PIN shown).
                    } catch (e) {
                        this.error = errorOf(e);
                        this.loading = false;
                    }
                },

                async login() {
                    this.loading = true;
                    this.error = '';

                    try {
                        await window.App.request('/shop/attempt_login', {
                            method: 'POST',
                            headers: csrf(),
                            body: {
                                mobile: this.mobile,
                                pin: this.pin,
                                remember: this.remember ? '1' : '0'
                            }
                        });
                        // App.request followed the redirect to /shop already.
                    } catch (e) {
                        this.error = errorOf(e);
                        this.loading = false;
                    }
                },

                async requestAccess() {
                    this.loading = true;
                    this.error = '';

                    try {
                        await window.App.request('/shop/request_access', {
                            method: 'POST',
                            headers: csrf(),
                            body: { fullname: this.fullname, mobile: this.mobile }
                        });
                        this.step = 'done';
                    } catch (e) {
                        this.error = errorOf(e);
                    } finally {
                        this.loading = false;
                    }
                }
            };
        });

        /* ---------------------------------------------------------- shopOrder */

        Alpine.data('shopOrder', function () {
            return {
                uploading: false,
                showUpload: false,
                marking: false,
                error: '',
                notice: '',

                sendWhatsApp(number, orderNo, amount, name) {
                    const msg = 'Hello, I just placed order ' + orderNo + ' for ' + amount
                        + '. My name is ' + name + '. Sending my payment proof below.';

                    window.open('https://wa.me/' + number + '?text=' + encodeURIComponent(msg), '_blank');
                },

                async markProofSent() {
                    this.marking = true;
                    this.error = '';
                    this.notice = '';

                    try {
                        await window.App.request('/shop/mark_proof_sent', {
                            method: 'POST',
                            headers: csrf(),
                            body: { order_id: this.orderId() }
                        });
                        this.notice = text('shop_msg_proof_ack');
                        window.setTimeout(function () { window.location.reload(); }, 1500);
                    } catch (e) {
                        this.error = errorOf(e);
                    } finally {
                        this.marking = false;
                    }
                },

                async upload() {
                    this.uploading = true;
                    this.error = '';
                    this.notice = '';

                    try {
                        const form = this.$refs.proofForm;
                        const fd = new FormData(form);
                        fd.append('order_id', this.orderId());

                        await window.App.request('/shop/upload_proof', {
                            method: 'POST',
                            headers: csrf(),
                            body: fd
                        });

                        this.notice = text('shop_msg_proof_uploaded');
                        window.setTimeout(function () { window.location.reload(); }, 1500);
                    } catch (e) {
                        this.error = errorOf(e);
                    } finally {
                        this.uploading = false;
                    }
                },

                orderId() {
                    const parts = window.location.pathname.split('/');
                    return parts[parts.length - 1] || '';
                }
            };
        });

        /* ---------------------------------------------------------- notifBell */

        Alpine.data('notifBell', function () {
            return {
                open: false,
                unread: 0,
                notifications: [],
                timer: null,

                init() {
                    this.load();
                    // New stage → new count, without the shopper reloading. Kept
                    // light: every 20 s, only while the tab is in front.
                    this.timer = window.setTimeout(() => {
                        const beat = () => {
                            if (!document.hidden) { this.load(); }
                            this.timer = window.setTimeout(beat, 20000 + Math.floor(Math.random() * 5000));
                        };
                        beat();
                    }, 12000 + Math.floor(Math.random() * 5000));
                    document.addEventListener('visibilitychange', () => { if (!document.hidden) { this.load(); } });
                },

                async load() {
                    try {
                        const data = await window.App.request('/shop/notifications_json');
                        this.notifications = (data && data.notifications) ? data.notifications : [];
                        this.unread = (data && data.unread) ? Number(data.unread) : 0;
                    } catch (e) { /* a guest has no bell */ }
                },

                toggle() {
                    this.open = !this.open;
                    if (this.open) { this.load(); }
                },

                async markRead() {
                    try {
                        await window.App.request('/shop/mark_notifications_read', {
                            method: 'POST',
                            headers: csrf(),
                            body: {}
                        });
                        this.unread = 0;
                        this.notifications = this.notifications.map(function (n) {
                            n.read = true;
                            return n;
                        });
                    } catch (e) { /* nothing to do */ }
                },

                async markOne(n) {
                    if (n.read) { return; }

                    try {
                        await window.App.request('/shop/mark_notification_read', {
                            method: 'POST',
                            headers: csrf(),
                            body: { notification_id: n.id }
                        });
                        n.read = true;
                        this.unread = Math.max(0, this.unread - 1);
                    } catch (e) { /* the link still opens the order */ }
                }
            };
        });

        /* -------------------------------------------------------- notifyPrompt */

        Alpine.data('notifyPrompt', function () {
            return {
                show: false,

                init() {
                    let dismissed = false;

                    try {
                        dismissed = localStorage.getItem('kyahi_shop_notify_prompt') === 'dismissed';
                    } catch (e) { /* private mode */ }

                    if (window.Notification && Notification.permission === 'default' && !dismissed) {
                        this.show = true;
                    }
                },

                enable() {
                    if (!window.Notification) {
                        this.show = false;
                        return;
                    }

                    const done = (perm) => {
                        this.show = false;

                        try {
                            localStorage.setItem('kyahi_shop_notify_prompt', 'dismissed');
                        } catch (e) { /* private mode */ }

                        if (perm === 'granted' || perm === 'denied') {
                            // Nothing else to do: the bell polls on its own.
                        }
                    };

                    try {
                        const result = Notification.requestPermission();
                        if (result && typeof result.then === 'function') {
                            result.then(done);
                        } else {
                            Notification.requestPermission(done);
                        }
                    } catch (e) {
                        this.show = false;
                    }
                },

                dismiss() {
                    this.show = false;

                    try {
                        localStorage.setItem('kyahi_shop_notify_prompt', 'dismissed');
                    } catch (e) { /* private mode */ }
                }
            };
        });
    });
})();