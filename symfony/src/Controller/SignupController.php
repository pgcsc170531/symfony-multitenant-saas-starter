<?php

declare(strict_types=1);

namespace App\Controller;

/**
 * F7.4 — Self-service signup  (wave 7)
 *
 * Legacy: application/controllers/Signup.php
 * Depends on: F7.3
 *
 * STATUS: scaffold only. NO route is registered, so this class cannot serve a
 * request and route parity is unchanged. Build it in this order:
 *   1. Repository queries ported verbatim from the legacy model.
 *   2. One route at a time, at the LEGACY path; JSON envelope on every write.
 *   3. Template (shell + first page) and the Alpine page in assets/js/pages/.
 *   4. Playwright spec: tests/e2e/signup.spec.ts (remove the fixme as each case passes).
 *
 * Target routes:
 *   POST /api/signup -> submit()
 *   GET /api/signup/status -> status()
 *
 * Target screens:
 *   GET /signup  (marketing/signup.php)
 *   GET /signup/received  (marketing/signup_received.php)
 *   GET /signup/status  (marketing/signup.php)
 *
 * Definition of done: config/docs/01-CONVENTIONS.md section 12.
 */
final class SignupController
{
}