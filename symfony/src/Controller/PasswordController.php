<?php

declare(strict_types=1);

namespace App\Controller;

/**
 * F1.6 — Change password  (wave 1)
 *
 * Legacy: application/controllers/Setting.php :: changepassword, updatepassword
 * Depends on: F0.1
 *
 * STATUS: scaffold only. NO route is registered, so this class cannot serve a
 * request and route parity is unchanged. Build it in this order:
 *   1. Repository queries ported verbatim from the legacy model.
 *   2. One route at a time, at the LEGACY path; JSON envelope on every write.
 *   3. Template (shell + first page) and the Alpine page in assets/js/pages/.
 *   4. Playwright spec: tests/e2e/change-password.spec.ts (remove the fixme as each case passes).
 *
 * Target routes:
 *   POST /api/password -> update()
 *
 * Target screens:
 *   GET /setting/changepassword  (change_password.php)
 *
 * Definition of done: config/docs/01-CONVENTIONS.md section 12.
 */
final class PasswordController
{
}