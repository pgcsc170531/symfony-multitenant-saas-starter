<?php

declare(strict_types=1);

namespace App\Controller;

/**
 * F5.2 — POS customer, gift card and invoice actions  (wave 5)
 *
 * Legacy: application/controllers/Pos.php :: send_invoice, addNewCustomer, loadCustomer, loadGiftCardValue, updateOwnerOutlet
 * Depends on: F5.1, F2.1
 *
 * STATUS: scaffold only. NO route is registered, so this class cannot serve a
 * request and route parity is unchanged. Build it in this order:
 *   1. Repository queries ported verbatim from the legacy model.
 *   2. One route at a time, at the LEGACY path; JSON envelope on every write.
 *   3. Template (shell + first page) and the Alpine page in assets/js/pages/.
 *   4. Playwright spec: tests/e2e/pos-extras.spec.ts (remove the fixme as each case passes).
 *
 * Target routes:
 *   POST /api/pos/customers -> addCustomer()
 *   GET /api/pos/gift-cards/{number} -> value()
 *   POST /api/pos/send-invoice -> send()
 *   PUT /api/pos/owner-outlet -> ownerOutlet()
 *
 * Target screens:
 *   (no page of its own)
 *
 * Definition of done: config/docs/01-CONVENTIONS.md section 12.
 */
final class PosExtrasController
{
}