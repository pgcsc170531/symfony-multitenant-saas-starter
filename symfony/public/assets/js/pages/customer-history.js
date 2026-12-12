// F2.2 — Customer history and statement  (wave 2)
// Screens:  *   GET /api/customers/{id}/history -> sales()
 *   GET /api/customers/{id}/ledger -> ledger()
 *   GET /api/customers/{id}/payments -> payments()
 *   GET /api/customers/{id}/statement -> statement()

// STATUS: scaffold only. Declare Alpine.data('customer-historyPage', ...) inside
// document.addEventListener('alpine:init', ...) and call the API through
// /assets/js/api.js so CSRF and the JSON envelope are handled in one place.