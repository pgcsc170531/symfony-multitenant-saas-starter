/**
 * branches.js — Settings → Branches and supply links (B2).
 *
 * First paint is server-rendered. This component owns the add-branch modal and
 * the actions; after a branch action it refreshes the branch list from
 * `/api/branches` in place. Supply changes are rarer and re-render the page, so
 * the three supply columns always reflect the registry exactly.
 */
(function () {
    'use strict';

    document.addEventListener('alpine:init', function () {
        Alpine.data('branchesPage', function (options) {
            const opts = options || {};
            const intro = opts.strings || {};

            return {
                intro: intro,
                canBranch: !!opts.canBranch,
                group: opts.group || [],
                supply: opts.supply || { incoming: [], outgoing: [], active: [] },
                csrf: opts.csrf || '',

                loaded: false,
                busy: false,
                addOpen: false,
                target: '',
                form: { name: '', key: '', owner: '', email: '', password: '', url: '' },

                /* --------------------------------------------------------- helpers */

                async post(url, body) {
                    return window.App.request(url, {
                        method: 'POST',
                        headers: { 'X-CSRF-Token': this.csrf },
                        body: body
                    });
                },

                async load() {
                    const data = await window.App.request('/api/branches');

                    this.group = data.group || [];
                    this.supply = data.supply || this.supply;
                    this.loaded = true;
                },

                /* --------------------------------------------------------- branch */

                async create() {
                    if (this.busy) {
                        return;
                    }

                    this.busy = true;

                    try {
                        await this.post('/api/branches', this.form);
                        this.addOpen = false;
                        this.form = { name: '', key: '', owner: '', email: '', password: '', url: '' };
                        await this.load();
                        this.toast(intro.updated, 'ok');
                    } catch (e) {
                        this.toast(e.message, 'error');
                    } finally {
                        this.busy = false;
                    }
                },

                async act(id, action) {
                    try {
                        const data = await this.post('/api/branches/' + id + '/actions', { action: action });

                        if (action === 'test') {
                            this.toast(data.ok ? intro.testOk : intro.testFailed, data.ok ? 'ok' : 'error');
                        } else {
                            this.toast(intro.updated, 'ok');
                        }

                        await this.load();
                    } catch (e) {
                        this.toast(e.message, 'error');
                    }
                },

                /* --------------------------------------------------------- supply */

                async requestSupply() {
                    try {
                        await this.post('/api/supply-links', { target: this.target });
                        this.toast(intro.updated, 'ok');
                        window.location.reload();
                    } catch (e) {
                        this.toast(e.message, 'error');
                    }
                },

                async supplyAct(id, action) {
                    try {
                        await this.post('/api/supply-links/' + id + '/actions', { action: action });
                        this.toast(intro.updated, 'ok');
                        window.location.reload();
                    } catch (e) {
                        this.toast(e.message, 'error');
                    }
                },

                /* ------------------------------------------------------ rendering */

                statusLabel(row) {
                    if (row.tenant_status !== 'active') {
                        return intro.preparing;
                    }

                    if (row.status === 'active') {
                        return intro.active;
                    }

                    return row.status === 'paused' ? intro.paused : intro.revoked;
                },

                statusClass(row) {
                    if (row.tenant_status !== 'active') {
                        return 'bg-amber-100 text-amber-800';
                    }

                    if (row.status === 'active') {
                        return 'bg-emerald-100 text-emerald-800';
                    }

                    return row.status === 'paused'
                        ? 'bg-amber-100 text-amber-800'
                        : 'bg-gray-100 text-gray-700';
                },

                checkLabel(row) {
                    if (row.last_ok_at) {
                        return row.last_ok_at;
                    }

                    return row.last_error || intro.never;
                },

                toast(message, kind) {
                    const root = document.querySelector('[x-data^="shell"]');

                    if (root && window.Alpine) {
                        try {
                            window.Alpine.$data(root).toast(message, kind || 'ok');
                        } catch (e) { /* printing */ }
                    }
                }
            };
        });
    });
})();
