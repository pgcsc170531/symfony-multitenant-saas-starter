<?php

declare(strict_types=1);

namespace App\Controller;

/**
 * F1.4 — Payment methods  (wave 1)
 *
 * Legacy: application/controllers/Setting.php :: payment_methods, addpaymentmethod, editpaymentmethod
 * Depends on: F0.1
 *
 * STATUS: scaffold only. NO route is registered, so this class cannot serve a
 * request and route parity is unchanged. Build it in this order:
 *   1. Repository queries ported verbatim from the legacy model.
 *   2. One route at a time, at the LEGACY path; JSON envelope on every write.
 *   3. Template (shell + first page) and the Alpine page in assets/js/pages/.
 *   4. Playwright spec: tests/e2e/payment-methods.spec.ts (remove the fixme as each case passes).
 *
 * Target routes:
 *   POST /api/payment-methods -> create()
 *   PUT /api/payment-methods/{id} -> update()
 *   DELETE /api/payment-methods/{id} -> delete()
 *
 * Target screens:
 *   GET /setting/payment_methods  (payment_methods_list.php)
 *   GET /setting/addpaymentmethod  (payment_method_add.php)
 *   GET /setting/editpaymentmethod  (payment_method_edit.php)
 *
 * Definition of done: config/docs/01-CONVENTIONS.md section 12.
 */
final class PaymentMethodController
{
}