// F6.2 — Store admin  (wave 6)
// Screens:  *   POST /api/shopadmin/orders/{id}/status -> status()
 *   POST /api/shopadmin/access/{id}/activate -> activate()
 *   POST /api/shopadmin/payments/{id}/confirm -> confirmPayment()

// STATUS: scaffold only. Declare Alpine.data('shopadminPage', ...) inside
// document.addEventListener('alpine:init', ...) and call the API through
// /assets/js/api.js so CSRF and the JSON envelope are handled in one place.