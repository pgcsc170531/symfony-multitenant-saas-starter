<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * One business (landlord tier, stage S4).
 *
 * Read: plan and period, domain(s), a read-only health probe, invoices,
 * subscription history, audit trail.
 * Write: suspend / resume / close, contact details, hostname, renew, invoice,
 * record a bank transfer. Every write posts JSON and is audited.
 *
 * @var object $tenant
 * @var array  $domains
 * @var array  $subscriptions
 * @var object|null $current
 * @var array  $invoices
 * @var object|null $open_invoice
 * @var array  $audit
 * @var array  $plans
 * @var array  $health
 */
$money = function ($value) {
    return SP_PLATFORM_CURRENCY . number_format((float) $value, 2);
};

$pill = array(
    'active'       => 'bg-emerald-50 text-emerald-700',
    'suspended'    => 'bg-amber-50 text-amber-700',
    'requested'    => 'bg-gray-100 text-gray-600',
    'provisioning' => 'bg-sky-50 text-sky-700',
    'failed'       => 'bg-red-50 text-red-700',
    'closed'       => 'bg-gray-100 text-gray-500',
);

$invoice_pill = array(
    'issued' => 'bg-amber-50 text-amber-700',
    'paid'   => 'bg-emerald-50 text-emerald-700',
    'void'   => 'bg-gray-100 text-gray-500',
);

