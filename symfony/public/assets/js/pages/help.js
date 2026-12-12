// F0.3 — In-app manual and help  (wave 0)
// Screens:  *   GET /help -> index()
 *   GET /help/{slug} -> page()
 *   GET /help?q= -> index()

// STATUS: scaffold only. Declare Alpine.data('helpPage', ...) inside
// document.addEventListener('alpine:init', ...) and call the API through
// /assets/js/api.js so CSRF and the JSON envelope are handled in one place.