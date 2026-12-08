<?php

namespace App\Domain;

/**
 * A refusal the CASHIER has to read — bad basket, below cost, credit on a walk-in.
 *
 * Carries a field name so the till can highlight the offending row, and its own HTTP
 * status so the API answers honestly (422 for a business-rule refusal, 409 for a
 * conflict). Nothing here is a stack trace.
 */
final class SaleRefused extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $field = '',
        public readonly int $status = 422,
    ) {
        parent::__construct($message);
    }
}
