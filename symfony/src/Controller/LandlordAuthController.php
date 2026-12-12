<?php

declare(strict_types=1);

namespace App\Controller;

/**
 * F7.1 — Landlord console: auth and dashboard  (wave 7)
 *
 * Legacy: application/controllers/Console.php + landlord/Auth.php + landlord/Dashboard.php
 * Depends on: none
 *
 * STATUS: scaffold only. NO route is registered, so this class cannot serve a
 * request and route parity is unchanged. Build it in this order:
 *   1. Repository queries ported verbatim from the legacy model.
 *   2. One route at a time, at the LEGACY path; JSON envelope on every write.
 *   3. Template (shell + first page) and the Alpine page in assets/js/pages/.
 *   4. Playwright spec: tests/e2e/landlord-auth.spec.ts (remove the fixme as each case passes).
 *
 * Target routes:
 *   GET|POST /landlord/login -> login()
 *   GET /landlord/logout -> logout()
 *   GET /api/landlord/health -> health()
 *
 * Target screens:
 *   GET /console  (landlord/login.php)
 *   GET /landlord/login  (landlord/login.php)
 *   GET /landlord/dashboard  (landlord/dashboard.php)
 *
 * Definition of done: config/docs/01-CONVENTIONS.md section 12.
 */
final class LandlordAuthController
{
}