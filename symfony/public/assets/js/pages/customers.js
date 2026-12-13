/**
 * customers.js — the customers list (P2).
 *
 * The first page arrives already rendered by Twig. This component only does what
 * needs a round trip: searching, paging, and add/edit/delete.
 *
 * Everything it renders is built with `document.createElement` + textContent, never
 * innerHTML, so a customer whose name contains `<` cannot inject markup into the
 * table.
 */
(function () {
    'use strict';

    const A = window.APP || {};

    document.addEventListener('alpine:init', function () {
        Alpine.data('customersPage', function () {
            return {
                page: Number(document.getElementById('cust-page')?.textContent || 1),
                pages: 1,
                rowsUrl: document.querySelector('[data-rows-url]')?.getAttribute('data-rows-url') || '/api/customers',
                q: '',
                loading: false,
                formOpen: false,
                editing: 0,
                saving: false,
                error: '',
                form: { fullname: '', email: '', mobile: '' },

                init() {
                    this.readTerm();
                    this.openFromUrl();
                },

                /**
                 * The legacy screens lived at their own URLs (`/customers/addcustomer`,
                 * `/customers/edit_customer?cust_id=7`). Those URLs now redirect here
                 * with `?open=`, and this is what honours them: the dialog opens on the
                 * one screen, instead of the software growing two more copies of the
                 * same form.
                 */
                openFromUrl() {
                    const params = new URLSearchParams(window.location.search);
                    const open = params.get('open');

                    if (open === 'add') {
                        this.openAdd();

                        return;
                    }

                    if (open === 'edit') {
                        const id = Number(params.get('id') || 0);

                        if (id > 0) { this.openEditById(id); }
                    }
                },

                async openEditById(id) {
                    try {
                        const res = await window.App.requestEnvelope('/api/customers/' + id);
                        this.openEdit(res.data.customer || {});
                    } catch (e) {
                        this.toast(e.message, 'error');
                    }
                },

                /** Whatever the list is filtered to is what the workbook holds. */
                exportUrl() {
                    const term = this.readTerm();

                    return '/api/customers/export' + (term ? '?q=' + encodeURIComponent(term) : '');
                },

                /**
                 * The search box is a plain form field (so searching works without
                 * JavaScript), which means its value is only authoritative when we
                 * look at it — never when we last remembered it.
                 */
                readTerm() {
                    this.q = (document.querySelector('input[name="q"]')?.value || '').trim();

                    return this.q;
                },

                /* ---------------------------------------------------- reading */

                async load(target) {
                    const page = Math.max(1, target || 1);
                    this.readTerm();
                    const url = new URL(this.rowsUrl, location.origin);
                    if (this.q) { url.searchParams.set('q', this.q); }
                    url.searchParams.set('page', String(page));

                    this.loading = true;

                    try {
                        const res = await window.App.requestEnvelope(url.toString());
                        this.page = page;
                        this.pages = res.meta.pages || 1;
                        const rows = res.data.customers || [];
                        this.render(rows);
                        this.updateCounters(res.meta, rows.length);
                    } catch (e) {
                        this.toast(e.message, 'error');
                    } finally {
                        this.loading = false;
                    }
                },

                updateCounters(meta, rowCount) {
                    const shown = document.getElementById('cust-shown');
                    const total = document.getElementById('cust-total');
                    const pageLabel = document.getElementById('cust-page');

                    // "Showing 3 of 3 entries" must count the rows actually on
                    // screen, not the page size — page 2 of 12 rows shows 2.
                    if (shown) { shown.textContent = String(rowCount); }
                    if (total) { total.textContent = String(meta.total ?? ''); }
                    if (pageLabel) { pageLabel.textContent = String(this.page); }
                },

                /* --------------------------------------------------- rendering */

                render(rows) {
                    const body = document.getElementById('customer-rows');
                    if (!body) { return; }

                    body.replaceChildren();

                    if (!rows.length) {
                        const tr = document.createElement('tr');
                        const td = document.createElement('td');
                        td.colSpan = 5;
                        td.className = 'px-4 py-6 text-center text-sm text-gray-400';
                        td.textContent = this.q ? (A.strings?.no_match_found || 'No matching records found') : (A.strings?.no_records || 'No records');
                        tr.appendChild(td);
                        body.appendChild(tr);

                        return;
                    }

                    rows.forEach((row) => body.appendChild(this.row(row)));
                },

                row(r) {
                    const tr = document.createElement('tr');
                    const currency = A.currency || '';

                    // name (+ walk-in badge)
                    const tdName = document.createElement('td');
                    tdName.className = 'px-4 py-2.5';
                    const wrap = document.createElement('div');
                    wrap.className = 'flex items-center gap-2';
                    const name = document.createElement('span');
                    name.className = 'font-medium text-gray-900';
                    name.textContent = r.fullname;
                    wrap.appendChild(name);

                    if (r.is_walk_in) {
                        const badge = document.createElement('span');
                        badge.className = 'rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-800 ring-1 ring-emerald-200';
                        badge.textContent = A.strings?.walk_in_account || 'Walk-in account';
                        wrap.appendChild(badge);
                    }
                    tdName.appendChild(wrap);

                    // email / mobile
                    const tdEmail = document.createElement('td');
                    tdEmail.className = 'px-4 py-2.5 text-gray-600';
                    tdEmail.textContent = r.email || '—';

                    const tdMobile = document.createElement('td');
                    tdMobile.className = 'px-4 py-2.5 text-gray-600';
                    tdMobile.textContent = r.mobile || '—';

                    // balance
                    const tdBal = document.createElement('td');
                    tdBal.className = 'px-4 py-2.5 text-right font-medium '
                        + (r.balance > 0.009 ? 'text-amber-700' : (r.balance < -0.009 ? 'text-emerald-700' : 'text-gray-500'));
                    tdBal.textContent = currency + ' ' + Number(r.balance).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });

                    // actions
                    const tdAct = document.createElement('td');
                    tdAct.className = 'px-4 py-2.5';
                    const actions = document.createElement('div');
                    actions.className = 'flex flex-wrap items-center justify-end gap-2 text-xs font-semibold';

                    if (r.can_edit && !r.is_walk_in) {
                        actions.appendChild(this.link('button', A.strings?.edit || 'Edit', 'text-accent hover:text-accent-dark', () => this.openEdit(r)));
                    }
                    actions.appendChild(this.link('a', A.strings?.history || 'History', 'text-gray-600 hover:text-gray-900', null, '/customers/customer_history?cust_id=' + r.id));
                    actions.appendChild(this.link('a', A.strings?.debit || 'Debit', 'text-gray-600 hover:text-gray-900', null, '/customers/debit_history?cust_id=' + r.id));

                    if (r.can_delete && !r.is_walk_in) {
                        actions.appendChild(this.link('button', A.strings?.delete || 'Delete', 'text-red-600 hover:text-red-700', () => this.remove(r.id, r.fullname)));
                    }

                    tdAct.appendChild(actions);

                    tr.append(tdName, tdEmail, tdMobile, tdBal, tdAct);

                    return tr;
                },

                link(tag, label, cls, onClick, href) {
                    const el = document.createElement(tag);
                    el.className = cls;
                    el.textContent = label;

                    if (href) {
                        el.setAttribute('href', href);
                    } else {
                        el.setAttribute('type', 'button');
                        el.addEventListener('click', onClick);
                    }

                    return el;
                },

                /* ----------------------------------------------------- writing */

                openAdd() {
                    this.editing = 0;
                    this.error = '';
                    this.form = { fullname: '', email: '', mobile: '' };
                    this.formOpen = true;
                },

                openEdit(idOrRow, fullname, email, mobile) {
                    const r = typeof idOrRow === 'object'
                        ? idOrRow
                        : { id: idOrRow, fullname: fullname, email: email, mobile: mobile };

                    this.editing = Number(r.id);
                    this.error = '';
                    this.form = { fullname: r.fullname || '', email: r.email || '', mobile: r.mobile || '' };
                    this.formOpen = true;
                },

                async save() {
                    this.saving = true;
                    this.error = '';

                    try {
                        const url = this.editing ? '/api/customers/' + this.editing : '/api/customers';
                        const data = await window.App.request(url, {
                            method: this.editing ? 'PUT' : 'POST',
                            body: this.form,
                            headers: { 'X-CSRF-Token': A.csrf || '' }
                        });

                        this.formOpen = false;
                        this.toast(data?.message || 'Saved.', 'ok');
                        await this.load(this.editing ? this.page : 1);
                    } catch (e) {
                        this.error = e.message;
                        this.toast(e.message, 'error');
                    } finally {
                        this.saving = false;
                    }
                },

                async remove(id, fullname) {
                    const question = (A.strings?.delete || 'Delete') + ' — ' + fullname + '?';

                    if (!window.confirm(question)) { return; }

                    try {
                        await window.App.request('/api/customers/' + id, {
                            method: 'DELETE',
                            headers: { 'X-CSRF-Token': A.csrf || '' }
                        });
                        this.toast((A.strings?.delete || 'Delete') + ' ✓', 'ok');
                        await this.load(this.page);
                    } catch (e) {
                        // A refused delete explains itself (unsettled account, history,
                        // walk-in) — that sentence is the point of the guard.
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
    });
})();