// The paid-through date is the latest END of a settled term. It is separate
// from the agreement in play: an unpaid renewal sits on top of a term that is
// already paid, and the page must not make it look as if cover had stopped.
$paid_through = null;
foreach ($subscriptions as $sub_row) {
    if (in_array($sub_row->status, array('active', 'trialing'), true) && !empty($sub_row->period_end)) {
        if ($paid_through === null || $sub_row->period_end > $paid_through) {
            $paid_through = $sub_row->period_end;
        }
    }
}
?>
<div x-data="tenantPage()">

    <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <a href="<?php echo base_url('landlord/tenants'); ?>" class="text-xs text-gray-500 hover:text-gray-800">&larr; All businesses</a>
            <h2 class="mt-1 text-xl font-semibold"><?php echo htmlspecialchars($tenant->name, ENT_QUOTES, 'UTF-8'); ?></h2>
            <p class="mt-1 text-sm text-gray-500">
                <span class="font-mono text-xs"><?php echo htmlspecialchars($tenant->tenant_key, ENT_QUOTES, 'UTF-8'); ?></span>
                &middot; database <span class="font-mono text-xs"><?php echo htmlspecialchars($tenant->db_name, ENT_QUOTES, 'UTF-8'); ?></span>
                &middot;
                <span class="rounded-full px-2.5 py-1 text-xs <?php echo isset($pill[$tenant->status]) ? $pill[$tenant->status] : 'bg-gray-100 text-gray-600'; ?>">
                    <?php echo htmlspecialchars($tenant->status, ENT_QUOTES, 'UTF-8'); ?>
                </span>
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            <?php if ($tenant->status === 'suspended' || $tenant->status === 'failed'): ?>
                <button type="button" @click="send('<?php echo base_url('landlord/tenants/resume/' . (int) $tenant->id); ?>', {})" :disabled="busy"
                        class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700 disabled:opacity-50">Resume</button>
            <?php elseif ($tenant->status !== 'closed'): ?>
                <button type="button" @click="suspend()" :disabled="busy"
                        class="rounded-lg border border-amber-300 px-4 py-2 text-sm font-medium text-amber-800 hover:bg-amber-50 disabled:opacity-50">Suspend</button>
            <?php endif; ?>

            <?php if ($tenant->status !== 'closed'): ?>
                <button type="button" @click="renewOpen = true"
                        class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700">Sell period / renew</button>
                <button type="button" @click="closeOpen = true"
                        class="rounded-lg border border-gray-200 px-4 py-2 text-sm text-gray-600 hover:bg-gray-50">Close</button>
            <?php endif; ?>
        </div>
    </div>

    <div class="grid gap-4 lg:grid-cols-3">

        <!-- Plan and period -->
        <section class="min-w-0 rounded-xl border border-gray-200 bg-white p-5 lg:col-span-2">
            <h3 class="mb-3 text-sm font-semibold">Plan &amp; period</h3>

            <p class="mb-3 text-xs text-gray-500">
                Paid through:
                <?php if (empty($paid_through)): ?>
                    <span class="font-medium text-amber-700">nothing yet</span>
                <?php else: ?>
                    <span class="font-medium text-gray-700"><?php echo htmlspecialchars($paid_through, ENT_QUOTES, 'UTF-8'); ?></span>
                <?php endif; ?>
            </p>

            <?php if (empty($current)): ?>
                <p class="text-sm text-gray-500">No agreement. Selling a period opens one (price snapshot) and raises its invoice.</p>
            <?php else: ?>
                <dl class="grid gap-3 text-sm sm:grid-cols-4">
                    <div>
                        <dt class="text-xs text-gray-400">Plan</dt>
                        <dd class="font-medium"><?php echo htmlspecialchars($current->plan_name, ENT_QUOTES, 'UTF-8'); ?></dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-400">Price at sale</dt>
                        <dd class="font-medium"><?php echo $money($current->price_snapshot); ?></dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-400">Cycle</dt>
                        <dd class="font-medium"><?php echo htmlspecialchars($current->billing_cycle, ENT_QUOTES, 'UTF-8'); ?></dd>
                    </div>
                    <div>
                        <dt class="text-xs text-gray-400">Commercial status</dt>
                        <dd class="font-medium"><?php echo htmlspecialchars($current->status, ENT_QUOTES, 'UTF-8'); ?></dd>
                    </div>
                </dl>

                <?php if (empty($current->period_start) || empty($current->period_end)): ?>
                    <p class="mt-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
                        Not started. The term begins when the payment is recorded, not when the invoice is issued —
                        so an unpaid invoice never eats into the days the customer is buying.
                    </p>
                <?php else: ?>
                    <p class="mt-3 text-xs text-gray-400">
                        Paid term: <?php echo htmlspecialchars($current->period_start, ENT_QUOTES, 'UTF-8'); ?>
                        to <?php echo htmlspecialchars($current->period_end, ENT_QUOTES, 'UTF-8'); ?>
                        &middot; grace <?php echo (int) $current->grace_days; ?> days
                    </p>
                <?php endif; ?>
            <?php endif; ?>

            <h4 class="mb-2 mt-5 text-xs uppercase tracking-wide text-gray-400">Subscription history</h4>
            <?php if (empty($subscriptions)): ?>
                <p class="text-sm text-gray-500">None yet.</p>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[32rem] text-sm">
                        <thead>
                            <tr class="text-left text-xs uppercase tracking-wide text-gray-400">
                                <th class="whitespace-nowrap py-2 pr-3 font-medium">Period</th>
                                <th class="whitespace-nowrap py-2 pr-3 font-medium">Plan</th>
                                <th class="whitespace-nowrap py-2 pr-3 font-medium">Cycle</th>
                                <th class="whitespace-nowrap py-2 pr-3 font-medium">Price</th>
                                <th class="whitespace-nowrap py-2 font-medium">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <?php foreach ($subscriptions as $sub): ?>
                                <tr>
                                    <td class="whitespace-nowrap py-2 pr-3 text-gray-600">
                                        <?php if (empty($sub->period_start) || empty($sub->period_end)): ?>
                                            <span class="text-amber-700">on payment</span>
                                        <?php else: ?>
                                            <?php echo htmlspecialchars($sub->period_start, ENT_QUOTES, 'UTF-8'); ?>
                                            &rarr; <?php echo htmlspecialchars($sub->period_end, ENT_QUOTES, 'UTF-8'); ?>
                                        <?php endif; ?>
                                    </td>
                                    <td class="whitespace-nowrap py-2 pr-3 text-gray-600"><?php echo htmlspecialchars($sub->plan_name, ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td class="whitespace-nowrap py-2 pr-3 text-gray-600"><?php echo htmlspecialchars($sub->billing_cycle, ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td class="whitespace-nowrap py-2 pr-3 text-gray-600"><?php echo $money($sub->price_snapshot); ?></td>
                                    <td class="whitespace-nowrap py-2 text-gray-600"><?php echo htmlspecialchars($sub->status, ENT_QUOTES, 'UTF-8'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <!-- Health -->
        <section class="min-w-0 rounded-xl border border-gray-200 bg-white p-5">
            <h3 class="mb-3 text-sm font-semibold">Health (read-only)</h3>

            <?php if ($health['ok']): ?>
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between"><dt class="text-gray-500">Products</dt><dd class="font-medium"><?php echo (int) $health['products']; ?></dd></div>
                    <div class="flex justify-between"><dt class="text-gray-500">Customers</dt><dd class="font-medium"><?php echo (int) $health['customers']; ?></dd></div>
                    <div class="flex justify-between"><dt class="text-gray-500">Orders</dt><dd class="font-medium"><?php echo (int) $health['orders']; ?></dd></div>
                    <div class="flex justify-between">
                        <dt class="text-gray-500">Last sale</dt>
                        <dd class="font-medium"><?php echo empty($health['last_sale']) ? '—' : htmlspecialchars($health['last_sale'], ENT_QUOTES, 'UTF-8'); ?></dd>
                    </div>
                </dl>
            <?php else: ?>
                <p class="text-sm text-amber-700"><?php echo htmlspecialchars($health['message'], ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>

            <p class="mt-3 text-xs text-gray-400">
                The console never opens the business app and never impersonates a user. This probe only reads four numbers.
            </p>
        </section>

        <!-- Provisioning queue + step log (S5 worker writes the log) -->
        <section class="min-w-0 rounded-xl border border-gray-200 bg-white p-5">
            <h3 class="mb-3 text-sm font-semibold">Provisioning</h3>

            <?php if (empty($queue)): ?>
                <p class="text-sm text-gray-500">No provisioning job. A business registered through the console is queued automatically.</p>
            <?php else: ?>
                <p class="text-sm">
                    Job #<?php echo (int) $queue->id; ?> &middot;
                    <span class="rounded-full px-2.5 py-1 text-xs <?php echo ($queue->status === 'failed')
                        ? 'bg-red-50 text-red-700'
                        : (($queue->status === 'completed') ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-100 text-gray-600'); ?>">
                        <?php echo htmlspecialchars($queue->status, ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                </p>
                <p class="mt-1 text-xs text-gray-400">
                    attempts: <?php echo (int) $queue->attempts; ?>
                    <?php if (!empty($queue->last_error)): ?>
                        &middot; last error: <?php echo htmlspecialchars($queue->last_error, ENT_QUOTES, 'UTF-8'); ?>
                    <?php endif; ?>
                </p>
            <?php endif; ?>

            <?php if (!empty($provisioning)): ?>
                <ol class="mt-4 space-y-2 border-l border-gray-200 pl-4 text-xs">
                    <?php foreach ($provisioning as $step): ?>
                        <li>
                            <span class="font-mono font-medium"><?php echo htmlspecialchars($step->step, ENT_QUOTES, 'UTF-8'); ?></span>
                            <span class="<?php echo ($step->status === 'failed') ? 'text-red-600' : 'text-gray-500'; ?>">
                                <?php echo htmlspecialchars($step->status, ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                            <?php if ($step->duration_ms !== null): ?>
                                <span class="text-gray-400">(<?php echo (int) $step->duration_ms; ?> ms)</span>
                            <?php endif; ?>
                            <?php if (!empty($step->message)): ?>
                                <span class="block text-gray-400"><?php echo htmlspecialchars($step->message, ENT_QUOTES, 'UTF-8'); ?></span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ol>
            <?php endif; ?>

            <p class="mt-3 text-xs text-gray-400">
                Provisioning runs in the worker (stage S5). This page observes it; it never creates a database itself.
            </p>
        </section>

        <!-- Contact -->
        <section class="min-w-0 rounded-xl border border-gray-200 bg-white p-5" x-data="{ open: false }">
            <div class="mb-3 flex items-center justify-between">
                <h3 class="text-sm font-semibold">Business details</h3>
                <button type="button" @click="open = !open" class="text-xs text-gray-500 hover:text-gray-800" x-text="open ? 'Cancel' : 'Edit'"></button>
            </div>

            <div x-show="!open" class="space-y-1 text-sm">
                <p class="text-gray-600"><?php echo $tenant->contact_name !== null && $tenant->contact_name !== '' ? htmlspecialchars($tenant->contact_name, ENT_QUOTES, 'UTF-8') : '<span class="text-gray-400">No contact name</span>'; ?></p>
                <p class="text-gray-600"><?php echo $tenant->contact_email !== null && $tenant->contact_email !== '' ? htmlspecialchars($tenant->contact_email, ENT_QUOTES, 'UTF-8') : '<span class="text-gray-400">No contact email</span>'; ?></p>
                <p class="text-gray-600"><?php echo $tenant->contact_phone !== null && $tenant->contact_phone !== '' ? htmlspecialchars($tenant->contact_phone, ENT_QUOTES, 'UTF-8') : '<span class="text-gray-400">No contact phone</span>'; ?></p>
                <?php if (!empty($tenant->notes)): ?>
                    <p class="mt-2 whitespace-pre-line text-xs text-gray-500"><?php echo htmlspecialchars($tenant->notes, ENT_QUOTES, 'UTF-8'); ?></p>
                <?php endif; ?>
            </div>

            <div x-show="open" x-cloak class="space-y-2">
                <input x-model="contact.name" placeholder="Business name" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
                <input x-model="contact.contact_name" placeholder="Contact name" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
                <input x-model="contact.contact_email" type="email" placeholder="Contact email" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
                <input x-model="contact.contact_phone" placeholder="Contact phone" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
                <textarea x-model="contact.notes" rows="3" placeholder="Notes" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none"></textarea>
                <button type="button" @click="saveContact()" :disabled="busy"
                        class="w-full rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700 disabled:opacity-50">Save</button>
            </div>
        </section>

        <!-- Domains -->
        <section class="min-w-0 rounded-xl border border-gray-200 bg-white p-5">
            <h3 class="mb-3 text-sm font-semibold">Hostnames</h3>

            <?php if (empty($domains)): ?>
                <p class="text-sm text-gray-500">No hostname attached yet.</p>
            <?php else: ?>
                <ul class="mb-3 space-y-1 text-sm">
                    <?php foreach ($domains as $domain): ?>
                        <li class="flex items-center justify-between">
                            <span class="font-mono text-xs"><?php echo htmlspecialchars($domain->host, ENT_QUOTES, 'UTF-8'); ?></span>
                            <?php if ((int) $domain->is_primary === 1): ?>
                                <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600">primary</span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>

            <div class="flex gap-2">
                <input x-model="newHost" placeholder="shop.example.com"
                       class="min-w-0 flex-1 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
                <button type="button" @click="addDomain()" :disabled="busy"
                        class="rounded-lg border border-gray-200 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 disabled:opacity-50">Add</button>
            </div>
            <p class="mt-2 text-xs text-gray-400">Attaching a hostname does not change DNS or TLS; those still point at the server.</p>
        </section>

        <!-- Invoices -->
        <section class="min-w-0 rounded-xl border border-gray-200 bg-white p-5 lg:col-span-2">
            <div class="mb-3 flex items-center justify-between">
                <h3 class="text-sm font-semibold">Invoices</h3>
                <?php if (!empty($open_invoice)): ?>
                    <button type="button" @click="payOpen = true"
                            class="rounded-lg border border-gray-200 px-3 py-1.5 text-xs text-gray-700 hover:bg-gray-50">
                        Record payment
                    </button>
                <?php elseif (!empty($can_bill)): ?>
                    <button type="button" @click="send('<?php echo base_url('landlord/invoices/generate'); ?>', { tenant_id: <?php echo (int) $tenant->id; ?> })" :disabled="busy"
                            class="rounded-lg border border-gray-200 px-3 py-1.5 text-xs text-gray-700 hover:bg-gray-50 disabled:opacity-50">
                        Bill current period
                    </button>
                <?php endif; ?>
            </div>

            <?php if (empty($invoices)): ?>
                <p class="text-sm text-gray-500">No invoice yet.</p>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[40rem] text-sm">
                        <thead>
                            <tr class="text-left text-xs uppercase tracking-wide text-gray-400">
                                <th class="whitespace-nowrap py-2 pr-3 font-medium">Invoice</th>
                                <th class="whitespace-nowrap py-2 pr-3 font-medium">Total</th>
                                <th class="whitespace-nowrap py-2 pr-3 font-medium">Issued / due</th>
                                <th class="whitespace-nowrap py-2 pr-3 font-medium">Status</th>
                                <th class="whitespace-nowrap py-2 pr-3 font-medium">Reference</th>
                                <th class="py-2 font-medium text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            <?php foreach ($invoices as $inv): ?>
                                <tr>
                                    <td class="whitespace-nowrap py-2 pr-3 font-mono text-xs"><?php echo htmlspecialchars($inv->invoice_no, ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td class="whitespace-nowrap py-2 pr-3 text-gray-600"><?php echo $money($inv->total); ?></td>
                                    <td class="whitespace-nowrap py-2 pr-3 text-gray-600">
                                        <?php echo htmlspecialchars($inv->issued_date, ENT_QUOTES, 'UTF-8'); ?>
                                        <span class="text-gray-400">/ <?php echo htmlspecialchars($inv->due_date, ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php if (!empty($inv->period_start) && !empty($inv->period_end)): ?>
                                            <span class="block text-xs text-gray-400">pays <?php echo htmlspecialchars($inv->period_start, ENT_QUOTES, 'UTF-8'); ?> &rarr; <?php echo htmlspecialchars($inv->period_end, ENT_QUOTES, 'UTF-8'); ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-2 pr-3">
                                        <span class="rounded-full px-2.5 py-1 text-xs <?php echo isset($invoice_pill[$inv->status]) ? $invoice_pill[$inv->status] : 'bg-gray-100 text-gray-600'; ?>">
                                            <?php echo htmlspecialchars($inv->status, ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </td>
                                    <td class="py-2 pr-3 text-xs text-gray-500">
                                        <?php echo empty($inv->payment_reference) ? '—' : htmlspecialchars($inv->payment_reference, ENT_QUOTES, 'UTF-8'); ?>
                                    </td>
                                    <td class="py-2 text-right">
                                        <?php if ($inv->status === 'issued'): ?>
                                            <button type="button" @click="openPay(<?php echo (int) $inv->id; ?>)" :disabled="busy"
                                                    class="rounded-lg border border-gray-200 px-2.5 py-1 text-xs text-gray-700 hover:bg-gray-50">Pay</button>
                                            <button type="button" @click="send('<?php echo base_url('landlord/invoices/void'); ?>', { id: <?php echo (int) $inv->id; ?> })" :disabled="busy"
                                                    class="rounded-lg px-2.5 py-1 text-xs text-gray-500 hover:text-red-700">Void</button>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <!-- Audit -->
        <section class="min-w-0 rounded-xl border border-gray-200 bg-white p-5">
            <h3 class="mb-3 text-sm font-semibold">Audit trail</h3>

            <?php if (empty($audit)): ?>
                <p class="text-sm text-gray-500">No action recorded for this business yet.</p>
            <?php else: ?>
                <ul class="space-y-3">
                    <?php foreach ($audit as $row): ?>
                        <li>
                            <p class="text-sm font-medium"><?php echo htmlspecialchars($row->action, ENT_QUOTES, 'UTF-8'); ?></p>
                            <p class="text-xs text-gray-500"><?php echo htmlspecialchars($row->created_datetime, ENT_QUOTES, 'UTF-8'); ?></p>
                            <?php if ($row->detail !== ''): ?>
                                <p class="mt-0.5 text-xs text-gray-500"><?php echo htmlspecialchars($row->detail, ENT_QUOTES, 'UTF-8'); ?></p>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>

    <!-- Renew -->
    <div x-show="renewOpen" x-cloak class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-gray-900/40 p-4">
        <div class="mt-16 w-full max-w-sm rounded-xl border border-gray-200 bg-white p-6 shadow-xl" @keydown.escape.window="renewOpen = false">
            <h3 class="text-base font-semibold">Sell the next period</h3>
            <p class="mt-1 text-sm text-gray-500">
                A new agreement is opened at today's plan price and its invoice is issued. The term starts when
                the payment is recorded, and begins the day after the current paid term ends.
            </p>

            <div class="mt-4 space-y-3">
                <div>
                    <label class="mb-1 block text-xs text-gray-500">Plan</label>
                    <select x-model="renew.plan_id" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
                        <?php foreach ($plans as $plan): ?>
                            <option value="<?php echo (int) $plan->id; ?>"><?php echo htmlspecialchars($plan->name, ENT_QUOTES, 'UTF-8'); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs text-gray-500">Cycle</label>
                    <select x-model="renew.cycle" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
                        <option value="monthly">Monthly</option>
                        <option value="yearly">Yearly</option>
                    </select>
                </div>
            </div>

            <div class="mt-5 flex justify-end gap-2">
                <button type="button" @click="renewOpen = false" class="rounded-lg border border-gray-200 px-4 py-2 text-sm text-gray-600 hover:bg-gray-50">Cancel</button>
                <button type="button" @click="renewNow()" :disabled="busy"
                        class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700 disabled:opacity-50">Sell &amp; invoice</button>
            </div>
        </div>
    </div>

    <!-- Record payment -->
    <div x-show="payOpen" x-cloak class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-gray-900/40 p-4">
        <div class="mt-16 w-full max-w-sm rounded-xl border border-gray-200 bg-white p-6 shadow-xl" @keydown.escape.window="payOpen = false">
            <h3 class="text-base font-semibold">Record a bank transfer</h3>
            <p class="mt-1 text-sm text-gray-500">The reference is required: a payment without one cannot be matched to a bank statement.</p>

            <div class="mt-4 space-y-3">
                <div>
                    <label class="mb-1 block text-xs text-gray-500">Reference</label>
                    <input x-model="pay.reference" placeholder="e.g. GTB-8841203"
                           class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
                </div>
                <div>
                    <label class="mb-1 block text-xs text-gray-500">Paid on</label>
                    <input x-model="pay.paid_date" type="date"
                           class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
                </div>
            </div>

            <div class="mt-5 flex justify-end gap-2">
                <button type="button" @click="payOpen = false" class="rounded-lg border border-gray-200 px-4 py-2 text-sm text-gray-600 hover:bg-gray-50">Cancel</button>
                <button type="button" @click="markPaid()" :disabled="busy"
                        class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700 disabled:opacity-50">Record payment</button>
            </div>
        </div>
    </div>

    <!-- Close -->
    <div x-show="closeOpen" x-cloak class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-gray-900/40 p-4">
        <div class="mt-16 w-full max-w-sm rounded-xl border border-gray-200 bg-white p-6 shadow-xl" @keydown.escape.window="closeOpen = false">
            <h3 class="text-base font-semibold">Close this business</h3>
            <p class="mt-1 text-sm text-gray-500">
                Closing stops the business from signing in. Its data, invoices and audit history are kept.
                Type <span class="font-mono"><?php echo htmlspecialchars($tenant->tenant_key, ENT_QUOTES, 'UTF-8'); ?></span> to confirm.
            </p>

            <input x-model="closeConfirm" class="mt-4 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">

            <div class="mt-5 flex justify-end gap-2">
                <button type="button" @click="closeOpen = false" class="rounded-lg border border-gray-200 px-4 py-2 text-sm text-gray-600 hover:bg-gray-50">Cancel</button>
                <button type="button" @click="closeNow()" :disabled="busy"
                        class="rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700 disabled:opacity-50">Close business</button>
            </div>
        </div>
    </div>
</div>

<script>
    function tenantPage() {
        return {
            busy: false,
            newHost: '',
            renewOpen: false,
            payOpen: false,
            closeOpen: false,
            closeConfirm: '',
            renew: {
                tenant_id: <?php echo (int) $tenant->id; ?>,
                plan_id: <?php echo empty($current) ? (int) $tenant->plan_id : (int) $current->plan_id; ?>,
                cycle: '<?php echo empty($current) ? 'monthly' : $current->billing_cycle; ?>'
            },
            pay: {
                id: <?php echo empty($open_invoice) ? 0 : (int) $open_invoice->id; ?>,
                reference: '',
                paid_date: '<?php echo date('Y-m-d'); ?>'
            },
            contact: {
                name: <?php echo json_encode((string) $tenant->name, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
                contact_name: <?php echo json_encode((string) $tenant->contact_name, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
                contact_email: <?php echo json_encode((string) $tenant->contact_email, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
                contact_phone: <?php echo json_encode((string) $tenant->contact_phone, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
                notes: <?php echo json_encode((string) $tenant->notes, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
            },

            async send(url, payload) {
                this.busy = true;

                try {
                    const data = await Kyahi.postJSON(url, payload);

                    if (data.success) {
                        Kyahi.alertAndReload('success', data.message);
                        return;
                    }

                    Kyahi.alert('error', data.message || Kyahi.msg('unknown'));
                } catch (e) {
                    Kyahi.alert('error', 'Could not reach the server.');
                }

                this.busy = false;
            },

            suspend() {
                if (window.confirm('Suspend this business? It will still be able to read and print, but not write.')) {
                    this.send('<?php echo base_url('landlord/tenants/suspend/' . (int) $tenant->id); ?>', {});
                }
            },

            closeNow() {
                this.send('<?php echo base_url('landlord/tenants/close/' . (int) $tenant->id); ?>', { confirm: this.closeConfirm });
            },

            saveContact() {
                this.send('<?php echo base_url('landlord/tenants/update/' . (int) $tenant->id); ?>', this.contact);
            },

            addDomain() {
                this.send('<?php echo base_url('landlord/tenants/add_domain/' . (int) $tenant->id); ?>', { host: this.newHost });
            },

            renewNow() {
                this.send('<?php echo base_url('landlord/invoices/renew'); ?>', this.renew);
            },

            openPay(id) {
                this.pay.id = id;
                this.payOpen = true;
            },

            markPaid() {
                this.send('<?php echo base_url('landlord/invoices/mark_paid'); ?>', this.pay);
            }
        };
    }
</script>
