<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Invoices list (landlord tier, stage S4).
 *
 * @var array  $invoices
 * @var array  $totals
 * @var string $q
 * @var string $status
 * @var array  $statuses
 */
$money = function ($value) {
    return SP_PLATFORM_CURRENCY . number_format((float) $value, 2);
};

$invoice_pill = array(
    'issued' => 'bg-amber-50 text-amber-700',
    'paid'   => 'bg-emerald-50 text-emerald-700',
    'void'   => 'bg-gray-100 text-gray-500',
);

$today = date('Y-m-d');
?>
<div x-data="invoicesPage()">

    <div class="mb-4 grid gap-4 sm:grid-cols-2">
        <div class="rounded-xl border border-gray-200 bg-white p-5">
            <p class="text-xs uppercase tracking-wide text-gray-400">Outstanding</p>
            <p class="mt-1 text-2xl font-semibold"><?php echo $money($totals['unpaid_amount']); ?></p>
            <p class="mt-1 text-xs text-gray-500"><?php echo (int) $totals['unpaid_count']; ?> unpaid invoice(s)</p>
        </div>
        <div class="rounded-xl border border-gray-200 bg-white p-5">
            <p class="text-xs uppercase tracking-wide text-gray-400">Collected this month</p>
            <p class="mt-1 text-2xl font-semibold"><?php echo $money($totals['paid_month']); ?></p>
            <p class="mt-1 text-xs text-gray-500">Bank transfers marked paid since the 1st</p>
        </div>
    </div>

    <form method="get" action="<?php echo base_url('landlord/invoices'); ?>" class="mb-4 flex flex-wrap items-end gap-2">
        <div>
            <label class="mb-1 block text-xs text-gray-500" for="q">Search</label>
            <input id="q" name="q" value="<?php echo htmlspecialchars($q, ENT_QUOTES, 'UTF-8'); ?>"
                   placeholder="Invoice no, business or key"
                   class="w-60 rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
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

    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white">
        <?php if (empty($invoices)): ?>
            <p class="px-5 py-10 text-center text-sm text-gray-500">No invoice matches this filter.</p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[46rem] text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-left text-xs uppercase tracking-wide text-gray-400">
                            <th class="whitespace-nowrap px-3 py-3 font-medium">Invoice</th>
                            <th class="px-3 py-3 font-medium">Business</th>
                            <th class="whitespace-nowrap px-3 py-3 font-medium">Total</th>
                            <th class="whitespace-nowrap px-3 py-3 font-medium">Issued / due</th>
                            <th class="whitespace-nowrap px-3 py-3 font-medium">Status</th>
                            <th class="whitespace-nowrap px-3 py-3 font-medium text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php foreach ($invoices as $inv): ?>
                            <tr class="hover:bg-gray-50">
                                <td class="whitespace-nowrap px-3 py-3 font-mono text-xs"><?php echo htmlspecialchars($inv->invoice_no, ENT_QUOTES, 'UTF-8'); ?></td>
                                <td class="px-3 py-3">
                                    <a href="<?php echo base_url('landlord/tenant/' . (int) $inv->tenant_id); ?>" class="font-medium hover:underline">
                                        <?php echo htmlspecialchars($inv->tenant_name, ENT_QUOTES, 'UTF-8'); ?>
                                    </a>
                                    <span class="block text-xs text-gray-400"><?php echo htmlspecialchars($inv->tenant_key, ENT_QUOTES, 'UTF-8'); ?></span>
                                </td>
                                <td class="whitespace-nowrap px-3 py-3 text-gray-600"><?php echo $money($inv->total); ?></td>
                                <td class="whitespace-nowrap px-3 py-3 text-gray-600">
                                    <?php echo htmlspecialchars($inv->issued_date, ENT_QUOTES, 'UTF-8'); ?>
                                    <span class="text-gray-400">/ <?php echo htmlspecialchars($inv->due_date, ENT_QUOTES, 'UTF-8'); ?></span>
                                    <?php if ($inv->status === 'issued' && $inv->due_date < $today): ?>
                                        <span class="block text-xs text-red-600">overdue</span>
                                    <?php endif; ?>
                                    <?php if ($inv->status === 'paid' && !empty($inv->paid_date)): ?>
                                        <span class="block text-xs text-emerald-700">paid <?php echo htmlspecialchars($inv->paid_date, ENT_QUOTES, 'UTF-8'); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="whitespace-nowrap px-3 py-3">
                                    <span class="rounded-full px-2.5 py-1 text-xs <?php echo isset($invoice_pill[$inv->status]) ? $invoice_pill[$inv->status] : 'bg-gray-100 text-gray-600'; ?>">
                                        <?php echo htmlspecialchars($inv->status, ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                    <?php if (!empty($inv->payment_reference)): ?>
                                        <span class="block text-[11px] text-gray-400">ref <?php echo htmlspecialchars($inv->payment_reference, ENT_QUOTES, 'UTF-8'); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="whitespace-nowrap px-3 py-3 text-right">
                                    <a href="<?php echo base_url('landlord/invoices/print_invoice/' . (int) $inv->id); ?>"
                                       target="_blank" rel="noopener"
                                       class="rounded-lg border border-gray-200 px-2.5 py-1 text-xs text-gray-700 hover:bg-white">Print</a>
                                    <?php if ($inv->status === 'issued'): ?>
                                        <button type="button" @click="openPay(<?php echo (int) $inv->id; ?>)" :disabled="busy"
                                                class="rounded-lg border border-gray-200 px-2.5 py-1 text-xs text-gray-700 hover:bg-white">Pay</button>
                                        <button type="button" @click="voidInvoice(<?php echo (int) $inv->id; ?>)" :disabled="busy"
                                                class="rounded-lg px-2.5 py-1 text-xs text-gray-500 hover:text-red-700">Void</button>
                                    <?php endif; ?>
                                    <?php if ($inv->status !== 'void' && (float) $inv->total > (float) $inv->amount_paid): ?>
                                        <button type="button" @click="openCredit(<?php echo (int) $inv->id; ?>, '<?php echo number_format(max(0, (float) $inv->total - (float) $inv->amount_paid), 2, '.', ''); ?>')" :disabled="busy"
                                                class="rounded-lg border border-gray-200 px-2.5 py-1 text-xs text-gray-700 hover:bg-white">Credit</button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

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

    <div x-show="creditOpen" x-cloak class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-gray-900/40 p-4">
        <div class="mt-16 w-full max-w-sm rounded-xl border border-gray-200 bg-white p-6 shadow-xl" @keydown.escape.window="creditOpen = false">
            <h3 class="text-base font-semibold">Issue a credit note</h3>
            <p class="mt-1 text-sm text-gray-500">The invoice is not edited. A numbered note reduces the balance and is recorded in the same ledger as a payment.</p>

            <div class="mt-4 space-y-3">
                <div>
                    <label class="mb-1 block text-xs text-gray-500">Amount (max <span x-text="credit.max"></span>)</label>
                    <input x-model="credit.amount" type="number" min="0" step="0.01"
                           class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
                </div>
                <div>
                    <label class="mb-1 block text-xs text-gray-500">Reason</label>
                    <input x-model="credit.reason" placeholder="e.g. plan changed mid-term"
                           class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none">
                </div>
            </div>

            <div class="mt-5 flex justify-end gap-2">
                <button type="button" @click="creditOpen = false" class="rounded-lg border border-gray-200 px-4 py-2 text-sm text-gray-600 hover:bg-gray-50">Cancel</button>
                <button type="button" @click="issueCredit()" :disabled="busy"
                        class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-700 disabled:opacity-50">Issue credit</button>
            </div>
        </div>
    </div>
</div>

<script>
    function invoicesPage() {
        return {
            busy: false,
            payOpen: false,
            creditOpen: false,
            pay: {
                id: 0,
                reference: '',
                paid_date: '<?php echo date('Y-m-d'); ?>'
            },
            credit: {
                id: 0,
                amount: '',
                reason: '',
                max: ''
            },
            openPay(id) {
                this.pay.id = id;
                this.pay.reference = '';
                this.payOpen = true;
            },
            openCredit(id, max) {
                this.credit.id = id;
                this.credit.max = max;
                this.credit.amount = max;
                this.credit.reason = '';
                this.creditOpen = true;
            },
            issueCredit() {
                this.send('<?php echo base_url('landlord/invoices/credit'); ?>', this.credit);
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
            markPaid() {
                this.send('<?php echo base_url('landlord/invoices/mark_paid'); ?>', this.pay);
            },
            voidInvoice(id) {
                if (window.confirm('Void this invoice? The number stays used and the row stays visible.')) {
                    this.send('<?php echo base_url('landlord/invoices/void'); ?>', { id: id });
                }
            }
        };
    }
</script>
