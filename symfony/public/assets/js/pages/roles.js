/**
 * roles.js — the role editor on Settings → Roles (F1.3).
 *
 * The list is server-rendered and has no write of its own. The modal owns the
 * matrix: a ticked box is a canonical permission key, and the server keeps only
 * the keys the catalogue knows, so nothing here can grant an invented one.
 *
 * Delete asks first — it is the only irreversible action on the screen — and a
 * role that still has users on it comes back as a refusal from the server rather
 * than being quietly removed.
 */
(function () {
    'use strict';

    const A = window.APP || {};

    function toast(message, kind) {
        const root = document.querySelector('[x-data^="shell"]');

        if (root && window.Alpine) {
            try {
                window.Alpine.$data(root).toast(message, kind || 'ok');
            } catch (e) { /* print windows have no shell */ }
        }
    }

    document.addEventListener('alpine:init', function () {
        Alpine.data('rolesPage', function (options) {
            const opts = options || {};

            return {
                open: false,
                editingId: null,
                usersUsing: 0,
                saving: false,
                error: '',
                form: { name: '', description: '', permissions: [] },

                openCreate() {
                    this.editingId = null;
                    this.usersUsing = 0;
                    this.error = '';
                    this.form = { name: '', description: '', permissions: [] };
                    this.open = true;
                },

                openEdit(id, name, description, permissions, usersUsing) {
                    this.editingId = Number(id) || null;
                    this.usersUsing = Number(usersUsing) || 0;
                    this.error = '';
                    this.form = {
                        name: name || '',
                        description: description || '',
                        permissions: (permissions || []).slice()
                    };
                    this.open = true;
                },

                close() {
                    this.open = false;
                    this.saving = false;
                    this.error = '';
                },

                async save() {
                    if (this.saving) {
                        return;
                    }

                    this.error = '';

                    if (String(this.form.name || '').trim() === '') {
                        this.error = (A.strings && A.strings.role_enter_name)
                            ? A.strings.role_enter_name
                            : 'Enter a name for the role.';

                        return;
                    }

                    const url = this.editingId
                        ? '/api/roles/' + encodeURIComponent(this.editingId)
                        : '/api/roles';

                    this.saving = true;

                    try {
                        const res = await window.App.requestEnvelope(url, {
                            method: 'POST',
                            headers: { 'X-CSRF-Token': A.csrf || '' },
                            body: {
                                name: this.form.name,
                                description: this.form.description,
                                permissions: this.form.permissions
                            }
                        });

                        toast(res.message || 'Saved.', 'ok');
                        window.location.href = '/setting/roles';
                    } catch (e) {
                        this.error = e.message || 'Error';
                    } finally {
                        this.saving = false;
                    }
                },

                async remove(id, name) {
                    const word = (A.strings && A.strings.delete_role) ? A.strings.delete_role : 'Delete';

                    if (!confirm(word + ' "' + name + '"?')) {
                        return;
                    }

                    try {
                        const res = await window.App.requestEnvelope('/api/roles/' + encodeURIComponent(id), {
                            method: 'DELETE',
                            headers: { 'X-CSRF-Token': A.csrf || '' }
                        });

                        toast(res.message || 'Deleted.', 'ok');
                        window.location.href = '/setting/roles';
                    } catch (e) {
                        toast(e.message || 'Error', 'error');
                    }
                }
            };
        });
    });
})();
