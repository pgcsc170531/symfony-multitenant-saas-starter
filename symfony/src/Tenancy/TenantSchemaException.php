<?php

declare(strict_types=1);

namespace App\Tenancy;

/**
 * A privileged schema operation failed.
 *
 * A named exception (not a bare RuntimeException) so the provisioner can say
 * *which* step failed and the worker can log the sentence a human reads, while
 * the class itself stays free of any policy: nothing here decides whether a
 * business is retried, failed or left alone.
 */
final class TenantSchemaException extends \RuntimeException
{
}
