/**
 * F5.5 — Restaurant running cost: the daily kitchen sheet.
 *
 * One category = one line; the category IS the item. Picking something already
 * on the sheet jumps to it instead of adding a second row. Save sends the whole
 * sheet; sending no rows clears the day.
 */
(function () {
    'use strict';

    const E = window.App;

    function csrf() {
        const app = window.APP || {};

        return app.csrf || '';
    }

    function num(v) {
        return Number(v || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    document.addEventListener('alpine:init', function () {
        Alpine.data('restaurantPage', function () {
            const host = document.querySelector('[data-restaurant-boot]');
            let boot = {};

            try {
                boot = JSON.parse((host && host.dataset) ? host.dataset.restaurantBoot : '{}');
            } catch (e) {
                boot = {};
            }

            return {
                outletId: Number(boot.outlet_id || 0),
                today: boot.today || '',
                date: boot.date || boot.today || '',
                entered: !!boot.entered,
                note: boot.note || '',
                lines: [],
                categories: boot.categories || [],
                monthTotal: Number(boot.month_total || 0),
                monthEntered: Number(boot.month_entered || 0),
                daySales: Number(boot.day_sales || 0),
                query: '',
                resultsOpen: false,
                highlight: 0,
                saving: false,
                t: boot.t || {},

                init() {
                    this.hydrate(boot.lines || []);
                },

                money(n) {
                    return num(n);
                },

                hydrate(rows) {
                    this.lines = (rows || []).map(function (r) {
                        return {
                            category_id: (r.category_id === null || r.category_id === undefined) ? '' : String(r.category_id),
                            amount: (parseFloat(r.amount) || 0),
                            note: r.note || ''
                        };
                    });
                },

                label(l) {
                    if (l.category_id === '' || l.category_id === null) { return this.t.unitemised || 'Unitemised'; }

                    const hit = this.categories.find((c) => String(c.id) === String(l.category_id));

                    return hit ? hit.name : (this.t.unitemised || 'Unitemised');
                },

                has(id) {
                    return this.lines.some((l) => String(l.category_id) === String(id));
                },

                results() {
                    const q = (this.query || '').trim().toLowerCase();
                    const starts = [];
                    const match = [];

                    if (q === '') {
                        match.push(...this.categories);
                    } else {
                        this.categories.forEach((c) => {
                            const name = c.name.toLowerCase();
                            const at = name.indexOf(q);

                            if (at === 0) { starts.push(c); } else if (at > 0) { match.push(c); }
                        });
                    }

                    const out = starts.concat(match).map((c) => ({
                        key: String(c.id), id: String(c.id), name: c.name, onSheet: this.has(c.id)
                    }));

                    out.push({ key: 'none', id: '', name: this.t.unitemised || 'Unitemised', onSheet: this.has('') });

                    return out;
                },

                move(step) {
                    const n = this.results().length;
                    if (n === 0) { return; }
                    this.highlight = (this.highlight + step + n) % n;
                },

                choose() {
                    const r = this.results();
                    if (r.length === 0) { return; }
                    this.pick(r[Math.min(this.highlight, r.length - 1)]);
                },

                pick(c) {
                    this.query = '';
                    this.resultsOpen = false;
                    this.highlight = 0;

                    const id = String(c.id);
                    const existing = this.lines.find((l) => String(l.category_id) === id);

                    if (existing) {
                        this.focusAmount(this.lines.indexOf(existing));
                        return;
                    }

                    this.lines.push({ category_id: id, amount: '', note: '' });
                    this.$nextTick(() => this.focusAmount(this.lines.length - 1));
                },

                focusAmount(index) {
                    const el = this.$el.querySelector('[data-amt="' + index + '"]');
                    if (el) { el.focus(); el.select && el.select(); }
                },

                focusSearch() {
                    if (this.$refs.search) { this.$refs.search.focus(); }
                },

                removeLine(i) {
                    this.lines.splice(i, 1);
                },

                total() {
                    return this.lines.reduce((sum, l) => sum + (parseFloat(l.amount) || 0), 0);
                },

                margin() {
                    return this.daySales - this.total();
                },

                marginPct() {
                    return this.daySales > 0 ? ((this.margin() / this.daySales) * 100).toFixed(1) : '0.0';
                },

                async onDateChange() {
                    await this.loadSheet();
                },

                async loadSheet() {
                    try {
                        const data = await E.request('/api/restaurant/sheet?outlet_id='
                            + encodeURIComponent(this.outletId) + '&date=' + encodeURIComponent(this.date));
                        this.entered = !!data.entered;
                        this.note = data.note || '';
                        this.hydrate(data.lines || []);
                        this.monthTotal = Number(data.month_total || 0);
                        this.monthEntered = Number(data.month_entered || 0);
                        this.daySales = Number(data.day_sales || 0);
                        if (data.categories) { this.categories = data.categories; }
                    } catch (e) {
                        this.toast(e.message, 'error');
                    }
                },

                payloadLines() {
                    return this.lines.map((l) => ({
                        category_id: l.category_id === '' ? null : l.category_id,
                        amount: parseFloat(l.amount) || 0,
                        note: l.note || ''
                    }));
                },

                async save() {
                    if (this.saving) { return; }
                    this.saving = true;

                    try {
                        const data = await E.request('/api/restaurant/sheet', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': csrf(), Accept: 'application/json' },
                            body: { outlet_id: this.outletId, date: this.date, note: this.note, lines: this.payloadLines() }
                        });
                        this.entered = !!data.entered;
                        this.monthTotal = Number(data.month_total || 0);
                        this.monthEntered = Number(data.month_entered || 0);
                        this.toast(data.entered ? (this.t.saved || 'Running cost saved') : (this.t.cleared || 'Running cost cleared'), 'ok');
                        await this.loadSheet();
                    } catch (e) {
                        this.toast(e.message, 'error');
                    } finally {
                        this.saving = false;
                    }
                },

                async clearDay() {
                    if (!window.confirm(this.t.confirm || 'Clear the running cost for this day?')) { return; }

                    try {
                        await E.request('/api/restaurant/sheet', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': csrf(), Accept: 'application/json' },
                            body: { outlet_id: this.outletId, date: this.date, note: '', lines: [] }
                        });
                        this.lines = [];
                        this.entered = false;
                        this.monthTotal = Number(await this.fetchMonthTotal());
                        this.toast(this.t.cleared || 'Running cost cleared', 'ok');
                    } catch (e) {
                        this.toast(e.message, 'error');
                    }
                },

                async fetchMonthTotal() {
                    try {
                        const data = await E.request('/api/restaurant/sheet?outlet_id='
                            + encodeURIComponent(this.outletId) + '&date=' + encodeURIComponent(this.date));
                        this.monthEntered = Number(data.month_entered || 0);
                        this.daySales = Number(data.day_sales || 0);
                        return Number(data.month_total || 0);
                    } catch (e) {
                        return this.monthTotal;
                    }
                },

                toast(message, kind) {
                    const root = document.querySelector('[x-data^="shell"]');
                    if (root && window.Alpine) {
                        window.Alpine.$data(root).toast(message, kind || 'ok');
                    }
                }
            };
        });
    });
})();