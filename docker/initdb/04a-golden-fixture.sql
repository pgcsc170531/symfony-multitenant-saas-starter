-- =============================================================================
-- Golden fixture — the demo tenant's money rows.
--
-- F8.1's golden suite (symfony/tests/Golden/FiguresTest.php, 00-PLAN §7) reads
-- the demo business and checks the app's balance rule against plain SQL. It
-- needs at least one customer on BOTH branches of the carry rule:
--
--   • carried — has a live `customer_balance_carry` row (the dump ships one for
--     customer 23: carry 450.00, order_id_mark 2);
--   • legacy  — no carry row at all (customer 24, created here).
--
-- A laptop's demo database had such rows from use; a fresh volume (CI, a new
-- clone) had none, so the golden suite had nothing to compare and failed on
-- purpose. This file makes the fixture deterministic.
--
-- Runs AFTER 04-clone-acme.sh (the shell glob sorts `04-` before `04a`), so
-- only `sp_demo` gets the rows — the `sp_acme` clone stays a clean second
-- business for the isolation sweep.
-- =============================================================================

USE `sp_demo`;

INSERT INTO `customers`
  (`id`, `fullname`, `email`, `mobile`, `created_user_id`, `created_datetime`,
   `current_balance`, `branch`, `shop_access_status`, `shop_password_is_temp`)
VALUES
  -- carried: carry 450.00 (dump) + 500.00 debit − 50.00 credit = 900.00
  (23, 'Ada (golden fixture, carried)', '', '', 1, NOW(), 900.00, 0, 'none', 0),
  -- legacy: no carry row — 300.00 debit − 100.00 credit = 200.00
  (24, 'Mama Ngozi (golden fixture, legacy)', '', '', 1, NOW(), 200.00, 0, 'none', 0);

INSERT INTO `customer_ledger`
  (`customer_id`, `entry_type`, `amount`, `payment_method_name`, `note`,
   `created_user_id`, `created_datetime`)
VALUES
  (23, 'debit',  500.00, 'Transfer', 'Golden fixture: sale on credit', 1, NOW()),
  (23, 'credit',  50.00, 'Cash',     'Golden fixture: part payment',   1, NOW()),
  (24, 'debit',  300.00, 'Transfer', 'Golden fixture: sale on credit', 1, NOW()),
  (24, 'credit', 100.00, 'Cash',     'Golden fixture: part payment',   1, NOW());
