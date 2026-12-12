<?php

declare(strict_types=1);

namespace App\Controller;

/**
 * F0.1 — Authentication and session  (wave 0)
 *
 * Legacy: application/controllers/Auth.php
 * Depends on: none
 *
 * STATUS: scaffold only. NO route is registered, so this class cannot serve a
 * request and route parity is unchanged. Build it in this order:
 *   1. Repository queries ported verbatim from the legacy model.
 *   2. One route at a time, at the LEGACY path; JSON envelope on every write.
 *   3. Template (shell + first page) and the Alpine page in assets/js/pages/.
 *   4. Playwright spec: tests/e2e/auth.spec.ts (remove the fixme as each case passes).
 *
 * Target routes:
 *   GET|POST /auth/login -> login()
 *   GET /auth/logout -> logout()
 *   GET /auth/admin -> admin()
 *   GET /api/session -> session()
 *
 * Target screens:
 *   GET /auth/login  (login.php)
 *
 * Definition of done: config/docs/01-CONVENTIONS.md section 12.
 */
final class AuthController
{
}