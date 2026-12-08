<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Businesses list (landlord tier, stage S4).
 *
 * @var array  $tenants
 * @var array  $plans
 * @var string $q
 * @var string $status
 * @var array  $statuses
 */
$pill = array(
    'active'       => 'bg-emerald-50 text-emerald-700',
    'suspended'    => 'bg-amber-50 text-amber-700',
    'requested'    => 'bg-gray-100 text-gray-600',
    'provisioning' => 'bg-sky-50 text-sky-700',
    'failed'       => 'bg-red-50 text-red-700',
    'closed'       => 'bg-gray-100 text-gray-500',
);
?>
<div x-data="tenantsPage()">

    <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <form method="get" action="<?php echo base_url('landlord/tenants'); ?>" class="flex flex-wrap items-end gap-2">
            <div>
                <label class="mb-1 block text-xs text-gray-500" for="q">Search</label>
                <input id="q" name="q" value="<?php echo htmlspecialchars($q, ENT_QUOTES, 'UTF-8'); ?>"
                       placeholder="Name, address or host"
                       class="w-56 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
            </div>
            <div>
                <label class="mb-1 block text-xs text-gray-500" for="status">Status</label>
                <select id="status" name="status"
                        class="rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
                    <option value="">All</option>
                    <?php foreach ($statuses as $s): ?>
                        <option value="<?php echo $s; ?>"<?php echo ($status === $s) ? ' selected' : ''; ?>><?php echo $s; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="rounded-lg border border-gray-200 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">Filter</button>
        </form>

        <button type="button" @click="openCreate()"
                class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700">
            Register business
        </button>
    </div>

    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white">
        <?php if (empty($tenants)): ?>
            <p class="px-5 py-10 text-center text-sm text-gray-500">No business matches this filter.</p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-left text-xs uppercase tracking-wide text-gray-400">
                            <th class="px-5 py-3 font-medium">Business</th>
                            <th class="px-5 py-3 font-medium">Address</th>
                            <th class="px-5 py-3 font-medium">Plan</th>
                            <th class="px-5 py-3 font-medium">Period ends</th>
                            <th class="px-5 py-3 font-medium">Status</th>
                            <th class="px-5 py-3 font-medium text-right">Open</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php foreach ($tenants as $t): ?>
                            <tr class="hover:bg-gray-50">
                                <td class="px-5 py-3">
                                    <a href="<?php echo base_url('landlord/tenant/' . (int) $t->id); ?>" class="font-medium hover:underline">
                                        <?php echo htmlspecialchars($t->name, ENT_QUOTES, 'UTF-8'); ?>
                                    </a>
                                    <span class="block text-xs text-gray-400">
                                        <?php echo htmlspecialchars($t->tenant_key, ENT_QUOTES, 'UTF-8'); ?>
                                        &middot; <?php echo htmlspecialchars($t->db_name, ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-gray-600">
                                    <?php echo empty($t->primary_host)
                                        ? '<span class="text-gray-400">—</span>'
                                        : htmlspecialchars($t->primary_host, ENT_QUOTES, 'UTF-8'); ?>
                                </td>
                                <td class="px-5 py-3 text-gray-600">
                                    <?php echo empty($t->plan_name)
                                        ? '<span class="text-gray-400">No plan</span>'
                                        : htmlspecialchars($t->plan_name, ENT_QUOTES, 'UTF-8'); ?>
                                </td>
                                <td class="px-5 py-3 text-gray-600">
                                    <?php echo empty($t->period_end)
                                        ? '<span class="text-gray-400">—</span>'
                                        : htmlspecialchars($t->period_end, ENT_QUOTES, 'UTF-8'); ?>
                                </td>
                                <td class="px-5 py-3">
                                    <span class="rounded-full px-2.5 py-1 text-xs <?php echo isset($pill[$t->status]) ? $pill[$t->status] : 'bg-gray-100 text-gray-600'; ?>">
                                        <?php echo htmlspecialchars($t->status, ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                    <?php if ((int) $t->unpaid_invoices > 0): ?>
                                        <span class="ml-1 whitespace-nowrap rounded-full bg-red-50 px-2 py-1 text-xs text-red-700">
                                            <?php echo (int) $t->unpaid_invoices; ?> unpaid
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-5 py-3 text-right">
                                    <a href="<?php echo base_url('landlord/tenant/' . (int) $t->id); ?>"
                                       class="rounded-lg border border-gray-200 px-3 py-1.5 text-xs text-gray-700 hover:bg-white">Detail</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <!-- Register business (stage S4: the row must exist before the S5 worker) -->
    <div x-show="createOpen" x-cloak class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-gray-900/40 p-4">
        <div class="mt-10 w-full max-w-lg rounded-xl border border-gray-200 bg-white p-6 shadow-xl" @keydown.escape.window="createOpen = false">
            <div class="mb-4 flex items-start justify-between">
                <div>
                    <h2 class="text-base font-semibold">Register a business</h2>
                    <p class="mt-1 text-sm text-gray-500">
                        This creates the registry row only. The database is created by the provisioning worker;
                        until then the business has no data and cannot be reached.
                    </p>
                </div>
                <button type="button" @click="createOpen = false" class="text-gray-400 hover:text-gray-600">&times;</button>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-xs text-gray-500">Business name</label>
                    <input x-model="form.name" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
                </div>
                <div>
                    <label class="mb-1 block text-xs text-gray-500">Address key (host subdomain)</label>
                    <input x-model="form.tenant_key" placeholder="acme" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
                    <p class="mt-1 text-xs text-gray-400">Becomes <span x-text="form.tenant_key || 'acme'"></span>.&lt;base domain&gt;</p>
                </div>
                <div>
                    <label class="mb-1 block text-xs text-gray-500">Plan</label>
                    <select x-model="form.plan_id" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
                        <option value="0">No plan yet</option>
                        <?php foreach ($plans as $plan): ?>
                            <option value="<?php echo (int) $plan->id; ?>"><?php echo htmlspecialchars($plan->name, ENT_QUOTES, 'UTF-8'); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs text-gray-500">Contact name</label>
                    <input x-model="form.contact_name" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
                </div>
                <div>
                    <label class="mb-1 block text-xs text-gray-500">Contact email</label>
                    <input x-model="form.contact_email" type="email" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
                </div>
                <div>
                    <label class="mb-1 block text-xs text-gray-500">Contact phone</label>
                    <input x-model="form.contact_phone" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-xs text-gray-500">Notes</label>
                    <textarea x-model="form.notes" rows="2" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none"></textarea>
                </div>
            </div>

            <div class="mt-5 flex items-center justify-end gap-2">
                <button type="button" @click="createOpen = false" class="rounded-lg border border-gray-200 px-4 py-2 text-sm text-gray-600 hover:bg-gray-50">Cancel</button>
                <button type="button" @click="create()" :disabled="busy"
                        class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700 disabled:opacity-50">
                    <span x-show="!busy">Register</span>
                    <span x-show="busy" x-cloak>Registering…</span>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
    function tenantsPage() {
        return {
            createOpen: false,
            busy: false,
            form: {
                name: '',
                tenant_key: '',
                plan_id: 0,
                contact_name: '',
                contact_email: '',
                contact_phone: '',
                notes: ''
            },
            openCreate() {
                this.createOpen = true;
            },
            async create() {
                this.busy = true;

                try {
                    const data = await Kyahi.postJSON('<?php echo base_url('landlord/tenants/create'); ?>', this.form);

                    if (data.success) {
                        Kyahi.alertAndGo('success', data.message, data.redirect);
                        return;
                    }

                    Kyahi.alert('error', data.message || 'Could not register the business.');
                } catch (e) {
                    Kyahi.alert('error', 'Could not reach the server.');
                }

                this.busy = false;
            }
        };
    }
</script>
