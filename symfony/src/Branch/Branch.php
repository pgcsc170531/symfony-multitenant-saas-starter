<?php

declare(strict_types=1);

namespace App\Branch;

/**
 * One branch as the report needs it. A branch is a **tenant**, not an outlet
 * (docs/online/BRANCH_NETWORK.md §2).
 *
 * In `db` mode (development fallback) `baseUrl`/`token` are null and `key` is the
 * legacy group suffix (`duara`, …). In `api` mode `key` is the branch tenant key
 * and the endpoint/token come from the registry link.
 */
final class Branch
{
    public function __construct(
        public readonly string $key,
        public readonly string $name,
        public readonly ?string $baseUrl = null,
        public readonly ?string $token = null,
    ) {
    }

    public function isRemote(): bool
    {
        return $this->baseUrl !== null && $this->baseUrl !== '' && $this->token !== null && $this->token !== '';
    }
}
