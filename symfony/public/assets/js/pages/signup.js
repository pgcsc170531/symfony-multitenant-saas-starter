// F7.4 — Self-service signup  (wave 7)
// Screens:  *   POST /api/signup -> submit()
 *   GET /api/signup/status -> status()

// STATUS: scaffold only. Declare Alpine.data('signupPage', ...) inside
// document.addEventListener('alpine:init', ...) and call the API through
// /assets/js/api.js so CSRF and the JSON envelope are handled in one place.