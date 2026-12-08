<?php

namespace App\Tenancy;

/**
 * Thrown when the registry cannot be read. Every caller fails CLOSED (503) —
 * the same decision the legacy TenantResolver makes by returning `false`.
 */
final class RegistryUnavailableException extends \RuntimeException
{
}
