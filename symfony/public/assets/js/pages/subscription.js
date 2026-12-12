// F7.5 — Subscription desk and billing webhook  (wave 7)
// Screens:  *   POST /api/subscription/claim -> claim()
 *   POST /api/subscription/pay -> pay()
 *   POST /billing/webhook -> webhook()

// STATUS: scaffold only. Declare Alpine.data('subscription-billingPage', ...) inside
// document.addEventListener('alpine:init', ...) and call the API through
// /assets/js/api.js so CSRF and the JSON envelope are handled in one place.