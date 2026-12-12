<?php

declare(strict_types=1);

namespace App\Controller;

/**
 * F4.3 — POS offline queue and devices  (wave 4)
 *
 * Legacy: application/controllers/Pos.php :: offline_bootstrap, device_ping, offline_sync, offline_queue, offline_imports, offline_conflicts, devices
 * Depends on: F4.2
 *
 * STATUS: scaffold only. NO route is registered, so this class cannot serve a
 * request and route parity is unchanged. Build it in this order:
 *   1. Repository queries ported verbatim from the legacy model.
 *   2. One route at a time, at the LEGACY path; JSON envelope on every write.
 *   3. Template (shell + first page) and the Alpine page in assets/js/pages/.
 *   4. Playwright spec: tests/e2e/pos-offline.spec.ts (remove the fixme as each case passes).
 *
 * Target routes:
 *   POST /api/pos/offline/sync -> sync()
 *   GET /api/pos/offline/bootstrap -> bootstrap()
 *   POST /api/pos/devices -> save()
 *
 * Target screens:
 *   GET /pos/devices  (pos_devices.php)
 *   GET /pos/offline_queue  (pos_offline_queue.php)
 *   GET /pos/offline_imports  (pos_offline_imports.php)
 *   GET /pos/offline_conflicts  (pos_offline_conflicts.php)
 *
 * Definition of done: config/docs/01-CONVENTIONS.md section 12.
 */
final class PosOfflineController
{
}