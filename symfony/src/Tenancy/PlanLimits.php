<?php

declare(strict_types=1);

namespace App\Tenancy;

/**
 * Plan limits — making `plans.max_users` mean something.
 *
 * Port of `application/libraries/Tenancy/PlanLimits.php`. Enforced where a
 * resource is actually created (user, outlet, product), because a page can be
 * bypassed and a create cannot.
 *
 * A limit of 0 means UNLIMITED, which is the plan editor's convention.
 *
 * Deliberately permissive on failure: if the registry cannot be read (demo host,
 * missing plan row), the write is allowed. Blocking a shop because the registry
 * hiccupped is worse than one request missing a limit; the authoritative number
 * is always the plan.
 */
final class PlanLimits
{
    /** @var array<string,array{label:string,table:string}> */
    private const RESOURCES = [
        'users' => ['label' => 'staff accounts', 'table' => 'users'],
        'outlets' => ['label' => 'outlets', 'table' => 'outlets'],
        'products' => ['label' => 'products', 'table' => 'products'],
    ];

    public function __construct(private readonly TenantContext $tenant)
    {
    }

    /**
     * Check a resource for the business this request is serving.
     *
     * @return array{allowed:bool,used:int,limit:int,resource:string,label:string,plan:string}
     */
    public function checkCurrent(string $resource, int $adding = 1): array
    {
        if (!isset(self::RESOURCES[$resource])) {
            return $this->allow($resource, 0, 0, '—');
        }

        $key = $this->tenant->isResolved() ? $this->tenant->key() : '';

        if ($key === '') {
            return $this->allow($resource, 0, 0, '—');
        }

        try {
            $plan = $this->tenant->registry()->landlordConnection()->fetchAssociative(
                'SELECT p.* FROM tenants t INNER JOIN plans p ON p.id = t.plan_id
                  WHERE t.tenant_key = ? LIMIT 1',
                [$key]
            );
        } catch (\Throwable) {
            return $this->allow($resource, 0, 0, '—');
        }

        if ($plan === false) {
            return $this->allow($resource, 0, 0, '—');
        }

        $limit = (int) ($plan['max_' . $resource] ?? 0);
        $used = $this->used($resource);
        $name = (string) ($plan['name'] ?? '—');

        if ($limit === 0) {
            return $this->allow($resource, $used, 0, $name);
        }

        return [
            'allowed' => ($used + max(0, $adding)) <= $limit,
            'used' => $used,
            'limit' => $limit,
            'resource' => $resource,
            'label' => self::RESOURCES[$resource]['label'],
            'plan' => $name,
        ];
    }

    /** Usage in this business's own database — a cheap COUNT, no privileges. */
    public function used(string $resource): int
    {
        if (!isset(self::RESOURCES[$resource])) {
            return 0;
        }

        $table = self::RESOURCES[$resource]['table'];

        try {
            if (!$this->tenant->db()->createSchemaManager()->tablesExist([$table])) {
                return 0;
            }

            return (int) $this->tenant->db()->fetchOne('SELECT COUNT(*) FROM ' . $table);
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * The sentence a refused write shows. It names the plan and the number, so
     * the shop knows this is a limit and not a bug (same words as the legacy).
     *
     * @param array{allowed:bool,used:int,limit:int,resource:string,label:string,plan:string} $check
     */
    public function message(array $check): string
    {
        return 'Your ' . $check['plan'] . ' plan allows ' . $check['limit'] . ' '
            . $check['label'] . ' and you already have ' . $check['used'] . '.'
            . ' Upgrade the plan or remove one first.';
    }

    /**
     * @return array{allowed:bool,used:int,limit:int,resource:string,label:string,plan:string}
     */
    private function allow(string $resource, int $used, int $limit, string $plan): array
    {
        return [
            'allowed' => true,
            'used' => $used,
            'limit' => $limit,
            'resource' => $resource,
            'label' => self::RESOURCES[$resource]['label'] ?? $resource,
            'plan' => $plan,
        ];
    }
}
