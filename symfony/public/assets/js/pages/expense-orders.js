// F5.4 — Expense orders  (wave 5)
// Screens:  *   POST /api/expense-orders -> create()
 *   POST /api/expense-orders/{id}/return -> return()
 *   GET /expenseorder/printReturn -> print()

// STATUS: scaffold only. Declare Alpine.data('expense-ordersPage', ...) inside
// document.addEventListener('alpine:init', ...) and call the API through
// /assets/js/api.js so CSRF and the JSON envelope are handled in one place.