---
title: Signing In
route: auth/admin, auth/login
summary: How to sign in, what each role sees after login, and what to do when a password is refused.
---

# Signing In

One login for the whole system. What you see afterwards depends on your role, not on
this screen.

## Signing in

1. Open the shop's address in the browser (it should be saved on the till as a home
   screen icon).
2. Enter your **email** and **password**.
3. You land on the **Dashboard**, or straight on the **POS** if your role is
   till-only.

The language can be changed on the login screen — English, French or Arabic.

## After login, by role

| Role | First screen | What they can reach |
|---|---|---|
| Super Admin | Dashboard | Everything |
| Admin | Dashboard | Everything except ownership-only actions |
| Manager | Dashboard | Their outlet: sales, stock, repayments, reports |
| Staff | POS | The till, held bills |
| Shipper | Dashboard | Online store deliveries |

## Password problems

- **Forgotten:** only an admin can reset it (Settings → Users → Change Password).
  There is no email reset in this software — ask.
- **Refused but correct:** check the email, not the name. The login is the email
  address, exactly as the admin typed it.
- **Account suspended:** the message says so; ask the admin to reactivate or change
  the role.

## Security habits that matter here

| Habit | Why |
|---|---|
| Your own login only | Every sale, discount and deletion is stamped with the account |
| Log out on a shared device | The next person inherits your permissions |
| Never on a stranger's phone | Sessions stay valid until logout |

## Common mistakes

- Two people using one account "because it is easier" — then no one can be held to a
  drawer difference.
- Changing your password to something the counter knows.
- Leaving a session open on the shop's tablet overnight.

## Related

- [Point of Sale](help/pos)
- [Dashboard](help/dashboard)
- [Cashier — day at the till](help/cashier-day-at-the-till)
