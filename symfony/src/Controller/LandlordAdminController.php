<?php

declare(strict_types=1);

namespace App\Controller;

/**
 * F7.2 — Landlord console: tenants, plans, invoices, claims, audit, jobs  (wave 7)
 *
 * Legacy: application/controllers/landlord/Tenants.php, Plans.php, Invoices.php, Claims.php, Audit.php, Jobs.php, Billing.php
 * Depends on: F7.1
 *
 * STATUS: scaffold only. NO route is registered, so this class cannot serve a
 * request and route parity is unchanged. Build it in this order:
 *   1. Repository queries ported verbatim from the legacy model.
 *   2. One route at a time, at the LEGACY path; JSON envelope on every write.
 *   3. Template (shell + first page) and the Alpine page in assets/js/pages/.
 *   4. Playwright spec: tests/e2e/landlord-modules.spec.ts (remove the fixme as each case passes).
 *
 * Target routes:
 *   POST /api/landlord/tenants -> create()
 *   POST /api/landlord/invoices -> issue()
 *   POST /api/landlord/claims/{id}/approve -> approve()
 *   GET /api/landlord/jobs -> jobs()
 *
 * Target screens:
 *   GET /landlord/tenants  (landlord/tenants)
 *   GET /landlord/plans  (landlord/plans)
 *   GET /landlord/invoices  (landlord/invoices)
 *   GET /landlord/claims  (landlord/claims)
 *   GET /landlord/audit  (landlord/audit)
 *   GET /landlord/jobs  (landlord/jobs)
 *
 * Definition of done: config/docs/01-CONVENTIONS.md section 12.
 */
final class LandlordAdminController
{
}