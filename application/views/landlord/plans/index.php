<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Plan catalogue (landlord tier, stage S4).
 *
 * Editing here changes the sell price for new subscriptions only. A tenant's
 * existing period keeps the price on its own subscription snapshot.
 *
 * @var array $plans
 */
$money = function ($value) {
    return SP_PLATFORM_CURRENCY . number_format((float) $value, 2);
};
?>
<div x-data="plansPage()">

    <div class="mb-4 flex items-center justify-between">
        <p class="text-sm text-gray-500"><?php echo count($plans); ?> plan(s) in the catalogue.</p>
        <button type="button" @click="openCreate()"
                class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700">New plan</button>
    </div>

    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white">
        <?php if (empty($plans)): ?>
            <p class="px-5 py-10 text-center text-sm text-gray-500">No plan yet. A tenant cannot be billed until one exists.</p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-left text-xs uppercase tracking-wide text-gray-400">
                            <th class="px-5 py-3 font-medium">Plan</th>
                            <th class="px-5 py-3 font-medium">Monthly</th>
                            <th class="px-5 py-3 font-medium">Yearly</th>
                            <th class="px-5 py-3 font-medium">Limits</th>
                            <th class="px-5 py-3 font-medium">Businesses</th>
                            <th class="px-5 py-3 font-medium">Status</th>
                            <th class="px-5 py-3 font-medium text-right">Edit</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php foreach ($plans as $plan): ?>
                            <tr class="hover:bg-gray-50">
                                <td class="px-5 py-3">
                                    <span class="font-medium"><?php echo htmlspecialchars($plan->name, ENT_QUOTES, 'UTF-8'); ?></span>
                                    <span class="block font-mono text-xs text-gray-400"><?php echo htmlspecialchars($plan->code, ENT_QUOTES, 'UTF-8'); ?></span>
                                </td>
                                <td class="px-5 py-3 text-gray-600"><?php echo $money($plan->price_monthly); ?></td>
                                <td class="px-5 py-3 text-gray-600"><?php echo $money($plan->price_yearly); ?></td>
                                <td class="px-5 py-3 text-xs text-gray-500">
                                    <?php echo (int) $plan->max_users; ?> users &middot;
                                    <?php echo (int) $plan->max_outlets; ?> outlet(s) &middot;
                                    <?php echo (int) $plan->max_products === 0 ? 'unlimited' : (int) $plan->max_products; ?> products
                                </td>
                                <td class="px-5 py-3 text-gray-600"><?php echo (int) $plan->tenants_on_plan; ?></td>
                                <td class="px-5 py-3">
                                    <span class="rounded-full px-2.5 py-1 text-xs <?php echo ((int) $plan->status === 1)
                                        ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-100 text-gray-500'; ?>">
                                        <?php echo ((int) $plan->status === 1) ? 'active' : 'hidden'; ?>
                                    </span>
                                </td>
                                <td class="px-5 py-3 text-right">
                                    <button type="button" @click='openEdit(<?php echo json_encode(array(
                                        "id" => (int) $plan->id,
                                        "code" => $plan->code,
                                        "name" => $plan->name,
                                        "price_monthly" => $plan->price_monthly,
                                        "price_yearly" => $plan->price_yearly,
                                        "max_users" => (int) $plan->max_users,
                                        "max_outlets" => (int) $plan->max_outlets,
                                        "max_products" => (int) $plan->max_products,
                                        "features" => (string) $plan->features,
                                        "status" => (int) $plan->status,
                                    ), JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'
                                            class="rounded-lg border border-gray-200 px-3 py-1.5 text-xs text-gray-700 hover:bg-white">Edit</button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div x-show="modalOpen" x-cloak class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-gray-900/40 p-4">
        <div class="mt-10 w-full max-w-lg rounded-xl border border-gray-200 bg-white p-6 shadow-xl" @keydown.escape.window="modalOpen = false">
            <h2 class="text-base font-semibold" x-text="form.id ? 'Edit plan' : 'New plan'"></h2>

            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-xs text-gray-500">Name</label>
                    <input x-model="form.name" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
                </div>
                <div>
                    <label class="mb-1 block text-xs text-gray-500">Code</label>
                    <input x-model="form.code" placeholder="standard" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
                </div>
                <div>
                    <label class="mb-1 block text-xs text-gray-500">Monthly price</label>
                    <input x-model="form.price_monthly" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
                </div>
                <div>
                    <label class="mb-1 block text-xs text-gray-500">Yearly price</label>
                    <input x-model="form.price_yearly" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
                </div>
                <div>
                    <label class="mb-1 block text-xs text-gray-500">Max users</label>
                    <input x-model.number="form.max_users" type="number" min="0" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
                </div>
                <div>
                    <label class="mb-1 block text-xs text-gray-500">Max outlets</label>
                    <input x-model.number="form.max_outlets" type="number" min="0" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
                </div>
                <div>
                    <label class="mb-1 block text-xs text-gray-500">Max products (0 = unlimited)</label>
                    <input x-model.number="form.max_products" type="number" min="0" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
                </div>
                <div>
                    <label class="mb-1 block text-xs text-gray-500">Status</label>
                    <select x-model.number="form.status" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
                        <option :value="1">Active</option>
                        <option :value="0">Hidden</option>
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-xs text-gray-500">Features (comma separated)</label>
                    <input x-model="form.features" placeholder="pos,inventory,reports"
                           class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
                </div>
            </div>

            <div class="mt-5 flex justify-end gap-2">
                <button type="button" @click="modalOpen = false" class="rounded-lg border border-gray-200 px-4 py-2 text-sm text-gray-600 hover:bg-gray-50">Cancel</button>
                <button type="button" @click="save()" :disabled="busy"
                        class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700 disabled:opacity-50">Save</button>
            </div>
        </div>
    </div>
</div>

<script>
    function blankPlan() {
        return {
            id: 0, code: '', name: '', price_monthly: '0.00', price_yearly: '0.00',
            max_users: 5, max_outlets: 1, max_products: 500, features: '', status: 1
        };
    }

    function plansPage() {
        return {
            modalOpen: false,
            busy: false,
            form: blankPlan(),
            openCreate() {
                this.form = blankPlan();
                this.modalOpen = true;
            },
            openEdit(plan) {
                this.form = plan;
                this.modalOpen = true;
            },
            async save() {
                this.busy = true;

                try {
                    const data = await Kyahi.postJSON('<?php echo base_url('landlord/plans/save'); ?>', this.form);

                    if (data.success) {
                        Kyahi.alertAndReload('success', data.message);
                        return;
                    }

                    Kyahi.alert('error', data.message || 'Could not save the plan.');
                } catch (e) {
                    Kyahi.alert('error', 'Could not reach the server.');
                }

                this.busy = false;
            }
        };
    }
</script>
