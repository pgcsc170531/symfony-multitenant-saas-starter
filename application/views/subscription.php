<?php
require_once 'includes/tailwind_header.php';

/**
 * The shop's billing desk (stage S9).
 *
 * @var object $tenant
 * @var object|null $plan
 * @var object|null $current
 * @var object[] $invoices
 * @var object[] $open
 * @var float $outstanding
 * @var object[] $claims
 * @var BillingSettings $settings
 * @var array $bank_lines
 * @var bool $online
 * @var string $gateway_mode
 * @var int|null $days_left
 * @var bool $suspended
 * @var string $reason
 */
$currency = $settings->get('currency', 'NGN');
$money    = function ($value) use ($currency) {
    return $currency . ' ' . number_format((float) $value, 2);
};
$t = function ($key) {
    $line = $this->lang->line($key);

    return $line === false ? $key : $line;
};
$next_due = !empty($open) ? $open[0] : null;
?>
<div class="w-full" x-data="billingPage()">

    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-gray-900 sm:text-2xl"><?php echo $t('billing_and_plan'); ?></h1>
            <p class="mt-1 text-sm text-gray-500"><?php echo htmlspecialchars($tenant->name, ENT_QUOTES, 'UTF-8'); ?> &middot; <?php echo htmlspecialchars($tenant->tenant_key, ENT_QUOTES, 'UTF-8'); ?></p>
        </div>
        <a href="<?=base_url('dashboard')?>" class="text-sm text-gray-500 hover:text-gray-800">← <?php echo $t('dashboard'); ?></a>
    </div>

    <?php if ($suspended): ?>
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3">
            <p class="text-sm font-semibold text-red-800"><?php echo $t('account_read_only'); ?></p>
            <p class="mt-1 text-sm text-red-700"><?php echo $reason !== '' ? htmlspecialchars($reason, ENT_QUOTES, 'UTF-8') : $t('read_only_reason'); ?></p>
        </div>
    <?php endif; ?>

    <?php if (!empty($outstanding)): ?>
        <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3">
            <p class="text-sm font-semibold text-amber-900">
                <?php echo $t('outstanding_balance'); ?>:
                <span class="tabular-nums"><?php echo $money($outstanding); ?></span>
            </p>
            <?php if ($next_due): ?>
                <p class="mt-0.5 text-[12px] text-amber-800">
                    <?php echo htmlspecialchars($next_due->invoice_no, ENT_QUOTES, 'UTF-8'); ?> &middot;
                    <?php echo $t('due_on'); ?> <?php echo htmlspecialchars($next_due->due_date, ENT_QUOTES, 'UTF-8'); ?>
                </p>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- Three facts ================================================== -->
    <div class="grid gap-3 sm:grid-cols-3">
        <div class="rounded-xl border border-gray-200 bg-white p-4">
            <p class="text-xs uppercase tracking-wide text-gray-400"><?php echo $t('your_plan'); ?></p>
            <p class="mt-1 text-lg font-semibold text-gray-900"><?php echo $plan ? htmlspecialchars($plan->name, ENT_QUOTES, 'UTF-8') : $t('no_active_plan'); ?></p>
            <?php if ($plan): ?>
                <p class="mt-1 text-xs text-gray-500">
                    <?php echo $money($current && $current->billing_cycle === 'yearly' ? $plan->price_yearly : $plan->price_monthly); ?>
                    / <?php echo $current && $current->billing_cycle === 'yearly' ? 'year' : 'month'; ?>
                </p>
            <?php endif; ?>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-4">
            <p class="text-xs uppercase tracking-wide text-gray-400"><?php echo $t('plan_period'); ?></p>
            <?php if ($current && $current->period_end): ?>
                <p class="mt-1 text-lg font-semibold text-gray-900"><?php echo htmlspecialchars($current->period_end, ENT_QUOTES, 'UTF-8'); ?></p>
                <p class="mt-1 text-xs <?php echo ($days_left !== null && $days_left <= 7) ? 'text-amber-700' : 'text-gray-500'; ?>">
                    <?php echo $days_left === null ? '' : $days_left . ' ' . $t('days_remaining'); ?>
                </p>
            <?php elseif (!empty($tenant->trial_ends)): ?>
                <p class="mt-1 text-lg font-semibold text-gray-900"><?php echo htmlspecialchars($tenant->trial_ends, ENT_QUOTES, 'UTF-8'); ?></p>
                <p class="mt-1 text-xs text-gray-500"><?php echo $t('trial_ends_on'); ?></p>
            <?php else: ?>
                <p class="mt-1 text-lg font-semibold text-gray-900">—</p>
            <?php endif; ?>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-4">
            <p class="text-xs uppercase tracking-wide text-gray-400"><?php echo $t('outstanding_balance'); ?></p>
            <p class="mt-1 text-lg font-semibold tabular-nums <?php echo $outstanding > 0 ? 'text-amber-700' : 'text-emerald-700'; ?>">
                <?php echo $money($outstanding); ?>
            </p>
            <p class="mt-1 text-xs text-gray-500">
                <?php echo count($open); ?> <?php echo $t('invoice_word'); ?>(s)
            </p>
        </div>
    </div>

    <div class="mt-4 grid gap-4 lg:grid-cols-3">

        <!-- Open invoices ============================================ -->
        <section class="min-w-0 rounded-xl border border-gray-200 bg-white lg:col-span-2">
            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-3">
                <h2 class="text-sm font-semibold text-gray-900"><?php echo $t('outstanding_balance'); ?></h2>
            </div>

            <?php if (empty($open)): ?>
                <p class="px-5 py-6 text-sm text-emerald-700"><?php echo $t('all_settled'); ?></p>
            <?php else: ?>
                <ul class="divide-y divide-gray-100">
                    <?php foreach ($open as $invoice): ?>
                        <?php $balance = (float) $invoice->total - (float) $invoice->amount_paid; ?>
                        <li class="px-5 py-4">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-gray-900"><?php echo htmlspecialchars($invoice->invoice_no, ENT_QUOTES, 'UTF-8'); ?></p>
                                    <p class="mt-0.5 text-xs text-gray-500">
                                        <?php echo $t('due_on'); ?> <?php echo htmlspecialchars($invoice->due_date, ENT_QUOTES, 'UTF-8'); ?>
                                        <?php if (!empty($invoice->period_start)): ?>
                                            &middot; <?php echo htmlspecialchars($invoice->period_start, ENT_QUOTES, 'UTF-8'); ?> → <?php echo htmlspecialchars((string) $invoice->period_end, ENT_QUOTES, 'UTF-8'); ?>
                                        <?php endif; ?>
                                    </p>
                                </div>
                                <div class="text-right">
                                    <p class="text-base font-bold tabular-nums text-gray-900"><?php echo $money($balance); ?></p>
                                    <?php if ((float) $invoice->amount_paid > 0): ?>
                                        <p class="text-[11px] text-gray-500"><?php echo $t('total_paid'); ?>: <?php echo $money($invoice->amount_paid); ?></p>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="mt-3 flex flex-wrap gap-2">
                                <a href="<?=base_url('subscription/invoice/' . (int) $invoice->id)?>"
                                   class="inline-flex min-h-9 items-center rounded-lg border border-gray-300 px-3 text-[13px] font-medium text-gray-700 hover:bg-gray-50">
                                    <?php echo $t('view_document'); ?>
                                </a>

                                <?php if ($online): ?>
                                    <button type="button" @click="pay(<?php echo (int) $invoice->id; ?>)" :disabled="busy"
                                            class="inline-flex min-h-9 items-center rounded-lg bg-accent px-3 text-[13px] font-semibold text-white hover:bg-accent-dark disabled:opacity-50">
                                        <?php echo $t('pay_online'); ?>
                                    </button>
                                <?php endif; ?>

                                <button type="button" @click="openClaim(<?php echo (int) $invoice->id; ?>, <?php echo htmlspecialchars(json_encode($invoice->invoice_no), ENT_QUOTES, 'UTF-8'); ?>, <?php echo htmlspecialchars(json_encode(number_format($balance, 2, '.', '')), ENT_QUOTES, 'UTF-8'); ?>)"
                                        class="inline-flex min-h-9 items-center rounded-lg border border-accent bg-accent-soft px-3 text-[13px] font-semibold text-accent-dark hover:bg-accent-soft">
                                    <?php echo $t('i_have_paid'); ?>
                                </button>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <!-- How to pay ================================================ -->
        <section class="min-w-0 rounded-xl border border-gray-200 bg-white">
            <div class="border-b border-gray-200 px-5 py-3">
                <h2 class="text-sm font-semibold text-gray-900"><?php echo $t('bank_transfer_details'); ?></h2>
            </div>
            <div class="px-5 py-4">
                <?php if (!empty($bank_lines)): ?>
                    <ul class="space-y-1.5 text-sm text-gray-700">
                        <?php foreach ($bank_lines as $line): ?>
                            <li><?php echo htmlspecialchars($line, ENT_QUOTES, 'UTF-8'); ?></li>
                        <?php endforeach; ?>
                    </ul>
                    <p class="mt-3 rounded-lg bg-gray-50 px-3 py-2 text-[12px] leading-5 text-gray-600">
                        <?php echo $t('reference_hint'); ?>
                    </p>
                <?php else: ?>
                    <p class="text-sm text-gray-500">
                        <?php echo $t('bank_details_missing'); ?>
                    </p>
                <?php endif; ?>

                <p class="mt-4 border-t border-gray-100 pt-3 text-[12px] leading-5 text-gray-500">
                    <?php if ($online): ?>
                        <?php echo $t('pay_online'); ?>: <?php echo $gateway_mode === 'live' ? 'live' : 'test'; ?>.
                    <?php else: ?>
                        <?php echo $t('online_payment_unavailable'); ?>
                    <?php endif; ?>
                </p>
            </div>
        </section>
    </div>

    <!-- History ====================================================== -->
    <section class="mt-4 min-w-0 rounded-xl border border-gray-200 bg-white">
        <div class="border-b border-gray-200 px-5 py-3">
            <h2 class="text-sm font-semibold text-gray-900"><?php echo $t('invoices_and_receipts'); ?></h2>
        </div>

        <?php if (empty($invoices)): ?>
            <p class="px-5 py-6 text-sm text-gray-500"><?php echo $t('no_invoices_yet'); ?></p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[620px] text-sm">
                    <thead>
                        <tr class="text-left text-xs uppercase tracking-wide text-gray-400">
                            <th class="px-4 py-2 font-medium"><?php echo $t('invoice_no'); ?></th>
                            <th class="px-4 py-2 font-medium"><?php echo $t('date'); ?></th>
                            <th class="px-4 py-2 font-medium"><?php echo $t('due_on'); ?></th>
                            <th class="px-4 py-2 font-medium text-right"><?php echo $t('total'); ?></th>
                            <th class="px-4 py-2 font-medium text-right"><?php echo $t('total_paid'); ?></th>
                            <th class="px-4 py-2 font-medium"><?php echo $t('status'); ?></th>
                            <th class="px-4 py-2"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php foreach ($invoices as $invoice): ?>
                            <tr>
                                <td class="whitespace-nowrap px-4 py-2 font-medium text-gray-900"><?php echo htmlspecialchars($invoice->invoice_no, ENT_QUOTES, 'UTF-8'); ?></td>
                                <td class="whitespace-nowrap px-4 py-2 text-gray-600"><?php echo htmlspecialchars($invoice->issued_date, ENT_QUOTES, 'UTF-8'); ?></td>
                                <td class="whitespace-nowrap px-4 py-2 text-gray-600"><?php echo htmlspecialchars($invoice->due_date, ENT_QUOTES, 'UTF-8'); ?></td>
                                <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums text-gray-900"><?php echo $money($invoice->total); ?></td>
                                <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums text-gray-600"><?php echo $money($invoice->amount_paid); ?></td>
                                <td class="whitespace-nowrap px-4 py-2">
                                    <?php
                                    $is_late = ($invoice->status === 'issued' && $invoice->due_date < date('Y-m-d'));
                                    $chip = $invoice->status === 'paid'
                                        ? 'bg-emerald-50 text-emerald-700'
                                        : ($is_late ? 'bg-red-50 text-red-700' : ($invoice->status === 'void' ? 'bg-gray-100 text-gray-500' : 'bg-amber-50 text-amber-700'));
                                    ?>
                                    <span class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold <?php echo $chip; ?>">
                                        <?php echo htmlspecialchars($invoice->status, ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-4 py-2 text-right">
                                    <a href="<?=base_url('subscription/invoice/' . (int) $invoice->id)?>" class="text-[13px] font-semibold text-accent-dark hover:underline">
                                        <?php echo $t('view_document'); ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <?php if (!empty($claims)): ?>
        <section class="mt-4 min-w-0 rounded-xl border border-gray-200 bg-white">
            <div class="border-b border-gray-200 px-5 py-3">
                <h2 class="text-sm font-semibold text-gray-900"><?php echo $t('claims'); ?></h2>
            </div>
            <ul class="divide-y divide-gray-100">
                <?php foreach ($claims as $claim): ?>
                    <li class="flex flex-wrap items-center justify-between gap-2 px-5 py-3 text-sm">
                        <div class="min-w-0">
                            <span class="font-medium text-gray-900"><?php echo $money($claim->amount); ?></span>
                            <span class="ml-2 text-xs text-gray-500"><?php echo htmlspecialchars((string) $claim->reference, ENT_QUOTES, 'UTF-8'); ?></span>
                            <span class="ml-2 text-xs text-gray-400"><?php echo htmlspecialchars((string) $claim->created_datetime, ENT_QUOTES, 'UTF-8'); ?></span>
                        </div>
                        <?php
                        $claim_chip = $claim->status === 'approved'
                            ? 'bg-emerald-50 text-emerald-700'
                            : ($claim->status === 'declined' ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-700');
                        $claim_label = $claim->status === 'approved'
                            ? $t('claim_approved')
                            : ($claim->status === 'declined' ? $t('claim_declined') : $t('claim_pending'));
                        ?>
                        <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold <?php echo $claim_chip; ?>"><?php echo $claim_label; ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <!-- Claim modal ================================================== -->
    <div x-show="claimOpen" x-cloak x-transition.opacity
         class="fixed inset-0 z-50 flex items-end justify-center bg-gray-900/50 p-4 sm:items-center">
        <div class="w-full max-w-md rounded-xl bg-white p-5 shadow-xl" @click.outside="claimOpen = false">
            <h2 class="text-base font-semibold text-gray-900" x-text="claimTitle"></h2>
            <p class="mt-1 text-sm leading-6 text-gray-500"><?php echo $t('reference_hint'); ?></p>

            <div x-show="error" x-cloak class="mt-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700" x-text="error"></div>

            <form class="mt-4 space-y-3" @submit.prevent="submitClaim()">
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $t('amount_you_paid'); ?></label>
                    <input type="number" step="0.01" min="0.01" x-model="claim.amount" required
                           class="h-11 w-full rounded-lg border border-gray-300 px-3 text-sm focus:border-accent focus:outline-none">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $t('bank_reference'); ?></label>
                    <input type="text" x-model="claim.reference" required maxlength="120"
                           class="h-11 w-full rounded-lg border border-gray-300 px-3 text-sm focus:border-accent focus:outline-none">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $t('proof_optional'); ?></label>
                    <input type="file" accept=".pdf,.jpg,.jpeg,.png" @change="pickFile($event)"
                           class="block w-full text-sm text-gray-600 file:mr-3 file:rounded-lg file:border-0 file:bg-gray-100 file:px-3 file:py-2 file:text-sm file:font-medium">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-medium text-gray-600"><?php echo $t('note'); ?></label>
                    <input type="text" x-model="claim.note" maxlength="255"
                           class="h-11 w-full rounded-lg border border-gray-300 px-3 text-sm focus:border-accent focus:outline-none">
                </div>

                <div class="flex justify-end gap-2 pt-1">
                    <button type="button" @click="claimOpen = false"
                            class="min-h-10 rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 hover:bg-gray-50">
                        <?php echo $t('close'); ?>
                    </button>
                    <button type="submit" :disabled="busy"
                            class="min-h-10 rounded-lg bg-accent px-4 text-sm font-semibold text-white hover:bg-accent-dark disabled:opacity-50">
                        <?php echo $t('submit_claim'); ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    function billingPage() {
        return {
            busy: false,
            error: '',
            claimOpen: false,
            claimTitle: '',
            claim: { invoice_id: 0, amount: '', reference: '', note: '' },
            file: null,

            openClaim: function (id, invoiceNo, amount) {
                this.claim = { invoice_id: id, amount: amount, reference: '', note: '' };
                this.claimTitle = '<?php echo $t('i_have_paid'); ?> — ' + invoiceNo;
                this.file = null;
                this.error = '';
                this.claimOpen = true;
            },

            pickFile: function (event) {
                this.file = event.target.files && event.target.files[0] ? event.target.files[0] : null;
            },

            submitClaim: async function () {
                this.busy = true;
                this.error = '';

                const body = new FormData();
                body.append('invoice_id', this.claim.invoice_id);
                body.append('amount', this.claim.amount);
                body.append('reference', this.claim.reference);
                body.append('note', this.claim.note);
                body.append('method', 'transfer');

                if (this.file) {
                    body.append('proof', this.file);
                }

                try {
                    const response = await fetch('<?=base_url('subscription/claim')?>', {
                        method: 'POST',
                        body: body,
                        credentials: 'same-origin',
                        headers: { 'X-Requested-With': 'XMLHttpRequest' }
                    });

                    const data = await response.json();

                    if (data.success) {
                        window.location = data.redirect || '<?=base_url('subscription')?>';
                        return;
                    }

                    this.error = data.message || 'The claim could not be saved.';
                } catch (e) {
                    this.error = 'The request failed. Check your connection and try again.';
                } finally {
                    this.busy = false;
                }
            },

            pay: async function (invoiceId) {
                this.busy = true;

                try {
                    const data = await Kyahi.postJSON('<?=base_url('subscription/pay')?>', { invoice_id: invoiceId });

                    if (data.success && data.data && data.data.authorization_url) {
                        window.location = data.data.authorization_url;
                        return;
                    }

                    Kyahi.alert('error', data.message || 'Online payment is not available.');
                } catch (e) {
                    Kyahi.alert('error', 'The request failed. Please try again.');
                } finally {
                    this.busy = false;
                }
            }
        };
    }
</script>

<?php
require_once 'includes/tailwind_footer.php';
