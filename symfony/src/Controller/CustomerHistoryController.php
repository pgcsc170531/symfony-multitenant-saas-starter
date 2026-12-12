<?php

declare(strict_types=1);

namespace App\Controller;

/**
 * F2.2 — Customer history and statement  (wave 2)
 *
 * Legacy: application/controllers/Customers.php :: report, customer_history, payment_history, debit_history
 * Depends on: F2.1
 *
 * STATUS: scaffold only. NO route is registered, so this class cannot serve a
 * request and route parity is unchanged. Build it in this order:
 *   1. Repository queries ported verbatim from the legacy model.
 *   2. One route at a time, at the LEGACY path; JSON envelope on every write.
 *   3. Template (shell + first page) and the Alpine page in assets/js/pages/.
 *   4. Playwright spec: tests/e2e/customer-history.spec.ts (remove the fixme as each case passes).
 *
 * Target routes:
 *   GET /api/customers/{id}/history -> sales()
 *   GET /api/customers/{id}/ledger -> ledger()
 *   GET /api/customers/{id}/payments -> payments()
 *   GET /api/customers/{id}/statement -> statement()
 *
 * Target screens:
 *   GET /customers/report  (customer_statement.php)
 *   GET /customers/customer_history  (customer_history.php)
 *   GET /customers/payment_history  (payment_history.php)
 *   GET /customers/debit_history  (debit_search.php)
 *
 * Definition of done: config/docs/01-CONVENTIONS.md section 12.
 */
final class CustomerHistoryController
{
}