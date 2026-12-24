/**
 * gate.js — the subscription gate component.
 *
 * A read-only shop can look, not write. When a write is refused, `api.js`
 * dispatches `sp:subscription-required` and throws a silent error, so the screen
 * that made the call shows nothing of its own and the operator sees exactly one
 * thing: the centred dialog (templates/shell/_subscription_gate.html.twig) with
 * the way out — renew.
 *
 * Loaded by BOTH layouts (the shell and the till's own `pos/layout`): the rule
 * is the same whichever screen hits it. A plain window function, like
 * `shell()`: this file loads before Alpine and the component is picked up by
 * name when Alpine boots.
 */
(function () {
    'use strict';

    window.subscriptionGate = function subscriptionGate() {
        return {
            open: false,
            url: '/subscription',

            init() {
                window.addEventListener('sp:subscription-required', (event) => {
                    const meta = (event && event.detail) || {};
                    this.url = meta.subscribe_url || this.url;
                    this.open = true;
                });
            },

            close() {
                this.open = false;
            }
        };
    };
})();
