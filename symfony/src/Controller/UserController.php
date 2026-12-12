<?php

declare(strict_types=1);

namespace App\Controller;

/**
 * F1.2 — Users and staff  (wave 1)
 *
 * Legacy: application/controllers/Setting.php :: users, adduser, edituser, deleteuser
 * Depends on: F1.1
 *
 * STATUS: scaffold only. NO route is registered, so this class cannot serve a
 * request and route parity is unchanged. Build it in this order:
 *   1. Repository queries ported verbatim from the legacy model.
 *   2. One route at a time, at the LEGACY path; JSON envelope on every write.
 *   3. Template (shell + first page) and the Alpine page in assets/js/pages/.
 *   4. Playwright spec: tests/e2e/users.spec.ts (remove the fixme as each case passes).
 *
 * Target routes:
 *   POST /api/users -> create()
 *   PUT /api/users/{id} -> update()
 *   DELETE /api/users/{id} -> delete()
 *
 * Target screens:
 *   GET /setting/users  (users_list.php)
 *   GET /setting/adduser  (add_user.php)
 *   GET /setting/edituser  (edit_user.php)
 *
 * Definition of done: config/docs/01-CONVENTIONS.md section 12.
 */
final class UserController
{
}