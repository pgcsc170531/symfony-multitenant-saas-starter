<?php

declare(strict_types=1);

namespace App\Controller;

/**
 * F3.3 — Inventory reports and expiry  (wave 3)
 *
 * Legacy: application/controllers/Reports.php :: product_movement; Inventory.php :: exp_date, exportInventory
 * Depends on: F0.4
 *
 * STATUS: scaffold only. NO route is registered, so this class cannot serve a
 * request and route parity is unchanged. Build it in this order:
 *   1. Repository queries ported verbatim from the legacy model.
 *   2. One route at a time, at the LEGACY path; JSON envelope on every write.
 *   3. Template (shell + first page) and the Alpine page in assets/js/pages/.
 *   4. Playwright spec: tests/e2e/inventory-reports.spec.ts (remove the fixme as each case passes).
 *
 * Target routes:
 *   GET /api/reports/product-movement -> movement()
 *   GET /api/inventory/expiry -> expiry()
 *   GET /api/inventory/export -> export()
 *
 * Target screens:
 *   GET /reports/product_movement  (product_movement_list.php)
 *   GET /inventory/exp_date  (inventory_expiry.php)
 *
 * Definition of done: config/docs/01-CONVENTIONS.md section 12.
 */
final class InventoryReportController
{
}