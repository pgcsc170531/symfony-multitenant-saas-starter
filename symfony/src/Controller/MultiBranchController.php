<?php

declare(strict_types=1);

namespace App\Controller;

/**
 * F3.4 — Multi-branch report  (wave 3)
 *
 * Legacy: application/controllers/Reports.php :: multi_branch_sales
 * Depends on: F3.2, F1.1
 *
 * STATUS: scaffold only. NO route is registered, so this class cannot serve a
 * request and route parity is unchanged. Build it in this order:
 *   1. Repository queries ported verbatim from the legacy model.
 *   2. One route at a time, at the LEGACY path; JSON envelope on every write.
 *   3. Template (shell + first page) and the Alpine page in assets/js/pages/.
 *   4. Playwright spec: tests/e2e/multi-branch.spec.ts (remove the fixme as each case passes).
 *
 * Target routes:
 *   GET /api/reports/multi-branch -> sales()
 *
 * Target screens:
 *   GET /reports/multi_branch_sales  (multi_branch_report.php)
 *
 * Definition of done: config/docs/01-CONVENTIONS.md section 12.
 */
final class MultiBranchController
{
}