<?php

declare(strict_types=1);

namespace App\Controller;

/**
 * F5.5 — Restaurant running cost  (wave 5)
 *
 * Legacy: application/controllers/Restaurant.php
 * Depends on: F0.1, F1.1
 *
 * STATUS: scaffold only. NO route is registered, so this class cannot serve a
 * request and route parity is unchanged. Build it in this order:
 *   1. Repository queries ported verbatim from the legacy model.
 *   2. One route at a time, at the LEGACY path; JSON envelope on every write.
 *   3. Template (shell + first page) and the Alpine page in assets/js/pages/.
 *   4. Playwright spec: tests/e2e/restaurant.spec.ts (remove the fixme as each case passes).
 *
 * Target routes:
 *   POST /api/restaurant/sheet -> save()
 *   GET /api/restaurant/sheet -> sheet()
 *
 * Target screens:
 *   GET /restaurant  (restaurant_running_cost.php)
 *   GET /restaurant/report  (restaurant_running_report.php)
 *   GET /restaurant/running_cost  (restaurant_running_cost.php)
 *
 * Definition of done: config/docs/01-CONVENTIONS.md section 12.
 */
final class RestaurantController
{
}