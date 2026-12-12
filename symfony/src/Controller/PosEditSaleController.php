<?php

declare(strict_types=1);

namespace App\Controller;

/**
 * F4.2 — POS edit sale and audit  (wave 4)
 *
 * Legacy: application/controllers/Pos.php :: edit_sale, updateSale, sale_edits; Sales.php :: index, sale_edits_list
 * Depends on: F4.1
 *
 * STATUS: scaffold only. NO route is registered, so this class cannot serve a
 * request and route parity is unchanged. Build it in this order:
 *   1. Repository queries ported verbatim from the legacy model.
 *   2. One route at a time, at the LEGACY path; JSON envelope on every write.
 *   3. Template (shell + first page) and the Alpine page in assets/js/pages/.
 *   4. Playwright spec: tests/e2e/pos-edit-sale.spec.ts (remove the fixme as each case passes).
 *
 * Target routes:
 *   PUT /api/sales/{id} -> update()
 *   GET /api/sales/{id}/edits -> edits()
 *
 * Target screens:
 *   GET /pos/edit_sale  (pos_edit_sale.php)
 *   GET /sales/sale_edits_list  (sale_edits_list.php)
 *
 * Definition of done: config/docs/01-CONVENTIONS.md section 12.
 */
final class PosEditSaleController
{
}