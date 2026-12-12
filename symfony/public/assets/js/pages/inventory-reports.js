// F3.3 — Inventory reports and expiry  (wave 3)
// Screens:  *   GET /api/reports/product-movement -> movement()
 *   GET /api/inventory/expiry -> expiry()
 *   GET /api/inventory/export -> export()

// STATUS: scaffold only. Declare Alpine.data('inventory-reportsPage', ...) inside
// document.addEventListener('alpine:init', ...) and call the API through
// /assets/js/api.js so CSRF and the JSON envelope are handled in one place.