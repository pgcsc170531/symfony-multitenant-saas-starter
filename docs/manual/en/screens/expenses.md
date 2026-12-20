---
title: Expenses
route: expenses/view, expenses, expenses/addNewExpenses, expenses/editExpenses, expenses/searchExpenses
permission: expenses.view
summary: Money that leaves the business that is not stock — and its categories.
---

# Expenses

Rent, fuel, wages, transport, repairs. Money spent to keep the shop open, kept
separate from stock purchases so the profit figure means something.

## The list

- Filter by date range, outlet and category.
- Each row shows the date, category, reason, amount and who recorded it.
- **Add**, **Edit** and **Delete** are separate permissions.

## Export

**Export To Excel** downloads the expenses that match the current filters —
number, category, outlet and date range — with a total line at the foot. A range
with no expenses gives the column headings only.

## Recording an expense

1. **Add Expense** → pick the **category** from the search list (typing filters it; you
   must click the category, not just type it), then the amount.
2. Choose the outlet and the date.
3. Write a **reason** a stranger could understand ("generator diesel, week 12").
4. Save, then print the voucher if your shop needs a signature.

> Every expense reduces profit. That is the point — but it is also why the reason
> field matters more than any other field on this form.

## Categories

`expenses/expense_category` manages the list. Keep it short and stable: reports
compare month to month, and renaming a category breaks that comparison.

## Expenses vs purchase orders

| | Expenses | Purchase orders |
|---|---|---|
| What | Running costs | Stock you will resell |
| Stock changes | No | Yes |
| Appears in profit | Yes | Only as cost of goods sold |

Putting stock purchases in **Expenses** doubles the cost in your profit figure.

## Common mistakes

- Recording a stock purchase as an expense.
- Vague reasons ("misc", "shop") that nobody can check a year later.
- Backdating an expense into a closed month — the reports for that month change.

## Who can do what

| Action | Permission |
|---|---|
| View | `expenses.view` |
| Add / Edit / Delete | `expenses.add` / `expenses.edit` / `expenses.delete` |

## Related

- [Expense Categories](help/expense-categories)
- [Profit & Loss](help/profit-and-loss)
