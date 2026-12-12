<?php

declare(strict_types=1);

namespace App\Controller;

/**
 * F7.5 — Subscription desk and billing webhook  (wave 7)
 *
 * Legacy: application/controllers/Subscription.php + Billing.php
 * Depends on: F7.2
 *
 * STATUS: scaffold only. NO route is registered, so this class cannot serve a
 * request and route parity is unchanged. Build it in this order:
 *   1. Repository queries ported verbatim from the legacy model.
 *   2. One route at a time, at the LEGACY path; JSON envelope on every write.
 *   3. Template (shell + first page) and the Alpine page in assets/js/pages/.
 *   4. Playwright spec: tests/e2e/subscription-billing.spec.ts (remove the fixme as each case passes).
 *
 * Target routes:
 *   POST /api/subscription/claim -> claim()
 *   POST /api/subscription/pay -> pay()
 *   POST /billing/webhook -> webhook()
 *
 * Target screens:
 *   GET /subscription  (subscription.php)
 *   GET /subscription/invoice  (subscription_document.php)
 *
 * Definition of done: config/docs/01-CONVENTIONS.md section 12.
 */
final class SubscriptionController
{
}