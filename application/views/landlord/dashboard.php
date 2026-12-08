<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Console overview (landlord tier, stage S4).
 *
 * Four numbers that answer "how is the platform doing": who is live, what it
 * earns per month, what is owed, what has been collected this month. Then the
 * two lists that need action: periods about to end, and what changed lately.
 *
 * @var array  $counts
 * @var float  $mrr
 * @var array  $mrr_currencies
 * @var array  $totals
 * @var array  $expiring
 * @var array  $recent
 */
$money = function ($value) {
    return SP_PLATFORM_CURRENCY . number_format((float) $value, 2);
};
$mrr_by_currency = empty($mrr_currencies) ? array(SP_PLATFORM_CURRENCY => (float) $mrr) : $mrr_currencies;

$status_styles = array(
    'active'       => 'bg-emerald-50 text-emerald-700',
    'suspended'    => 'bg-amber-50 text-amber-700',
    'requested'    => 'bg-gray-100 text-gray-600',
    'provisioning' => 'bg-sky-50 text-sky-700',
    'failed'       => 'bg-red-50 text-red-700',
    'closed'       => 'bg-gray-100 text-gray-500',
);
?>
<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <div class="rounded-xl border border-gray-200 bg-white p-5">
        <p class="text-xs uppercase tracking-wide text-gray-400">Active businesses</p>
        <p class="mt-1 text-2xl font-semibold"><?php echo (int) $counts['active']; ?></p>
        <p class="mt-1 text-xs text-gray-500">
            <?php echo (int) $counts['suspended']; ?> suspended &middot; <?php echo (int) $counts['requested']; ?> waiting
        </p>
    </div>

    <div class="rounded-xl border border-gray-200 bg-white p-5">
        <p class="text-xs uppercase tracking-wide text-gray-400">Monthly run rate</p>
        <?php foreach ($mrr_by_currency as $code => $amount): ?>
            <p class="mt-1 text-2xl font-semibold"><?php echo htmlspecialchars($code, ENT_QUOTES, 'UTF-8'); ?> <?php echo number_format((float) $amount, 2); ?></p>
        <?php endforeach; ?>
        <p class="mt-1 text-xs text-gray-500">Active subscriptions, yearly divided by twelve — one figure per currency</p>
    </div>

    <div class="rounded-xl border border-gray-200 bg-white p-5">
        <p class="text-xs uppercase tracking-wide text-gray-400">Outstanding</p>
        <p class="mt-1 text-2xl font-semibold"><?php echo $money($totals['unpaid_amount']); ?></p>
        <p class="mt-1 text-xs text-gray-500">
            <a href="<?php echo base_url('landlord/invoices?status=issued'); ?>" class="underline hover:no-underline">
                <?php echo (int) $totals['unpaid_count']; ?> unpaid invoice(s)
            </a>
        </p>
    </div>

    <div class="rounded-xl border border-gray-200 bg-white p-5">
        <p class="text-xs uppercase tracking-wide text-gray-400">Collected this month</p>
        <p class="mt-1 text-2xl font-semibold"><?php echo $money($totals['paid_month']); ?></p>
        <p class="mt-1 text-xs text-gray-500">Marked paid since the 1st</p>
    </div>
</div>

<div class="mt-6 grid gap-4 lg:grid-cols-3">
    <section class="rounded-xl border border-gray-200 bg-white lg:col-span-2">
        <div class="flex items-center justify-between border-b border-gray-200 px-5 py-3">
            <h2 class="text-sm font-semibold">Periods ending within 14 days</h2>
            <a href="<?php echo base_url('landlord/tenants'); ?>" class="text-xs text-gray-500 hover:text-gray-800">All businesses</a>
        </div>

        <?php if (empty($expiring)): ?>
            <p class="px-5 py-6 text-sm text-gray-500">Nothing expires in the next two weeks.</p>
        <?php else: ?>
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-xs uppercase tracking-wide text-gray-400">
                        <th class="px-5 py-2 font-medium">Business</th>
                        <th class="px-5 py-2 font-medium">Period ends</th>
                        <th class="px-5 py-2 font-medium text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php foreach ($expiring as $row): ?>
                        <tr>
                            <td class="px-5 py-3">
                                <a href="<?php echo base_url('landlord/tenant/' . (int) $row->id); ?>" class="font-medium hover:underline">
                                    <?php echo htmlspecialchars($row->name, ENT_QUOTES, 'UTF-8'); ?>
                                </a>
                                <span class="ml-1 text-xs text-gray-400"><?php echo htmlspecialchars($row->tenant_key, ENT_QUOTES, 'UTF-8'); ?></span>
                            </td>
                            <td class="px-5 py-3 text-gray-600"><?php echo htmlspecialchars((string) $row->period_end, ENT_QUOTES, 'UTF-8'); ?></td>
                            <td class="px-5 py-3 text-right">
                                <a href="<?php echo base_url('landlord/tenant/' . (int) $row->id); ?>"
                                   class="rounded-lg border border-gray-200 px-3 py-1.5 text-xs text-gray-700 hover:bg-gray-50">Renew</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section class="rounded-xl border border-gray-200 bg-white">
        <div class="flex items-center justify-between border-b border-gray-200 px-5 py-3">
            <h2 class="text-sm font-semibold">Recent activity</h2>
            <a href="<?php echo base_url('landlord/audit'); ?>" class="text-xs text-gray-500 hover:text-gray-800">Audit trail</a>
        </div>

        <?php if (empty($recent)): ?>
            <p class="px-5 py-6 text-sm text-gray-500">No operator actions recorded yet.</p>
        <?php else: ?>
            <ul class="divide-y divide-gray-100">
                <?php foreach ($recent as $row): ?>
                    <li class="px-5 py-3">
                        <p class="text-sm">
                            <span class="font-medium"><?php echo htmlspecialchars($row->action, ENT_QUOTES, 'UTF-8'); ?></span>
                            <span class="text-xs text-gray-400"><?php echo htmlspecialchars($row->created_datetime, ENT_QUOTES, 'UTF-8'); ?></span>
                        </p>
                        <?php if ($row->detail !== ''): ?>
                            <p class="mt-0.5 line-clamp-2 text-xs text-gray-500"><?php echo htmlspecialchars($row->detail, ENT_QUOTES, 'UTF-8'); ?></p>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>

<div class="mt-6 rounded-xl border border-gray-200 bg-white p-5">
    <h2 class="mb-3 text-sm font-semibold">Fleet by status</h2>
    <div class="flex flex-wrap gap-2">
        <?php foreach ($counts as $status => $total): ?>
            <a href="<?php echo base_url('landlord/tenants?status=' . urlencode($status)); ?>"
               class="inline-flex items-center gap-2 rounded-full px-3 py-1 text-xs <?php echo isset($status_styles[$status]) ? $status_styles[$status] : 'bg-gray-100 text-gray-600'; ?>">
                <?php echo htmlspecialchars($status, ENT_QUOTES, 'UTF-8'); ?>
                <span class="font-semibold"><?php echo (int) $total; ?></span>
            </a>
        <?php endforeach; ?>
    </div>
</div>

