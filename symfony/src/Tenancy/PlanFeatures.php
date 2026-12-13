<?php

namespace App\Tenancy;

/**
 * Plan features — the `plans.features` key list (landlord registry).
 *
 * `PlanLimits` answers "how many"; this answers "may this tenant use it at all".
 * The branch capability is the feature key `branches` (docs/online/BRANCH_NETWORK.md
 * §4.1): it lets a tenant create child tenants under it and use group links.
 * The free supply link is deliberately **not** gated here.
 */
final class PlanFeatures
{
    public function __construct(private readonly TenantContext $tenant)
    {
    }

    public function has(string $feature): bool
    {
        $key = $this->tenant->isResolved() ? $this->tenant->key() : '';

        if ($key === '') {
            return false;
        }

        try {
            $row = $this->tenant->registry()->landlordConnection()->fetchAssociative(
                'SELECT p.features FROM tenants t INNER JOIN plans p ON p.id = t.plan_id
                  WHERE t.tenant_key = ? LIMIT 1',
                [$key]
            );
        } catch (\Throwable) {
            return false;
        }

        if ($row === false) {
            return false;
        }

        $keys = array_filter(array_map('trim', explode(',', (string) ($row['features'] ?? ''))));

        return \in_array($feature, $keys, true);
    }
}
