/**
 * products.js — the product screens (P4).
 *
 * Four small Alpine components, one per screen:
 *
 *   productsPage()   the list: live search, paging, and the bridge to the modal
 *   productEditor()  the shared "Edit product" modal (fires `product-saved`)
 *   productForm()    add / edit product, the full page
 *   categoryForm()   add / edit a product category
 *   categoryPage()   present so `x-data` resolves on the category list
 *
 * Two rules carried over from the legacy screens, because breaking either one
 * loses real money or real data:
 *
 *   • the qty boxes are ADJUSTMENTS ("add this many to the outlet"), never a new
 *     absolute count — the server adds them to the oldest stock row;
 *   • the code of a product being edited or deleted is never invented on the
 *     client: the server reads it from the row it is changing.
 *
 * Everything rendered into the table is escaped before it becomes markup, so a
 * product named `<b>x</b>` prints as text.
 */
(function () {
    'use strict';

    const A = window.APP || {};

    function money(n) {
        return Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function esc(value) {
        return String(value === undefined || value === null ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    /** The header/row shape of the product table, as the server rendered it. */
    function shape() {
        const el = document.querySelector('[data-rows-url]');
        const d = (el && el.dataset) || {};

        return {
            purchase: d.showPurchase === '1',
            wholesale: d.showWholesale === '1',
            expiry: d.showExpiry === '1',
            edit: d.canEdit === '1'
        };
    }

    function rowHtml(p, s) {
        const cells = [];
        cells.push('<td class="hidden px-4 py-3 text-gray-600 md:table-cell">' + esc(p.code) + '</td>');
        cells.push('<td class="px-4 py-3 text-gray-900">' + esc(p.name) + '</td>');
        cells.push('<td class="hidden px-4 py-3 text-gray-600 md:table-cell">' + esc(p.category_name) + '</td>');
        if (s.purchase) { cells.push('<td class="px-4 py-3 text-right text-gray-900">' + money(p.purchase_price) + '</td>'); }
        if (s.wholesale) { cells.push('<td class="px-4 py-3 text-right text-gray-900">' + money(p.wholesale_price) + '</td>'); }
        cells.push('<td class="px-4 py-3 text-right text-gray-900">' + money(p.retail_price) + '</td>');
        cells.push('<td class="px-4 py-3 text-right text-gray-600">' + money(p.qty) + '</td>');
        if (s.expiry) { cells.push('<td class="px-4 py-3 text-gray-600">' + esc(p.exp_date || '—') + '</td>'); }
        cells.push('<td class="hidden px-4 py-3 text-gray-600 md:table-cell">' + esc(p.last_update || '-') + '</td>');

        let action = '';
        if (s.edit) {
            action += '<button type="button" data-edit-code="' + esc(p.code) + '" class="cursor-pointer font-medium text-accent hover:text-accent-dark">' + esc(A.strings?.edit || 'Edit') + '</button>';
        }
        action += '<a href="/products/printBarcode?pcode=' + encodeURIComponent(p.code) + '" target="_blank" class="ms-3 cursor-pointer font-medium text-gray-700 hover:text-gray-900">' + esc(A.strings?.print_price_tag || 'Print') + '</a>';
        cells.push('<td class="px-4 py-3 whitespace-nowrap">' + action + '</td>');

        return '<tr>' + cells.join('') + '</tr>';
    }

    document.addEventListener('alpine:init', function () {
        /* ---------------------------------------------------------------- list */

        Alpine.data('productsPage', function () {
            return {
                term: '',
                searched: false,
                loading: false,
                results: [],
                page: Number(document.body.dataset.productPage || 1),
                pages: 1,
                shown: 0,
                total: 0,
                rowsUrl: '/api/products',

                /** `x-text="money(p.retail_price)"` needs it on the component. */
                money(n) {
                    return money(n);
                },

                init() {
                    const el = document.querySelector('[data-rows-url]');
                    this.rowsUrl = (el && el.getAttribute('data-rows-url')) || '/api/products';
                    this.page = Number(el?.dataset.page || 1);
                    this.pages = Number(el?.dataset.pages || 1);
                    this.shown = Number(el?.dataset.shown || 0);
                    this.total = Number(el?.dataset.total || 0);

                    // Rows injected with innerHTML are not compiled by Alpine, so
                    // the edit button is picked up by delegation instead of x-on.
                    this.$el.addEventListener('click', (e) => {
                        const btn = e.target.closest('[data-edit-code]');
                        if (btn) { this.openProductEdit(btn.getAttribute('data-edit-code')); }
                    });
                },

                toast(message, kind) {
                    const root = document.querySelector('[x-data^="shell"]');
                    if (root && window.Alpine) {
                        window.Alpine.$data(root).toast(message, kind);
                    }
                },

                /** Typing replaces the table body; it never reloads the page. */
                async search() {
                    const term = (this.term || '').trim();

                    if (term === '') {
                        this.searched = false;
                        this.results = [];

                        return;
                    }

                    this.loading = true;

                    try {
                        const res = await window.App.requestEnvelope(this.rowsUrl + '?q=' + encodeURIComponent(term));
                        this.results = res.data.products || [];
                        this.searched = true;
                    } catch (e) {
                        this.results = [];
                        this.searched = true;
                        this.toast(e.message, 'error');
                    }

                    this.loading = false;
                },

                reset() {
                    this.term = '';
                    this.searched = false;
                    this.results = [];
                },

                /** Focusing the box goes back to the full list, ready to type. */
                clearSearch() {
                    if (this.term !== '' || this.searched) {
                        this.reset();
                    }
                },

                async load(target) {
                    const page = Math.max(1, target || 1);

                    if (page < 1 || (this.pages && page > this.pages)) {
                        return;
                    }

                    this.loading = true;

                    try {
                        const url = this.rowsUrl + '?page=' + page + '&expiry=' + (document.querySelector('[data-rows-url]')?.dataset.expiry || 0);
                        const res = await window.App.requestEnvelope(url);
                        this.page = res.meta.page || page;
                        this.pages = res.meta.pages || 1;
                        this.shown = (res.data.products || []).length;
                        this.total = res.meta.total || 0;

                        const body = document.getElementById('product-rows');
                        const s = shape();
                        if (body) {
                            body.innerHTML = (res.data.products || []).map((p) => rowHtml(p, s)).join('');
                        }
                    } catch (e) {
                        this.toast(e.message, 'error');
                    }

                    this.loading = false;
                },

                /** Called by the modal once the update succeeded. */
                onSaved() {
                    if (this.searched) {
                        this.search();
                    } else {
                        this.load(this.page);
                    }
                },

                openProductEdit(code) {
                    if (!code) { return; }
                    const el = document.querySelector('[data-product-editor]');
                    if (el && window.Alpine) {
                        window.Alpine.$data(el).openEdit(code);
                    }
                }
            };
        });

        /* --------------------------------------------------------------- modal */

        Alpine.data('productEditor', function () {
            return {
                open: false,
                loading: false,
                saving: false,
                error: '',
                categories: [],
                outlets: [],
                qty: {},
                flags: { show_wholesale: false, show_expiry: false, show_percentage: false, update_ten: false },
                form: { id: 0, code: '', name: '', category: '', purchase: '', percentage: '', retail: '', wholesale: '', exp_date: '', status: '1' },

                async openEdit(code) {
                    this.error = '';
                    this.loading = true;
                    this.open = true;

                    try {
                        const data = await window.App.request('/api/products/lookup?code=' + encodeURIComponent(code));
                        const p = data.product;
                        this.flags = data.flags || this.flags;
                        this.categories = data.categories || [];
                        this.outlets = data.outlets || [];
                        this.qty = {};
                        this.form = {
                            id: p.id,
                            code: p.code,
                            name: p.name,
                            category: String(p.category || ''),
                            purchase: p.purchase_price,
                            percentage: p.percentage || '',
                            retail: p.retail_price,
                            wholesale: p.wholesale_price,
                            exp_date: p.exp_date || '',
                            status: p.status === '0' ? '0' : '1'
                        };
                    } catch (e) {
                        this.error = e.message;
                    }

                    this.loading = false;
                },

                /** cost × (1 + pct/100), rounded to ten for cost+retail shops. */
                calcRetail() {
                    if (!this.flags.show_percentage) { return; }
                    const cost = parseFloat(this.form.purchase);
                    const pct = parseFloat(this.form.percentage) || 0;
                    if (isNaN(cost)) { return; }
                    const raw = cost * (1 + pct / 100);
                    this.form.retail = this.flags.update_ten ? (Math.round(raw / 10) * 10).toFixed(2) : raw.toFixed(2);
                },

                async save() {
                    this.saving = true;
                    this.error = '';

                    try {
                        // The envelope, not just `data`: the server's sentence
                        // ("Product X (CODE) updated.") is what the operator reads.
                        const res = await window.App.requestEnvelope('/api/products/' + this.form.id, {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': A.csrf || '' },
                            body: {
                                code: this.form.code,
                                name: this.form.name,
                                category: this.form.category,
                                purchase: this.form.purchase,
                                retail: this.form.retail,
                                wholesale: this.form.wholesale,
                                percentage: this.form.percentage,
                                exp_date: this.form.exp_date,
                                status: this.form.status,
                                qty: this.qty
                            }
                        });

                        this.toast(res.message || 'Saved.', 'ok');
                        this.open = false;
                        window.dispatchEvent(new CustomEvent('product-saved'));
                    } catch (e) {
                        this.error = e.message;
                    }

                    this.saving = false;
                },

                close() {
                    this.open = false;
                    this.error = '';
                }
            };
        });

        /* --------------------------------------------------------- add / edit */

        Alpine.data('productForm', function (config) {
            return {
                mode: config.mode || 'add',
                id: config.id || 0,
                showPercentage: !!config.showPercentage,
                roundToTen: !!config.roundToTen,
                purchase: config.purchase || '',
                percentage: config.percentage || '',
                retail: config.retail || '',
                thumbnailUrl: config.thumbnailUrl || '',
                uploading: false,
                imageError: '',
                saving: false,
                error: '',

                async uploadImage(event) {
                    const file = event.target && event.target.files && event.target.files[0];

                    if (!file || !this.id) { return; }

                    this.uploading = true;
                    this.imageError = '';

                    const body = new FormData();
                    body.append('uploadFile', file);

                    try {
                        const response = await fetch('/api/products/' + this.id + '/image', {
                            method: 'POST',
                            headers: {
                                'X-Requested-With': 'XMLHttpRequest',
                                'Accept': 'application/json',
                                'X-CSRF-Token': A.csrf || ''
                            },
                            credentials: 'same-origin',
                            body: body
                        });
                        const payload = await response.json();

                        if (!response.ok || !payload || !payload.ok) {
                            throw new Error((payload && payload.message) || 'Could not upload the image.');
                        }

                        this.thumbnailUrl = payload.data.url;
                        window.Alpine.store('shell')?.toast(payload.message || 'Product image updated.', 'ok');
                    } catch (e) {
                        this.imageError = e.message || 'Could not upload the image.';
                    } finally {
                        this.uploading = false;
                    }
                },

                calcRetail() {
                    if (!this.showPercentage) { return; }
                    const cost = parseFloat(this.purchase);
                    const pct = parseFloat(this.percentage) || 0;
                    if (isNaN(cost)) { return; }
                    const raw = cost * (1 + pct / 100);
                    this.retail = this.roundToTen ? (Math.round(raw / 10) * 10).toFixed(2) : raw.toFixed(2);
                },

                /** @returns {{name:string,value:string}} pairs, incl. qty[outlet] */
                fields() {
                    const form = document.querySelector('[data-product-form]');
                    const data = { qty: {} };

                    new FormData(form).forEach(function (value, key) {
                        const m = /^qty\[(\d+)\]$/.exec(key);
                        if (m) {
                            data.qty[m[1]] = String(value);
                        } else if (key !== 'id') {
                            data[key] = String(value);
                        }
                    });

                    return data;
                },

                async submit() {
                    this.saving = true;
                    this.error = '';

                    const body = this.fields();
                    const url = this.mode === 'add' ? '/api/products' : '/api/products/' + this.id;

                    try {
                        const res = await window.App.requestEnvelope(url, {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': A.csrf || '' },
                            body: body
                        });

                        window.Alpine.store('shell')?.toast(res.message || 'Saved.', 'ok');

                        // Adding keeps the operator on the (now empty) form so the
                        // next product can be typed straight away; editing returns
                        // to the list — both as before.
                        const fallback = this.mode === 'add' ? '/products/addproduct' : '/products/list_products';
                        window.setTimeout(function () {
                            window.location.href = res.redirect || fallback;
                        }, 1200);
                    } catch (e) {
                        this.error = e.message;
                        this.saving = false;
                    }
                },

                async remove() {
                    if (!window.confirm((A.strings?.delete_product || 'Delete') + '?')) { return; }

                    this.saving = true;
                    this.error = '';

                    try {
                        const res = await window.App.requestEnvelope('/api/products/' + this.id, {
                            method: 'DELETE',
                            headers: { 'X-CSRF-Token': A.csrf || '' }
                        });
                        window.Alpine.store('shell')?.toast(res.message || 'Deleted.', 'ok');
                        window.setTimeout(function () { window.location.href = '/products/list_products'; }, 1200);
                    } catch (e) {
                        this.error = e.message;
                        this.saving = false;
                    }
                }
            };
        });

        /* ------------------------------------------------------------------ sets */

        Alpine.data('setsApp', function (config) {
            const outletId = (config && config.outletId) || 0;

            return {
                editorOpen: false,
                saving: false,
                codeTouched: false,
                error: '',
                outletId: outletId,
                form: { id: 0, name: '', code: '', description: '', category: '', status: 1 },
                members: [],
                search: '',
                results: [],

                async openEditor(id) {
                    this.editorOpen = true;
                    this.members = [];
                    this.search = '';
                    this.results = [];
                    this.error = '';
                    this.codeTouched = id > 0;
                    this.form = { id: 0, name: '', code: '', description: '', category: '', status: 1 };

                    try {
                        const data = await window.App.request('/api/sets/lookup?id=' + (id || 0) + '&outlet_id=' + this.outletId);
                        const s = data.set;
                        this.form = {
                            id: s.id,
                            name: s.name || '',
                            code: s.code || '',
                            description: s.description || '',
                            category: s.category || '',
                            status: String(s.status) === '0' ? 0 : 1
                        };
                        this.members = (s.members || []).map(function (m) {
                            return { pcode: m.pcode, name: m.name, qty: parseInt(m.qty, 10) || 1, in_stock: m.in_stock, retail: m.retail };
                        });
                    } catch (e) {
                        this.error = e.message;
                    }
                },

                /** The code is suggested from the name until the operator edits it. */
                syncCode() {
                    if (this.form.id > 0 || this.codeTouched) { return; }
                    const slug = (this.form.name || '').toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 12);
                    this.form.code = slug ? ('SET-' + slug) : '';
                },

                async findProducts() {
                    const term = (this.search || '').trim();

                    if (term.length < 2) {
                        this.results = [];
                        return;
                    }

                    try {
                        const data = await window.App.request('/api/sets/products?term=' + encodeURIComponent(term) + '&outlet_id=' + this.outletId);
                        this.results = data.products || [];
                    } catch (e) {
                        this.results = [];
                    }
                },

                addMember(p) {
                    const hit = this.members.find(function (m) { return m.pcode === p.code; });

                    if (hit) {
                        hit.qty = (parseInt(hit.qty, 10) || 0) + 1;
                    } else {
                        this.members.push({ pcode: p.code, name: p.name, qty: 1, in_stock: p.in_stock, retail: p.price });
                    }

                    this.search = '';
                    this.results = [];
                },

                removeMember(i) {
                    this.members.splice(i, 1);
                },

                money(n) {
                    return money(n);
                },

                setTotal() {
                    return this.members.reduce(function (s, m) {
                        return s + (parseFloat(m.retail) || 0) * (parseInt(m.qty, 10) || 0);
                    }, 0);
                },

                memberSets(m) {
                    const qty = parseInt(m.qty, 10) || 0;
                    if (qty < 1) { return 0; }

                    return Math.floor((parseFloat(m.in_stock) || 0) / qty);
                },

                setsAvailable() {
                    if (this.members.length === 0) { return 0; }

                    return Math.min.apply(null, this.members.map((m) => this.memberSets(m)));
                },

                async save() {
                    if (!this.form.name.trim()) { this.error = 'Please give the set a name.'; return; }
                    if (this.members.length === 0) { this.error = 'Add at least one item to the set.'; return; }

                    this.saving = true;
                    this.error = '';

                    try {
                        const res = await window.App.requestEnvelope('/api/sets', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': A.csrf || '' },
                            body: {
                                id: this.form.id,
                                name: this.form.name,
                                code: this.form.code,
                                description: this.form.description,
                                category: this.form.category,
                                status: this.form.status,
                                member_code: this.members.map((m) => m.pcode),
                                member_qty: this.members.map((m) => m.qty)
                            }
                        });

                        this.editorOpen = false;
                        this.toast(res.message || 'Set saved.', 'ok');
                        window.setTimeout(function () { window.location.reload(); }, 1200);
                    } catch (e) {
                        this.error = e.message;
                        this.saving = false;
                    }
                },

                async toggleSet(id, status) {
                    try {
                        const res = await window.App.requestEnvelope('/api/sets/' + id + '/toggle', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': A.csrf || '' },
                            body: { status: status }
                        });
                        this.toast(res.message || 'Set updated.', 'ok');
                        window.setTimeout(function () { window.location.reload(); }, 900);
                    } catch (e) {
                        this.toast(e.message, 'error');
                    }
                },

                async deleteSet(id, name) {
                    if (!window.confirm('Delete the set "' + name + '"?\n\nSales already made keep their record. To stop selling it but keep it, use Disable instead.')) { return; }

                    try {
                        const res = await window.App.requestEnvelope('/api/sets/' + id, {
                            method: 'DELETE',
                            headers: { 'X-CSRF-Token': A.csrf || '' }
                        });
                        this.toast(res.message || 'Set deleted.', 'ok');
                        window.setTimeout(function () { window.location.reload(); }, 900);
                    } catch (e) {
                        this.toast(e.message, 'error');
                    }
                },

                toast(message, kind) {
                    const root = document.querySelector('[x-data^="shell"]');
                    if (root && window.Alpine) {
                        window.Alpine.$data(root).toast(message, kind);
                    }
                }
            };
        });

        /* ----------------------------------------------------------- categories */

        Alpine.data('categoryPage', function () {
            return {};
        });

        Alpine.data('categoryForm', function (config) {
            return {
                mode: config.mode || 'add',
                id: config.id || 0,
                form: { name: config.name || '', status: config.status || '1' },
                saving: false,
                error: '',

                async submit() {
                    this.saving = true;
                    this.error = '';

                    const url = this.mode === 'add' ? '/api/product-categories' : '/api/product-categories/' + this.id;

                    try {
                        const res = await window.App.requestEnvelope(url, {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': A.csrf || '' },
                            body: { name: this.form.name, status: this.form.status }
                        });
                        window.Alpine.store('shell')?.toast(res.message || 'Saved.', 'ok');
                        window.setTimeout(function () {
                            window.location.href = res.redirect || '/products/product_category';
                        }, 1200);
                    } catch (e) {
                        this.error = e.message;
                        this.saving = false;
                    }
                },

                async remove() {
                    if (!window.confirm((A.strings?.delete_product_category || 'Delete') + '?')) { return; }

                    this.saving = true;
                    this.error = '';

                    try {
                        const res = await window.App.requestEnvelope('/api/product-categories/' + this.id, {
                            method: 'DELETE',
                            headers: { 'X-CSRF-Token': A.csrf || '' }
                        });
                        window.Alpine.store('shell')?.toast(res.message || 'Deleted.', 'ok');
                        window.setTimeout(function () { window.location.href = '/products/product_category'; }, 1600);
                    } catch (e) {
                        this.error = e.message;
                        this.saving = false;
                    }
                }
            };
        });
    });
})();
