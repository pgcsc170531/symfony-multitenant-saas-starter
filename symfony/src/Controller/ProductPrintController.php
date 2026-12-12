<?php

declare(strict_types=1);

namespace App\Controller;

/**
 * F4.4 — Product printing and photos  (wave 4)
 *
 * Legacy: application/controllers/Products.php :: print_label, printBarcode, print_price_list; product image upload
 * Depends on: F0.4
 *
 * STATUS: scaffold only. NO route is registered, so this class cannot serve a
 * request and route parity is unchanged. Build it in this order:
 *   1. Repository queries ported verbatim from the legacy model.
 *   2. One route at a time, at the LEGACY path; JSON envelope on every write.
 *   3. Template (shell + first page) and the Alpine page in assets/js/pages/.
 *   4. Playwright spec: tests/e2e/product-print-media.spec.ts (remove the fixme as each case passes).
 *
 * Target routes:
 *   GET /products/print_label?id= -> label()
 *   GET /products/printBarcode?id= -> barcode()
 *   POST /api/products/{id}/image -> upload()
 *
 * Target screens:
 *   GET /products/print_label  (print_label.php)
 *   GET /products/printBarcode  (print_barcode.php)
 *   GET /products/print_price_list  (print_price_list.php)
 *
 * Definition of done: config/docs/01-CONVENTIONS.md section 12.
 */
final class ProductPrintController
{
}