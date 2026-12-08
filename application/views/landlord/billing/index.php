<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Billing settings, aging and reminders (landlord tier, stage S9).
 *
 * @var array  $values
 * @var array  $aging
 * @var object[] $notices
 * @var array  $gateway
 * @var array  $dunning
 * @var array  $bank_lines
 */
$money = function ($value) {
    return SP_PLATFORM_CURRENCY . number_format((float) $value, 2);
};
$buckets = array('current', 'd1_30', 'd31_60', 'd61_90', 'd90');
$late_chip = array(
    'current' => 'text-gray-700',
    'd1_30'   => 'text-amber-700',
    'd31_60'  => 'text-amber-800',
    'd61_90'  => 'text-orange-700',
    'd90'     => 'text-red-700',
);
?>
<div x-data="billingSettings(<?php echo htmlspecialchars(json_encode($values), ENT_QUOTES, 'UTF-8'); ?>)" x-cloak>

    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-gray-900">Billing</h1>
            <p class="mt-1 max-w-2xl text-sm leading-6 text-gray-500">
                What every invoice says, how long a shop has to pay, and what we are owed by age.
                These values are live — no deploy — and they are printed, not remembered.
            </p>
        </div>
        <div class="flex gap-2">
            <a href="<?php echo base_url('landlord/claims'); ?>" class="text-sm text-gray-500 hover:text-gray-800">Payment claims →</a>
            <a href="<?php echo base_url('landlord/invoices'); ?>" class="text-sm text-gray-500 hover:text-gray-800">Invoices →</a>
        </div>
    </div>

    <div x-show="flash" class="mt-4 rounded-xl border px-4 py-3 text-sm"
         :class="flash && flash.ok ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-red-200 bg-red-50 text-red-800'">
        <p class="font-semibold" x-text="flash ? flash.message : ''"></p>
        <ul class="mt-2 space-y-1 text-[13px]" x-show="results.length">
            <template x-for="line in results" :key="line">
                <li x-text="line" class="break-words"></li>
            </template>
        </ul>
    </div>

    <!-- Aging ========================================================== -->
    <section class="mt-5 rounded-xl border border-gray-200 bg-white">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 px-5 py-3">
            <div>
                <h2 class="text-sm font-semibold">What we are owed</h2>
                <p class="mt-0.5 text-[11px] text-gray-400">Unpaid invoices by age &middot; <?php echo (int) $aging['count']; ?> invoice(s)</p>
            </div>
            <p class="text-lg font-semibold tabular-nums"><?php echo $money($aging['total']); ?></p>
        </div>

        <div class="grid gap-3 px-5 py-4 sm:grid-cols-5">
            <?php foreach ($buckets as $key): ?>
                <div class="rounded-lg border border-gray-100 bg-gray-50/60 p-3">
                    <p class="text-[11px] uppercase tracking-wide text-gray-400"><?php echo htmlspecialchars($aging['buckets'][$key]['label'], ENT_QUOTES, 'UTF-8'); ?></p>
                    <p class="mt-1 text-base font-semibold tabular-nums <?php echo $late_chip[$key]; ?>">
                        <?php echo $money($aging['buckets'][$key]['amount']); ?>
                    </p>
                    <p class="text-[11px] text-gray-400"><?php echo (int) $aging['buckets'][$key]['count']; ?> invoice(s)</p>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if (!empty($aging['rows'])): ?>
            <div class="overflow-x-auto border-t border-gray-100">
                <table class="w-full min-w-[620px] text-sm">
                    <thead>
                        <tr class="text-left text-xs uppercase tracking-wide text-gray-400">
                            <th class="px-4 py-2 font-medium">Business</th>
                            <th class="px-4 py-2 font-medium">Invoice</th>
                            <th class="px-4 py-2 font-medium">Due</th>
                            <th class="px-4 py-2 font-medium text-right">Outstanding</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php foreach ($aging['rows'] as $row): ?>
                            <tr>
                                <td class="px-4 py-2">
                                    <a href="<?php echo base_url('landlord/tenant/' . (int) $row->id); ?>" class="font-medium hover:underline">
                                        <?php echo htmlspecialchars($row->tenant_name, ENT_QUOTES, 'UTF-8'); ?>
                                    </a>
                                    <span class="ml-1 text-[11px] text-gray-400"><?php echo htmlspecialchars($row->tenant_key, ENT_QUOTES, 'UTF-8'); ?></span>
                                </td>
                                <td class="whitespace-nowrap px-4 py-2 text-gray-600"><?php echo htmlspecialchars($row->invoice_no, ENT_QUOTES, 'UTF-8'); ?></td>
                                <td class="whitespace-nowrap px-4 py-2 text-gray-600"><?php echo htmlspecialchars($row->due_date, ENT_QUOTES, 'UTF-8'); ?></td>
                                <td class="whitespace-nowrap px-4 py-2 text-right tabular-nums"><?php echo $money($row->due); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <!-- Reminders ====================================================== -->
    <section class="mt-4 rounded-xl border border-gray-200 bg-white">
        <div class="border-b border-gray-200 px-5 py-3">
            <h2 class="text-sm font-semibold">Reminders</h2>
            <p class="mt-0.5 text-[11px] text-gray-400">
                T-14 / T-7 / T-1 before a period ends; a chase on the due date, then day 3 and day 7.
                Sending twice in one day is impossible — every notice is recorded.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-3 px-5 py-4">
            <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold <?php echo $dunning['enabled'] ? 'bg-emerald-50 text-emerald-700' : 'bg-gray-100 text-gray-600'; ?>">
                <?php echo $dunning['enabled'] ? 'Reminders on' : 'Reminders off'; ?>
            </span>
            <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold <?php echo $dunning['transport'] ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700'; ?>">
                <?php echo $dunning['transport'] ? 'SMTP configured' : 'No SMTP — notices are logged as skipped'; ?>
            </span>

            <div class="ml-auto flex gap-2">
                <button type="button" @click="runDunning('dry')" :disabled="busy"
                        class="inline-flex min-h-11 items-center rounded-lg border border-gray-300 px-4 text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50">
                    Dry run
                </button>
                <button type="button" @click="runDunning('live')" :disabled="busy"
                        class="inline-flex min-h-11 items-center rounded-lg bg-gray-900 px-4 text-sm font-semibold text-white hover:bg-gray-700 disabled:opacity-50">
                    Send reminders
                </button>
            </div>
        </div>
    </section>

    <!-- Settings ====================================================== -->
    <div class="mt-4 grid gap-4 lg:grid-cols-2">

        <section class="min-w-0 rounded-xl border border-gray-200 bg-white">
            <div class="border-b border-gray-200 px-5 py-3">
                <h2 class="text-sm font-semibold">On every invoice</h2>
            </div>
            <div class="space-y-3 px-5 py-4">
                <label class="block">
                    <span class="text-xs font-medium text-gray-600">Company name</span>
                    <input type="text" x-model="form.company_name" maxlength="120"
                           class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm focus:border-gray-500 focus:outline-none">
                </label>
                <label class="block">
                    <span class="text-xs font-medium text-gray-600">Address</span>
                    <input type="text" x-model="form.company_address" maxlength="255"
                           class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm focus:border-gray-500 focus:outline-none">
                </label>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="block">
                        <span class="text-xs font-medium text-gray-600">Phone</span>
                        <input type="text" x-model="form.company_phone" maxlength="40"
                               class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm focus:border-gray-500 focus:outline-none">
                    </label>
                    <label class="block">
                        <span class="text-xs font-medium text-gray-600">Billing email</span>
                        <input type="email" x-model="form.company_email" maxlength="190"
                               class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm focus:border-gray-500 focus:outline-none">
                    </label>
                </div>
            </div>
        </section>

        <section class="min-w-0 rounded-xl border border-gray-200 bg-white">
            <div class="border-b border-gray-200 px-5 py-3">
                <h2 class="text-sm font-semibold">Where to pay</h2>
            </div>
            <div class="space-y-3 px-5 py-4">
                <label class="block">
                    <span class="text-xs font-medium text-gray-600">Bank</span>
                    <input type="text" x-model="form.bank_name" maxlength="120"
                           class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm focus:border-gray-500 focus:outline-none">
                </label>
                <label class="block">
                    <span class="text-xs font-medium text-gray-600">Account name</span>
                    <input type="text" x-model="form.bank_account_name" maxlength="120"
                           class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm focus:border-gray-500 focus:outline-none">
                </label>
                <label class="block">
                    <span class="text-xs font-medium text-gray-600">Account number</span>
                    <input type="text" x-model="form.bank_account_number" maxlength="40"
                           class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm focus:border-gray-500 focus:outline-none">
                </label>
                <p class="text-[11px] leading-5 text-gray-400">
                    These three lines are printed on the shop's invoice and repeated in reminder emails.
                    Empty lines are omitted rather than printed blank.
                </p>
            </div>
        </section>

        <section class="min-w-0 rounded-xl border border-gray-200 bg-white">
            <div class="border-b border-gray-200 px-5 py-3">
                <h2 class="text-sm font-semibold">Money rules</h2>
            </div>
            <div class="grid gap-3 px-5 py-4 sm:grid-cols-3">
                <label class="block">
                    <span class="text-xs font-medium text-gray-600">Currency</span>
                    <input type="text" x-model="form.currency" maxlength="3"
                           class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm uppercase focus:border-gray-500 focus:outline-none">
                </label>
                <label class="block">
                    <span class="text-xs font-medium text-gray-600">VAT %</span>
                    <input type="number" step="0.01" min="0" x-model="form.vat_rate"
                           class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm focus:border-gray-500 focus:outline-none">
                </label>
                <label class="block">
                    <span class="text-xs font-medium text-gray-600">Due in (days)</span>
                    <input type="number" min="0" max="120" x-model="form.due_days"
                           class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm focus:border-gray-500 focus:outline-none">
                </label>
                <label class="block">
                    <span class="text-xs font-medium text-gray-600">Grace (days)</span>
                    <input type="number" min="0" max="120" x-model="form.grace_days"
                           class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm focus:border-gray-500 focus:outline-none">
                </label>
                <label class="block">
                    <span class="text-xs font-medium text-gray-600">Trial (days)</span>
                    <input type="number" min="0" max="120" x-model="form.trial_days"
                           class="mt-1 h-11 w-full rounded-lg border border-gray-300 px-3 text-sm focus:border-gray-500 focus:outline-none">
                </label>
            </div>
            <p class="px-5 pb-4 text-[11px] leading-5 text-gray-400">
                VAT applies to new invoices only — an invoice already sent is a document and is never rewritten.
                Grace is the window a shop keeps trading after its period ends (the enforcer reads it).
            </p>
        </section>

        <section class="min-w-0 rounded-xl border border-gray-200 bg-white">
            <div class="border-b border-gray-200 px-5 py-3">
                <h2 class="text-sm font-semibold">Payment channels</h2>
            </div>
            <div class="space-y-3 px-5 py-4">
                <label class="flex items-start justify-between gap-3 rounded-lg border border-gray-200 px-3 py-3">
                    <span>
                        <span class="block text-sm font-medium text-gray-800">Offer online payment</span>
                        <span class="mt-0.5 block text-[11px] leading-5 text-gray-500">
                            Only takes effect when the deployment holds Paystack keys.
                        </span>
                    </span>
                    <input type="checkbox" x-model="form.online_payments" class="mt-1 h-5 w-5 rounded border-gray-300">
                </label>

                <div class="flex flex-wrap items-center gap-2 text-[11px]">
                    <span class="rounded-full px-2 py-0.5 font-semibold <?php echo $gateway['mode'] === 'live' ? 'bg-emerald-50 text-emerald-700' : ($gateway['mode'] === 'test' ? 'bg-amber-50 text-amber-700' : 'bg-gray-100 text-gray-600'); ?>">
                        Gateway: <?php echo htmlspecialchars($gateway['mode'], ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                    <span class="text-gray-400">PAYSTACK_SECRET_KEY / PAYSTACK_PUBLIC_KEY (environment)</span>
                </div>

                <label class="flex items-start justify-between gap-3 rounded-lg border border-gray-200 px-3 py-3">
                    <span>
                        <span class="block text-sm font-medium text-gray-800">Send reminders</span>
                        <span class="mt-0.5 block text-[11px] leading-5 text-gray-500">
                            Renewal and unpaid-invoice notices. Needs SMTP_HOST to actually deliver.
                        </span>
                    </span>
                    <input type="checkbox" x-model="form.reminders_enabled" class="mt-1 h-5 w-5 rounded border-gray-300">
                </label>

                <button type="button" @click="save()" :disabled="busy"
                        class="inline-flex min-h-11 w-full items-center justify-center rounded-lg bg-gray-900 px-4 text-sm font-semibold text-white hover:bg-gray-700 disabled:opacity-50">
                    Save settings
                </button>
            </div>
        </section>
    </div>

    <!-- Notices ======================================================= -->
    <section class="mt-4 min-w-0 rounded-xl border border-gray-200 bg-white">
        <div class="flex items-center justify-between border-b border-gray-200 px-5 py-3">
            <h2 class="text-sm font-semibold">Recent notices</h2>
            <span class="text-xs text-gray-400">Last 40 attempts</span>
        </div>

        <?php if (empty($notices)): ?>
            <p class="px-5 py-6 text-sm text-gray-500">No notice has been attempted yet.</p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[680px] text-sm">
                    <thead>
                        <tr class="text-left text-xs uppercase tracking-wide text-gray-400">
                            <th class="px-4 py-2 font-medium">When</th>
                            <th class="px-4 py-2 font-medium">Business</th>
                            <th class="px-4 py-2 font-medium">Notice</th>
                            <th class="px-4 py-2 font-medium">Status</th>
                            <th class="px-4 py-2 font-medium">Detail</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php foreach ($notices as $notice): ?>
                            <tr>
                                <td class="whitespace-nowrap px-4 py-2 text-[12px] text-gray-500"><?php echo htmlspecialchars((string) $notice->created_datetime, ENT_QUOTES, 'UTF-8'); ?></td>
                                <td class="whitespace-nowrap px-4 py-2 text-[12px] text-gray-700"><?php echo htmlspecialchars((string) $notice->tenant_key, ENT_QUOTES, 'UTF-8'); ?></td>
                                <td class="whitespace-nowrap px-4 py-2 font-mono text-[12px] text-gray-700"><?php echo htmlspecialchars($notice->notice, ENT_QUOTES, 'UTF-8'); ?></td>
                                <td class="whitespace-nowrap px-4 py-2">
                                    <?php
                                    $chip = $notice->status === 'sent'
                                        ? 'bg-emerald-50 text-emerald-700'
                                        : ($notice->status === 'failed' ? 'bg-red-50 text-red-700' : 'bg-gray-100 text-gray-600');
                                    ?>
                                    <span class="inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold <?php echo $chip; ?>">
                                        <?php echo htmlspecialchars($notice->status, ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                </td>
                                <td class="max-w-[320px] px-4 py-2 text-[12px] text-gray-500"><?php echo htmlspecialchars((string) $notice->detail, ENT_QUOTES, 'UTF-8'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>

<script>
    function billingSettings(initial) {
        return {
            busy: false,
            flash: null,
            results: [],
            form: initial,

            save: async function () {
                this.busy = true;
                this.flash = null;

                try {
                    const data = await Kyahi.postJSON('<?php echo base_url('landlord/billing/save'); ?>', { settings: this.form });
                    this.flash = { ok: !!data.success, message: data.message || '' };
                } catch (e) {
                    this.flash = { ok: false, message: 'The request failed. Check the server log.' };
                } finally {
                    this.busy = false;
                }
            },

            runDunning: async function (mode) {
                this.busy = true;
                this.flash = null;
                this.results = [];

                try {
                    const data = await Kyahi.postJSON('<?php echo base_url('landlord/billing/dunning'); ?>', { mode: mode });
                    this.flash = { ok: !!data.success, message: data.message || '' };

                    const report = data.data || {};

                    if (report.actions) {
                        this.results = report.actions.map(function (a) {
                            return a.tenant + ': ' + a.notice + ' — ' + (a.result || '') + (a.detail ? ' (' + a.detail + ')' : '');
                        }).slice(0, 20);
                    }
                } catch (e) {
                    this.flash = { ok: false, message: 'The request failed. Check the server log.' };
                } finally {
                    this.busy = false;
                }
            }
        };
    }
</script>
