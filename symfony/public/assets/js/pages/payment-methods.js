// F1.4 — Payment methods  (wave 1)
// Screens:  *   POST /api/payment-methods -> create()
 *   PUT /api/payment-methods/{id} -> update()
 *   DELETE /api/payment-methods/{id} -> delete()

// STATUS: scaffold only. Declare Alpine.data('payment-methodsPage', ...) inside
// document.addEventListener('alpine:init', ...) and call the API through
// /assets/js/api.js so CSRF and the JSON envelope are handled in one place.