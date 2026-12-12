<?php

declare(strict_types=1);

namespace App\Controller;

/**
 * F5.4 — Expense orders  (wave 5)
 *
 * Legacy: application/controllers/Expenseorder.php
 * Depends on: F0.4, F1.1
 *
 * STATUS: scaffold only. NO route is registered, so this class cannot serve a
 * request and route parity is unchanged. Build it in this order:
 *   1. Repository queries ported verbatim from the legacy model.
 *   2. One route at a time, at the LEGACY path; JSON envelope on every write.
 *   3. Template (shell + first page) and the Alpine page in assets/js/pages/.
 *   4. Playwright spec: tests/e2e/expense-orders.spec.ts (remove the fixme as each case passes).
 *
 * Target routes:
 *   POST /api/expense-orders -> create()
 *   POST /api/expense-orders/{id}/return -> return()
 *   GET /expenseorder/printReturn -> print()
 *
 * Target screens:
 *   GET /expenseorder  (expenses_list.php)
 *   GET /expenseorder/create_expense  (create_expense.php)
 *   GET /expenseorder/confirmation  (expense_confirmation.php)
 *
 * Definition of done: config/docs/01-CONVENTIONS.md section 12.
 */
final class ExpenseOrderController
{
}