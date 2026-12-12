// F7.2 — Landlord console: tenants, plans, invoices, claims, audit, jobs  (wave 7)
// Screens:  *   POST /api/landlord/tenants -> create()
 *   POST /api/landlord/invoices -> issue()
 *   POST /api/landlord/claims/{id}/approve -> approve()
 *   GET /api/landlord/jobs -> jobs()

// STATUS: scaffold only. Declare Alpine.data('landlord-modulesPage', ...) inside
// document.addEventListener('alpine:init', ...) and call the API through
// /assets/js/api.js so CSRF and the JSON envelope are handled in one place.