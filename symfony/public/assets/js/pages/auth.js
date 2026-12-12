// F0.1 — Authentication and session  (wave 0)
// Screens:  *   GET|POST /auth/login -> login()
 *   GET /auth/logout -> logout()
 *   GET /auth/admin -> admin()
 *   GET /api/session -> session()

// STATUS: scaffold only. Declare Alpine.data('authPage', ...) inside
// document.addEventListener('alpine:init', ...) and call the API through
// /assets/js/api.js so CSRF and the JSON envelope are handled in one place.