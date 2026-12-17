/**
 * Gift cards — F5.1 (list + add).
 *
 * The API follows the standard envelope: create/delete call the JSON endpoints,
 * which redirect to the list on success (handled by window.App.request).
 */
(function () {
    'use strict';

    const E = window.App;

    function csrf() {
        const app = window.APP || {};

        return app.csrf || '';
    }

    function toast(message, kind) {
        const root = document.querySelector('[x-data^="shell"]');

        if (root && window.Alpine) {
            try {
                window.Alpine.$data(root).toast(message, kind || 'ok');
                return;
            } catch (e) { /* fall through */ }
        }

        if (message) { window.alert(message); }
    }

    document.addEventListener('alpine:init', function () {
        Alpine.data('giftCardList', function () {
            return {
                async remove(id, number) {
                    if (!window.confirm('Delete gift card ' + number + '?')) { return; }

                    try {
                        await E.request('/api/gift-cards/' + id, {
                            method: 'DELETE',
                            headers: { 'X-CSRF-Token': csrf(), Accept: 'application/json' }
                        });
                        window.location.reload();
                    } catch (e) {
                        toast(e.message, 'error');
                    }
                }
            };
        });

        Alpine.data('giftCardForm', function () {
            return {
                form: { gift_card_number: '', value: '', expiry_date: '' },
                saving: false,
                error: '',

                generate() {
                    const digits = Array.from({ length: 16 }, () => Math.floor(Math.random() * 10)).join('');
                    this.form.gift_card_number = digits.replace(/(.{4})/g, '$1 ').trim();
                },

                async submit() {
                    if (this.saving) { return; }

                    this.saving = true;
                    this.error = '';

                    try {
                        await E.request('/api/gift-cards', {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': csrf(), Accept: 'application/json' },
                            body: {
                                gift_card_number: this.form.gift_card_number,
                                value: this.form.value,
                                expiry_date: this.form.expiry_date
                            }
                        });
                        window.location.href = '/gift_card/list_gift_card';
                    } catch (e) {
                        this.error = e.message;
                    } finally {
                        this.saving = false;
                    }
                }
            };
        });
    });
})();