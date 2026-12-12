// F1.1 — Outlets  (wave 1)
// Screens:  *   POST /api/outlets -> create()
 *   PUT /api/outlets/{id} -> update()
 *   DELETE /api/outlets/{id} -> delete()

// STATUS: scaffold only. Declare Alpine.data('outletsPage', ...) inside
// document.addEventListener('alpine:init', ...) and call the API through
// /assets/js/api.js so CSRF and the JSON envelope are handled in one place.