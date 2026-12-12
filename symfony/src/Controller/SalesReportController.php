<?php

declare(strict_types=1);

namespace App\Controller;

/**
 * F3.2 — Sales reports  (wave 3)
 *
 * Legacy: application/controllers/Reports.php :: sold_by_products, retail_sales, sales_report
 * Depends on: F0.4
 *
 * STATUS: scaffold only. NO route is registered, so this class cannot serve a
 * request and route parity is unchanged. Build it in this order:
 *   1. Repository queries ported verbatim from the legacy model.
 *   2. One route at a time, at the LEGACY path; JSON envelope on every write.
 *   3. Template (shell + first page) and the Alpine page in assets/js/pages/.
 *   4. Playwright spec: tests/e2e/sales-reports.spec.ts (remove the fixme as each case passes).
 *
 * Target routes:
 *   GET /api/reports/sold-by-products -> soldByProducts()
 *   GET /api/reports/retail-sales -> retailSales()
 *   GET /api/reports/sales -> sales()
 *
 * Target screens:
 *   GET /reports/sold_by_products  (sold_product_report.php)
 *   GET /reports/retail_sales  (retail_sales.php)
 *   GET /reports/sales_report  (sales_report.php)
 *
 * Definition of done: config/docs/01-CONVENTIONS.md section 12.
 */
final class SalesReportController
{
}