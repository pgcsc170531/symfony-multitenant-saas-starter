/**
 * dashboard-list.js — the dashboard's four "view all" lists
 * (templates/dashboard_list.html.twig; CI3 `views/dashboard_list.php`).
 *
 * One Alpine component, `dashList()`, ported verbatim from the legacy inline
 * script: client-side search over the rows the controller already rendered
 * (every whitespace-separated word must appear somewhere in the row), and —
 * when the operator may edit products — a row click that opens the shared
 * "Edit product" modal (`products.js`, `[data-product-editor]`).
 */
(function () {
    'use strict';

    document.addEventListener('alpine:init', function () {
        Alpine.data('dashList', function () {
            return {
                rows: [],
                editable: false,
                term: '',

                init() {
                    try {
                        this.rows = JSON.parse(this.$el.getAttribute('data-rows') || '[]') || [];
                    } catch (e) {
                        this.rows = [];
                    }

                    this.editable = this.$el.getAttribute('data-editable') === '1';
                },

                matches(row) {
                    const t = String(this.term || '').toLowerCase().trim();

                    if (!t) { return true; }

                    const hay = (String(row.code || '') + ' ' + (row.cells || []).join(' ')).toLowerCase();
                    const tokens = t.split(/\s+/);

                    for (let i = 0; i < tokens.length; i++) {
                        if (tokens[i] && hay.indexOf(tokens[i]) === -1) { return false; }
                    }

                    return true;
                },

                filtered() {
                    const self = this;

                    return this.rows.filter(function (r) { return self.matches(r); });
                },

                clickable(row) {
                    return this.editable && row && row.code;
                },

                open(row) {
                    if (!this.clickable(row)) { return; }

                    const modal = document.querySelector('[data-product-editor]');

                    if (modal && window.Alpine) {
                        window.Alpine.$data(modal).openEdit(row.code);
                    }
                },

                /** The modal fired `product-saved`: the list must show the new values. */
                onSaved() {
                    setTimeout(function () { window.location.reload(); }, 2000);
                }
            };
        });
    });
})();
