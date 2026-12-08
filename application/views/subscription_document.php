<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Printable invoice / receipt for a business (stage S9).
 *
 * A document, not a screen: it prints from its own window (the app's print
 * views follow the same rule) and carries the platform's identity, the
 * customer's details, the itemised lines, what has been paid, and a
 * verification code that a reprint keeps.
 *
 * @var object $tenant
 * @var array  $doc        invoice, lines, payments, settings, outstanding
 * @var string $code
 * @var BillingSettings $settings
 * @var array  $bank_lines
 * @var bool   $receipt
 */
$invoice  = $doc['invoice'];
$lines    = $doc['lines'];
$payments = $doc['payments'];
$currency = $settings->get('currency', 'NGN');
$money    = function ($value) use ($currency) {
    return $currency . ' ' . number_format((float) $value, 2);
};
$t = function ($key) {
    $line = $this->lang->line($key);

    return $line === false ? $key : $line;
};
$title = $receipt ? $t('receipt_word') : $t('invoice_word');
$paid  = (float) $invoice->amount_paid;
$total = (float) $invoice->total;
$balance = max(0, $total - $paid);
?>
<!DOCTYPE html>
<html lang="<?php echo $this->session->userdata('site_lang') ?: 'english'; ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?php echo $title . ' ' . htmlspecialchars($invoice->invoice_no, ENT_QUOTES, 'UTF-8'); ?> — <?php echo APP_BRAND; ?></title>
    <link rel="icon" href="<?=base_url()?>favicon.ico" sizes="32x32">
    <link rel="icon" type="image/svg+xml" href="<?=base_url()?>assets/img/logo/favicon.svg">
    <link rel="stylesheet" href="<?=base_url()?>assets/css/tailwind.build.css?v=<?php echo @filemtime(FCPATH.'assets/css/tailwind.build.css'); ?>">
    <style>
        @media print {
            .no-print { display: none !important; }
            body { background: #fff; }
            .sheet { box-shadow: none; border: 0; margin: 0; max-width: none; }
        }
        body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    </style>
</head>
<body class="bg-gray-100 text-gray-900 antialiased">

<div class="no-print mx-auto flex max-w-3xl flex-wrap items-center justify-between gap-2 px-4 pt-5">
    <a href="<?=base_url('subscription')?>" class="text-sm text-gray-600 hover:text-gray-900">← <?php echo $t('billing_and_plan'); ?></a>
    <div class="flex gap-2">
        <button type="button" onclick="window.print()"
                class="inline-flex min-h-10 items-center rounded-lg bg-accent px-4 text-sm font-semibold text-white hover:bg-accent-dark">
            <?php echo $t('print'); ?>
        </button>
    </div>
</div>

<div class="sheet mx-auto my-5 max-w-3xl border border-gray-200 bg-white p-6 shadow-sm sm:p-10">

    <!-- Identity ===================================================== -->
    <div class="flex flex-col justify-between gap-4 border-b border-gray-200 pb-6 sm:flex-row sm:items-start">
        <div class="flex items-start gap-3">
            <img src="<?=base_url()?>assets/img/logo/favicon.svg" alt="" class="h-11 w-11" width="44" height="44">
            <div>
                <p class="text-lg font-bold tracking-tight"><?php echo htmlspecialchars($settings->get('company_name', APP_BRAND), ENT_QUOTES, 'UTF-8'); ?></p>
                <?php if ($settings->get('company_address') !== ''): ?>
                    <p class="text-[12px] text-gray-500"><?php echo htmlspecialchars($settings->get('company_address'), ENT_QUOTES, 'UTF-8'); ?></p>
                <?php endif; ?>
                <p class="text-[12px] text-gray-500">
                    <?php echo htmlspecialchars($settings->get('company_phone'), ENT_QUOTES, 'UTF-8'); ?>
                    <?php if ($settings->get('company_email') !== ''): ?>
                        &middot; <?php echo htmlspecialchars($settings->get('company_email'), ENT_QUOTES, 'UTF-8'); ?>
                    <?php endif; ?>
                </p>
            </div>
        </div>

        <div class="text-left sm:text-right">
            <p class="text-[11px] font-bold uppercase tracking-[.2em] text-gray-400"><?php echo $title; ?></p>
            <p class="mt-1 text-xl font-bold tabular-nums"><?php echo htmlspecialchars($invoice->invoice_no, ENT_QUOTES, 'UTF-8'); ?></p>
            <p class="mt-1 text-[12px] text-gray-500"><?php echo $t('issued_on'); ?> <?php echo htmlspecialchars($invoice->issued_date, ENT_QUOTES, 'UTF-8'); ?></p>
            <p class="text-[12px] text-gray-500"><?php echo $t('due_on'); ?> <?php echo htmlspecialchars($invoice->due_date, ENT_QUOTES, 'UTF-8'); ?></p>
        </div>
    </div>

    <!-- Parties ====================================================== -->
    <div class="grid gap-6 border-b border-gray-200 py-5 sm:grid-cols-2">
        <div>
            <p class="text-[11px] font-bold uppercase tracking-wide text-gray-400"><?php echo $t('billed_to'); ?></p>
            <p class="mt-1 text-sm font-semibold"><?php echo htmlspecialchars($tenant->name, ENT_QUOTES, 'UTF-8'); ?></p>
            <p class="text-[12px] text-gray-500"><?php echo htmlspecialchars($tenant->tenant_key, ENT_QUOTES, 'UTF-8'); ?>.<?php
                $base = getenv('SP_BASE_DOMAIN'); echo htmlspecialchars(($base === false || $base === '') ? 'salepoint.ng' : $base, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php if (!empty($tenant->contact_email)): ?>
                <p class="text-[12px] text-gray-500"><?php echo htmlspecialchars($tenant->contact_email, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>
        </div>

        <?php if (!empty($invoice->period_start)): ?>
            <div class="sm:text-right">
                <p class="text-[11px] font-bold uppercase tracking-wide text-gray-400"><?php echo $t('plan_period'); ?></p>
                <p class="mt-1 text-sm font-semibold">
                    <?php echo htmlspecialchars($invoice->period_start, ENT_QUOTES, 'UTF-8'); ?>
                    →
                    <?php echo htmlspecialchars((string) $invoice->period_end, ENT_QUOTES, 'UTF-8'); ?>
                </p>
            </div>
        <?php endif; ?>
    </div>

    <!-- Lines ======================================================== -->
    <table class="mt-5 w-full text-sm">
        <thead>
            <tr class="border-b border-gray-200 text-left text-[11px] uppercase tracking-wide text-gray-400">
                <th class="py-2 font-medium"><?php echo $t('description'); ?></th>
                <th class="py-2 text-right font-medium"><?php echo $t('qty'); ?></th>
                <th class="py-2 text-right font-medium"><?php echo $t('unit_price'); ?></th>
                <th class="py-2 text-right font-medium"><?php echo $t('amount'); ?></th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            <?php foreach ($lines as $line): ?>
                <tr>
                    <td class="py-2.5 pr-3"><?php echo htmlspecialchars($line->description, ENT_QUOTES, 'UTF-8'); ?></td>
                    <td class="py-2.5 text-right tabular-nums text-gray-600"><?php echo rtrim(rtrim(number_format((float) $line->quantity, 2, '.', ''), '0'), '.'); ?></td>
                    <td class="py-2.5 text-right tabular-nums text-gray-600"><?php echo $money($line->unit_price); ?></td>
                    <td class="py-2.5 text-right tabular-nums font-medium"><?php echo $money($line->amount); ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (empty($lines)): ?>
                <tr><td colspan="4" class="py-3 text-gray-500">—</td></tr>
            <?php endif; ?>
        </tbody>
    </table>

    <!-- Totals ======================================================= -->
    <div class="mt-4 flex justify-end">
        <table class="w-full max-w-xs text-sm">
            <tr>
                <td class="py-1 text-gray-500"><?php echo $t('subtotal'); ?></td>
                <td class="py-1 text-right tabular-nums"><?php echo $money($invoice->subtotal); ?></td>
            </tr>
            <?php if ((float) $invoice->vat > 0): ?>
                <tr>
                    <td class="py-1 text-gray-500"><?php echo $t('vat'); ?> (<?php echo rtrim(rtrim(number_format((float) $invoice->tax_rate, 2, '.', ''), '0'), '.'); ?>%)</td>
                    <td class="py-1 text-right tabular-nums"><?php echo $money($invoice->vat); ?></td>
                </tr>
            <?php endif; ?>
            <tr class="border-t border-gray-200">
                <td class="py-2 font-semibold"><?php echo $t('total'); ?></td>
                <td class="py-2 text-right font-bold tabular-nums"><?php echo $money($invoice->total); ?></td>
            </tr>
            <?php if (!empty($invoice->gateway_fee) && (float) $invoice->gateway_fee > 0): ?>
                <tr>
                    <td class="py-1 text-[11px] text-gray-400"><?php echo $t('gateway_fee_absorbed'); ?></td>
                    <td class="py-1 text-right text-[11px] tabular-nums text-gray-400"><?php echo $money($invoice->gateway_fee); ?></td>
                </tr>
            <?php endif; ?>
            <?php if ($paid > 0): ?>
                <tr>
                    <td class="py-1 text-gray-500"><?php echo $t('total_paid'); ?></td>
                    <td class="py-1 text-right tabular-nums text-emerald-700">− <?php echo $money($paid); ?></td>
                </tr>
                <tr class="border-t border-gray-200">
                    <td class="py-2 font-semibold <?php echo $balance > 0 ? 'text-amber-800' : 'text-emerald-700'; ?>"><?php echo $t('balance_due'); ?></td>
                    <td class="py-2 text-right font-bold tabular-nums <?php echo $balance > 0 ? 'text-amber-800' : 'text-emerald-700'; ?>"><?php echo $money($balance); ?></td>
                </tr>
            <?php endif; ?>
        </table>
    </div>

    <!-- Payments ===================================================== -->
    <?php if (!empty($payments)): ?>
        <div class="mt-6 border-t border-gray-200 pt-4">
            <p class="text-[11px] font-bold uppercase tracking-wide text-gray-400"><?php echo $t('payment_method'); ?></p>
            <ul class="mt-2 space-y-1 text-[12px] text-gray-600">
                <?php foreach ($payments as $payment): ?>
                    <li class="flex flex-wrap justify-between gap-2">
                        <span>
                            <?php echo htmlspecialchars($payment->created_datetime, ENT_QUOTES, 'UTF-8'); ?>
                            &middot; <?php echo htmlspecialchars($payment->method === 'credit_note' ? $t('credit_note') : $payment->method, ENT_QUOTES, 'UTF-8'); ?>
                            <?php if (!empty($payment->reference)): ?>
                                &middot; <?php echo htmlspecialchars($payment->reference, ENT_QUOTES, 'UTF-8'); ?>
                            <?php endif; ?>
                        </span>
                        <span class="tabular-nums font-medium <?php echo $payment->kind === 'refund' ? 'text-red-600' : 'text-gray-900'; ?>">
                            <?php echo ($payment->kind === 'refund' ? '− ' : '') . $money($payment->amount); ?>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <!-- How to pay + verification ==================================== -->
    <div class="mt-6 grid gap-4 border-t border-gray-200 pt-4 sm:grid-cols-2">
        <div>
            <?php if ($balance > 0 && !empty($bank_lines)): ?>
                <p class="text-[11px] font-bold uppercase tracking-wide text-gray-400"><?php echo $t('bank_transfer_details'); ?></p>
                <ul class="mt-1 space-y-0.5 text-[12px] text-gray-700">
                    <?php foreach ($bank_lines as $line): ?>
                        <li><?php echo htmlspecialchars($line, ENT_QUOTES, 'UTF-8'); ?></li>
                    <?php endforeach; ?>
                </ul>
                <p class="mt-1 text-[12px] text-gray-500">
                    <?php echo $t('bank_reference'); ?>: <span class="font-semibold"><?php echo htmlspecialchars($invoice->invoice_no, ENT_QUOTES, 'UTF-8'); ?></span>
                </p>
            <?php endif; ?>
        </div>

        <div class="sm:text-right">
            <p class="text-[11px] font-bold uppercase tracking-wide text-gray-400"><?php echo $t('verified_document'); ?></p>
            <p class="mt-1 font-mono text-sm font-bold tracking-widest"><?php echo htmlspecialchars($code, ENT_QUOTES, 'UTF-8'); ?></p>
            <p class="mt-1 text-[11px] leading-5 text-gray-400">
                <?php echo htmlspecialchars($settings->get('company_name', APP_BRAND), ENT_QUOTES, 'UTF-8'); ?>
                &middot; <?php echo htmlspecialchars($settings->get('company_phone'), ENT_QUOTES, 'UTF-8'); ?>
            </p>
        </div>
    </div>

    <?php if (!empty($invoice->note)): ?>
        <p class="mt-5 border-t border-gray-100 pt-3 text-[12px] leading-5 text-gray-500">
            <?php echo $t('note'); ?>: <?php echo htmlspecialchars($invoice->note, ENT_QUOTES, 'UTF-8'); ?>
        </p>
    <?php endif; ?>
</div>

</body>
</html>
