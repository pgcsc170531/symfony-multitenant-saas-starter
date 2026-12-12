// F7.1 — Landlord console: auth and dashboard  (wave 7)
// Screens:  *   GET|POST /landlord/login -> login()
 *   GET /landlord/logout -> logout()
 *   GET /api/landlord/health -> health()

// STATUS: scaffold only. Declare Alpine.data('landlord-authPage', ...) inside
// document.addEventListener('alpine:init', ...) and call the API through
// /assets/js/api.js so CSRF and the JSON envelope are handled in one place.