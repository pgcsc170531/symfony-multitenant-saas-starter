<?php

declare(strict_types=1);

namespace App\Tenancy;

/**
 * A group action the rule refused. Carries the code of `CompanyGroup` so the
 * controller can answer with the right sentence in the operator's language.
 */
final class GroupRefusedException extends \RuntimeException
{
    public function __construct(public readonly string $reason, string $message = '')
    {
        parent::__construct($message !== '' ? $message : $reason);
    }
}
