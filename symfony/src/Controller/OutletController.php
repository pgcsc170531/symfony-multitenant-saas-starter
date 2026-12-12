<?php

declare(strict_types=1);

namespace App\Controller;

/**
 * F1.1 — Outlets  (wave 1)
 *
 * Legacy: application/controllers/Setting.php :: outlets, addoutlet, editoutlet, deleteoutlet
 * Depends on: F0.1
 *
 * STATUS: scaffold only. NO route is registered, so this class cannot serve a
 * request and route parity is unchanged. Build it in this order:
 *   1. Repository queries ported verbatim from the legacy model.
 *   2. One route at a time, at the LEGACY path; JSON envelope on every write.
 *   3. Template (shell + first page) and the Alpine page in assets/js/pages/.
 *   4. Playwright spec: tests/e2e/outlets.spec.ts (remove the fixme as each case passes).
 *
 * Target routes:
 *   POST /api/outlets -> create()
 *   PUT /api/outlets/{id} -> update()
 *   DELETE /api/outlets/{id} -> delete()
 *
 * Target screens:
 *   GET /setting/outlets  (outlets_list.php)
 *   GET /setting/addoutlet  (outlet_add.php)
 *   GET /setting/editoutlet  (outlet_edit.php)
 *
 * Definition of done: config/docs/01-CONVENTIONS.md section 12.
 */
final class OutletController
{
}