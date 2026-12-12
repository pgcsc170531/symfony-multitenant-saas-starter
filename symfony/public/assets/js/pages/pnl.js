// F3.1 — Profit and loss  (wave 3)
// Screens:  *   GET /api/pnl/summary -> summary()
 *   GET /api/pnl/report -> report()
 *   GET /api/pnl/graph -> graph()
 *   GET /api/pnl/export -> export()

// STATUS: scaffold only. Declare Alpine.data('pnlPage', ...) inside
// document.addEventListener('alpine:init', ...) and call the API through
// /assets/js/api.js so CSRF and the JSON envelope are handled in one place.