<?php

declare(strict_types=1);

namespace App\Controller;

/**
 * F1.5 — Business profile and system settings  (wave 1)
 *
 * Legacy: application/controllers/Setting.php :: business_profile, save_business_profile, system_setting
 * Depends on: F0.1
 *
 * STATUS: scaffold only. NO route is registered, so this class cannot serve a
 * request and route parity is unchanged. Build it in this order:
 *   1. Repository queries ported verbatim from the legacy model.
 *   2. One route at a time, at the LEGACY path; JSON envelope on every write.
 *   3. Template (shell + first page) and the Alpine page in assets/js/pages/.
 *   4. Playwright spec: tests/e2e/business-profile.spec.ts (remove the fixme as each case passes).
 *
 * Target routes:
 *   GET /setting/system_setting -> legacy redirect to business_profile
 *   POST /api/business-profile -> save()
 *
 * Target screens:
 *   GET /setting/business_profile  (business_profile.php)
 *
 * Definition of done: config/docs/01-CONVENTIONS.md section 12.
 */
final class BusinessProfileController
{
}