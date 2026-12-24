<?php

declare(strict_types=1);

namespace App\Tenancy;

/**
 * The group rule, on its own, so it can be read and tested without a database.
 *
 * A **group** is one HQ tenant and the branches under it (`tenants.parent_tenant_id`).
 * Depth is **1** in v1 (E11): a branch is never a parent, and a tenant that
 * already has a parent is never adopted by a second one. The HQ is the group's
 * payer; a child in `billing_mode='group'` is never invoiced on its own.
 *
 * `refusal()` answers one question — may this tenant become a branch of that
 * HQ? — with a stable code the controller turns into a sentence, or `null` when
 * the answer is yes. Pure on purpose: no session, no DB, no request.
 */
final class CompanyGroup
{
    /** The tenant cannot be made a branch of itself. */
    public const SELF = 'self';

    /** The parent must be an HQ: a business with no parent of its own, and no children. */
    public const NOT_A_PARENT = 'not_a_parent';

    /** The tenant already belongs to a group. */
    public const ALREADY_IN_GROUP = 'already_in_group';

    /** The tenant is itself an HQ (it has children), so it cannot be a branch. */
    public const HAS_CHILDREN = 'has_children';

    /** A closed tenant takes no part in a group. */
    public const CLOSED = 'closed';

    /**
     * @param array<string,mixed> $child the tenant that would become a branch
     * @param array<string,mixed> $hq    the tenant that would become its HQ
     * @param bool                $childHasChildren true when the child already has children of its own
     *
     * @return string|null a code from this class, or null when the attach is allowed
     */
    public static function refusal(array $child, array $hq, bool $childHasChildren = false): ?string
    {
        $childId = (int) ($child['id'] ?? 0);
        $hqId = (int) ($hq['id'] ?? 0);

        if ($childId === 0 || $hqId === 0 || $childId === $hqId) {
            return self::SELF;
        }

        if ((string) ($child['status'] ?? '') === 'closed' || (string) ($hq['status'] ?? '') === 'closed') {
            return self::CLOSED;
        }

        if (($child['parent_tenant_id'] ?? null) !== null) {
            return self::ALREADY_IN_GROUP;
        }

        if ($childHasChildren) {
            return self::HAS_CHILDREN;
        }

        // The HQ: a business, no parent of its own, and not an agency —
        // an agency is a different tier (10 §1) and runs no group.
        if (($hq['parent_tenant_id'] ?? null) !== null
            || (string) ($hq['kind'] ?? 'business') !== 'business'
            || ($hq['status'] ?? '') === 'requested'
            || ($hq['status'] ?? '') === 'failed') {
            return self::NOT_A_PARENT;
        }

        return null;
    }

    /** True when the tenant is a parent of somebody (it has children). */
    public static function isParent(int $children): bool
    {
        return $children > 0;
    }

    /**
     * What the console prints for the tenant: `hq` (a parent), `branch`, or
     * `solo` (not in a group).
     *
     * @param array<string,mixed> $tenant
     */
    public static function role(array $tenant, int $children): string
    {
        if (($tenant['parent_tenant_id'] ?? null) !== null) {
            return 'branch';
        }

        return $children > 0 ? 'hq' : 'solo';
    }
}
