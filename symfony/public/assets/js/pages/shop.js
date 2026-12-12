// F6.1 — Customer storefront  (wave 6)
// Screens:  *   GET /api/shop/catalog -> catalog()
 *   POST /api/shop/checkout -> checkout()
 *   POST /api/shop/orders/{id}/proof -> proof()

// STATUS: scaffold only. Declare Alpine.data('shopPage', ...) inside
// document.addEventListener('alpine:init', ...) and call the API through
// /assets/js/api.js so CSRF and the JSON envelope are handled in one place.