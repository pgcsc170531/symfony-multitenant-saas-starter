<?php

declare(strict_types=1);

namespace App\Security;

use App\Repository\LandlordRolePermissionRepository;

/**
 * F7.2 — what the signed-in operator may do in the platform console.
 *
 * One question, asked exactly once per request — in the console controller's
 * `guard()` — and one answer shape: a flat list of permission keys.
 *
 * Where the list comes from:
 *   • `owner`  — every key, without reading the table. The vendor's own account
 *                must never be locked out of its own console by a missing row
 *                (the same reason PaySync's owner role is implicit);
 *   • anyone else — `landlord_role_permissions` for the operator's role. A role
 *                with no rows gets nothing: fail closed. A refusal is a 403 an
 *                operator can read, and an audit row, never a silent pass.
 *
 * The table is read through the REGISTRY connection only: this class never
 * touches a business database.
 */
final class ConsolePermissions
{
    public function __construct(private readonly LandlordRolePermissionRepository $repository)
    {
    }

    /**
     * @param  array<string,mixed> $operator the signed-in operator row
     * @return array<int,string>   permission keys
     */
    public function forOperator(array $operator): array
    {
        $role = (string) ($operator['role'] ?? '');

        if ($role === ConsolePermissionCatalogue::OWNER) {
            return ConsolePermissionCatalogue::resolve($role, []);
        }

        if ($role === '') {
            return [];
        }

        return ConsolePermissionCatalogue::resolve($role, $this->repository->forRole($role));
    }

    /**
     * @param array<string,mixed> $operator
     */
    public function allows(array $operator, string $permission): bool
    {
        if (!ConsolePermissionCatalogue::knows($permission)) {
            // A typo in a route's requirement must lock the route, not open it.
            return false;
        }

        return \in_array($permission, $this->forOperator($operator), true);
    }
}
