// F1.5 — Business profile and system settings  (wave 1)
// Screens:  *   GET /setting/system_setting -> legacy redirect to business_profile
 *   POST /api/business-profile -> save()

// STATUS: scaffold only. Declare Alpine.data('business-profilePage', ...) inside
// document.addEventListener('alpine:init', ...) and call the API through
// /assets/js/api.js so CSRF and the JSON envelope are handled in one place.