<?php

declare(strict_types=1);

namespace App\Controller;

/**
 * F5.3 — Notifications  (wave 5)
 *
 * Legacy: application/controllers/Notification.php
 * Depends on: F0.1
 *
 * STATUS: scaffold only. NO route is registered, so this class cannot serve a
 * request and route parity is unchanged. Build it in this order:
 *   1. Repository queries ported verbatim from the legacy model.
 *   2. One route at a time, at the LEGACY path; JSON envelope on every write.
 *   3. Template (shell + first page) and the Alpine page in assets/js/pages/.
 *   4. Playwright spec: tests/e2e/notifications.spec.ts (remove the fixme as each case passes).
 *
 * Target routes:
 *   GET /api/notifications -> feed()
 *   GET /api/notifications/unread -> count()
 *   POST /api/notifications/{id}/read -> read()
 *   POST /api/notifications/read-all -> readAll()
 *
 * Target screens:
 *   GET /notification  (notifications_list.php)
 *
 * Definition of done: config/docs/01-CONVENTIONS.md section 12.
 */
final class NotificationController
{
}