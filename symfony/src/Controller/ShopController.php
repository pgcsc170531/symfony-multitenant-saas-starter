<?php

declare(strict_types=1);

namespace App\Controller;

/**
 * F6.1 — Customer storefront  (wave 6)
 *
 * Legacy: application/controllers/Shop.php
 * Depends on: F0.1
 *
 * STATUS: scaffold only. NO route is registered, so this class cannot serve a
 * request and route parity is unchanged. Build it in this order:
 *   1. Repository queries ported verbatim from the legacy model.
 *   2. One route at a time, at the LEGACY path; JSON envelope on every write.
 *   3. Template (shell + first page) and the Alpine page in assets/js/pages/.
 *   4. Playwright spec: tests/e2e/shop.spec.ts (remove the fixme as each case passes).
 *
 * Target routes:
 *   GET /api/shop/catalog -> catalog()
 *   POST /api/shop/checkout -> checkout()
 *   POST /api/shop/orders/{id}/proof -> proof()
 *
 * Target screens:
 *   GET /shop  (shop/home.php)
 *   GET /shop/login  (shop/login.php)
 *   GET /shop/order  (shop/order.php)
 *   GET /shop/my_orders  (shop/home.php)
 *   GET /shop/unavailable  (shop/unavailable.php)
 *
 * Definition of done: config/docs/01-CONVENTIONS.md section 12.
 */
final class ShopController
{
}