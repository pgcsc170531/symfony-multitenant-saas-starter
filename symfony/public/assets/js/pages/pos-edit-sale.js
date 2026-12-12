// F4.2 — POS edit sale and audit  (wave 4)
// Screens:  *   PUT /api/sales/{id} -> update()
 *   GET /api/sales/{id}/edits -> edits()

// STATUS: scaffold only. Declare Alpine.data('pos-edit-salePage', ...) inside
// document.addEventListener('alpine:init', ...) and call the API through
// /assets/js/api.js so CSRF and the JSON envelope are handled in one place.