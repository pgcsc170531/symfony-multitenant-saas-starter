/**
 * pos-offline.js — the POS devices screen (F4.3).
 *
 * Rename / retire / restore a till through POST /pos/device_save. The pending
 * queue screen uses the existing engine (assets/js/pos-offline.js from the
 * legacy assets tree) directly, so this file only carries the device actions.
 */
(function () {
    'use strict';

    const A = window.APP || {};

    function toast(message, kind) {
        const root = document.querySelector('[x-data^="shell"]');

        if (root && window.Alpine) {
            try {
                window.Alpine.$data(root).toast(message, kind || 'ok');
            } catch (e) { /* shell not on the page */ }
        }
    }

    document.addEventListener('alpine:init', function () {
        Alpine.data('deviceList', function () {
            return {
                busy: false,
                modal: null,
                label: '',
                note: '',
                csrf: A.csrf || '',

                openRename(d) {
                    this.modal = { id: d.id, action: 'rename' };
                    this.label = d.device_label || '';
                },
                openRetire(d) {
                    this.modal = { id: d.id, action: 'retire' };
                    this.note = '';
                },
                close() {
                    this.modal = null;
                },
                async post(body) {
                    return window.App.requestEnvelope('/pos/device_save', {
                        method: 'POST',
                        headers: { 'X-CSRF-Token': this.csrf },
                        body: body
                    });
                },
                async save() {
                    if (!this.modal || this.busy) { return; }
                    this.busy = true;

                    try {
                        const body = { id: this.modal.id, action: this.modal.action };
                        if (this.modal.action === 'rename') { body.label = this.label; } else { body.note = this.note; }

                        await this.post(body);
                        window.location.reload();
                    } catch (e) {
                        toast((e && e.message) || 'Error', 'error');
                    } finally {
                        this.busy = false;
                    }
                },
                async revive(d) {
                    if (this.busy) { return; }
                    this.busy = true;

                    try {
                        await this.post({ id: d.id, action: 'revive' });
                        window.location.reload();
                    } catch (e) {
                        toast((e && e.message) || 'Error', 'error');
                    } finally {
                        this.busy = false;
                    }
                }
            };
        });
    });
})();