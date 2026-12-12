// F5.3 — Notifications  (wave 5)
// Screens:  *   GET /api/notifications -> feed()
 *   GET /api/notifications/unread -> count()
 *   POST /api/notifications/{id}/read -> read()
 *   POST /api/notifications/read-all -> readAll()

// STATUS: scaffold only. Declare Alpine.data('notificationsPage', ...) inside
// document.addEventListener('alpine:init', ...) and call the API through
// /assets/js/api.js so CSRF and the JSON envelope are handled in one place.