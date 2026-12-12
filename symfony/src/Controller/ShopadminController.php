<?php

declare(strict_types=1);

namespace App\Controller;

/**
 * F6.2 — Store admin  (wave 6)
 *
 * Legacy: application/controllers/Shopadmin.php
 * Depends on: F6.1
 *
 * STATUS: scaffold only. NO route is registered, so this class cannot serve a
 * request and route parity is unchanged. Build it in this order:
 *   1. Repository queries ported verbatim from the legacy model.
 *   2. One route at a time, at the LEGACY path; JSON envelope on every write.
 *   3. Template (shell + first page) and the Alpine page in assets/js/pages/.
 *   4. Playwright spec: tests/e2e/shopadmin.spec.ts (remove the fixme as each case passes).
 *
 * Target routes:
 *   POST /api/shopadmin/orders/{id}/status -> status()
 *   POST /api/shopadmin/access/{id}/activate -> activate()
 *   POST /api/shopadmin/payments/{id}/confirm -> confirmPayment()
 *
 * Target screens:
 *   GET /shopadmin  (shopadmin/orders.php)
 *   GET /shopadmin/orders  (shopadmin/orders.php)
 *   GET /shopadmin/order_detail  (shopadmin/order_detail.php)
 *   GET /shopadmin/access_requests  (shopadmin/access_requests.php)
 *   GET /shopadmin/customers  (shopadmin/customers.php)
 *   GET /shopadmin/payments  (shopadmin/payments.php)
 *   GET /shopadmin/shipping  (shopadmin/shipping.php)
 *
 * Definition of done: config/docs/01-CONVENTIONS.md section 12.
 */
final class ShopadminController
{
}