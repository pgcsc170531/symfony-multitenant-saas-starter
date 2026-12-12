<?php

declare(strict_types=1);

namespace App\Controller;

/**
 * F3.1 — Profit and loss  (wave 3)
 *
 * Legacy: application/controllers/Pnl.php
 * Depends on: F0.4
 *
 * STATUS: scaffold only. NO route is registered, so this class cannot serve a
 * request and route parity is unchanged. Build it in this order:
 *   1. Repository queries ported verbatim from the legacy model.
 *   2. One route at a time, at the LEGACY path; JSON envelope on every write.
 *   3. Template (shell + first page) and the Alpine page in assets/js/pages/.
 *   4. Playwright spec: tests/e2e/pnl.spec.ts (remove the fixme as each case passes).
 *
 * Target routes:
 *   GET /api/pnl/summary -> summary()
 *   GET /api/pnl/report -> report()
 *   GET /api/pnl/graph -> graph()
 *   GET /api/pnl/export -> export()
 *
 * Target screens:
 *   GET /pnl  (pnl.php)
 *   GET /pnl/pnl_report  (pnl_report.php)
 *   GET /pnl/pnl_graph_view  (pnl.php)
 *
 * Definition of done: config/docs/01-CONVENTIONS.md section 12.
 */
final class PnlController
{
}