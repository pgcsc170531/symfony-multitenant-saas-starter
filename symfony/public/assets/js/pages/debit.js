// F2.1 — Customer ledger: receive payment  (wave 2)
// Screens:  *   POST /api/ledger/payments -> receive()
 *   PUT /api/ledger/payments/{id} -> update()
 *   DELETE /api/ledger/payments/{id} -> softDelete()
 *   GET /api/customers/{id}/balance -> balance()
 *   GET /api/debit/customers?q= -> search()

// STATUS: scaffold only. Declare Alpine.data('ledger-receive-paymentPage', ...) inside
// document.addEventListener('alpine:init', ...) and call the API through
// /assets/js/api.js so CSRF and the JSON envelope are handled in one place.