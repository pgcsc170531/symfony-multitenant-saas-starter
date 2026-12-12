// F4.3 — POS offline queue and devices  (wave 4)
// Screens:  *   POST /api/pos/offline/sync -> sync()
 *   GET /api/pos/offline/bootstrap -> bootstrap()
 *   POST /api/pos/devices -> save()

// STATUS: scaffold only. Declare Alpine.data('pos-offlinePage', ...) inside
// document.addEventListener('alpine:init', ...) and call the API through
// /assets/js/api.js so CSRF and the JSON envelope are handled in one place.