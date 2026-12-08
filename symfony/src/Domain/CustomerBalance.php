<?php

namespace App\Domain;

/**
 * A customer's account position — the arithmetic, written ONCE.
 *
 * Ported verbatim from the CI3 code (`Constant_model::customer_balances()`,
 * `Customers_model::customer_totals_one()`), because three screens already
 * depend on the answer being identical:
 *
 *     balance = carry                        <- what the previous software said they owed
 *             + SUM(unpaid orders)           <- what they still owe on sales
 *             + SUM(ledger debits)           <- manual adjustments in their favour
 *             - SUM(ledger credits)          <- money received
 *
 *     > 0  the customer owes the shop
 *     < 0  the shop holds their money
 *     == 0 settled
 *
 * The carry rule is the subtle part and must not be "tidied": once a customer
 * has had any money recorded, `customer_balance_carry` freezes the debt that
 * existed at that moment and only orders AFTER `order_id_mark` count. Before
 * that, an order counts when `vt_status = '0'` (unpaid). Both branches are
 * expressed below as SQL fragments so every screen uses the same one.
 */
final class CustomerBalance
{
    /**
     * Joins the carry row for the order alias. `deleted_at IS NULL` so a reversed
     * carry falls back to the legacy rule.
     */
    public const CARRY_JOIN = 'LEFT JOIN customer_balance_carry cbc'
        . ' ON cbc.customer_id = o.customer_id AND cbc.deleted_at IS NULL';

    /**
     * The orders that are still a debt. A customer with no carry row is on the
     * legacy `vt_status` rule; one who has been carried counts only later orders.
     */
    public const ORDERS_DUE = "(cbc.customer_id IS NULL AND o.vt_status = '0')"
        . ' OR (cbc.customer_id IS NOT NULL AND o.id > cbc.order_id_mark)';

    /**
     * What an unpaid order contributes. GREATEST(…, 0) is part of the definition:
     * an over-paid sale contributes 0, never a negative that eats another debt.
     */
    public const ORDER_DUE_AMOUNT = 'GREATEST(o.grandtotal - COALESCE(o.paid_amt, 0), 0)';

    /** @param array<string,float|int> $parts carry, orders_due, ledger_debits, ledger_credits */
    public static function balance(array $parts): float
    {
        return round(
            (float) ($parts['carry'] ?? 0)
            + (float) ($parts['orders_due'] ?? 0)
            + (float) ($parts['ledger_debits'] ?? 0)
            - (float) ($parts['ledger_credits'] ?? 0),
            2
        );
    }

    /**
     * Settled means "within a cent". Floating point must never keep a paid-up
     * account locked, and the legacy code uses the same 0.01 tolerance.
     */
    public static function isSettled(float $balance): bool
    {
        return abs($balance) < 0.01;
    }

    /** @return array<string,float|int> */
    public static function blank(): array
    {
        return [
            'carry' => 0.0,
            'orders_due' => 0.0,
            'ledger_debits' => 0.0,
            'ledger_credits' => 0.0,
            'orders' => 0,
            'ledger_rows' => 0,
            'balance' => 0.0,
        ];
    }
}
