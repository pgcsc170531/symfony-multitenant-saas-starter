<?php

declare(strict_types=1);

namespace App\Controller;

/**
 * F2.1 — Customer ledger: receive payment  (wave 2)
 *
 * Legacy: application/controllers/Debit.php
 * Depends on: F0.1, F1.1, F1.4
 *
 * STATUS: scaffold only. NO route is registered, so this class cannot serve a
 * request and route parity is unchanged. Build it in this order:
 *   1. Repository queries ported verbatim from the legacy model.
 *   2. One route at a time, at the LEGACY path; JSON envelope on every write.
 *   3. Template (shell + first page) and the Alpine page in assets/js/pages/.
 *   4. Playwright spec: tests/e2e/ledger-receive-payment.spec.ts (remove the fixme as each case passes).
 *
 * Target routes:
 *   POST /api/ledger/payments -> receive()
 *   PUT /api/ledger/payments/{id} -> update()
 *   DELETE /api/ledger/payments/{id} -> softDelete()
 *   GET /api/customers/{id}/balance -> balance()
 *   GET /api/debit/customers?q= -> search()
 *
 * Target screens:
 *   GET /debit  (debit.php)
 *   GET /debit/receive_payment  (receive_payment.php)
 *   GET /debit/repayment_list  (repayment_list.php)
 *   GET /debit/repayment_today  (debit_payments.php)
 *   GET /debit/deposit_today  (debit_payments.php)
 *   GET /debit/make_payment  (debit_make_payment.php)
 *   GET /debit/print_receipt  (print_ledger_receipt.php)
 *
 * Definition of done: config/docs/01-CONVENTIONS.md section 12.
 */
final class DebitController
{
}