<?php

namespace App\Http;

/**
 * A refusal written FOR THE OPERATOR.
 *
 * An exception whose message is meant to be read on screen — "Your session token
 * expired. Reload the page and try again.", "This customer still owes…". The
 * exception listener passes these through untouched instead of replacing them with
 * the generic line for the status code, which is what makes a 403 say "you do not
 * have permission" even when the real cause is a stale token.
 */
final class Refusal extends \RuntimeException
{
    public function __construct(
        string $message,
        private readonly int $status = Json::BAD_REQUEST,
    ) {
        parent::__construct($message);
    }

    public function status(): int
    {
        return $this->status;
    }
}
