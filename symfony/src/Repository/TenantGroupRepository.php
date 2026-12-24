<?php

declare(strict_types=1);

namespace App\Repository;

use App\Security\LinkToken;
use App\Tenancy\CompanyGroup;
use App\Tenancy\GroupRefusedException;
use App\Tenancy\Registry;
use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Groups of companies (07) — the registry side.
 *
 * A group is `tenants.parent_tenant_id` plus the `tenant_links` row with
 * `grade='group'` that carries the branch API token. This class is the only
 * place that writes either, so the console action and the future adoption
 * command (`app:tenant:adopt --parent=`) can never produce half a group.
 *
 * Nothing here reads a business database: a group is a registry fact.
 */
final class TenantGroupRepository
{
    public function __construct(
        private readonly Registry $registry,
        private readonly LinkToken $tokens,
        #[Autowire('%env(SP_BASE_DOMAIN)%')] private readonly string $baseDomain,
    ) {
    }

    private function db(): Connection
    {
        return $this->registry->landlordConnection();
    }

    /**
     * The branches of an HQ, oldest first, with the two facts the console shows.
     *
     * @return list<array<string,mixed>>
     */
    public function children(int $hqId): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                'SELECT t.id, t.tenant_key, t.name, t.status, t.billing_mode, t.contact_email,
                        p.name AS plan_name,'
                . ' (SELECT MAX(s.period_end) FROM subscriptions s'
                . '   WHERE s.tenant_id = t.id'
                . '     AND s.status IN (\'trialing\',\'active\',\'past_due\')) AS period_end'
                . ' FROM tenants t'
                . ' LEFT JOIN plans p ON p.id = t.plan_id'
                . ' WHERE t.parent_tenant_id = ?'
                . ' ORDER BY t.name ASC',
                [$hqId]
            );
        } catch (\Throwable) {
            return [];
        }
    }

    public function childCount(int $tenantId): int
    {
        try {
            return (int) $this->db()->fetchOne('SELECT COUNT(*) FROM tenants WHERE parent_tenant_id = ?', [$tenantId]);
        } catch (\Throwable) {
            return 0;
        }
    }

    /** @return array<string,mixed>|null the HQ a tenant belongs to */
    public function parent(int $tenantId): ?array
    {
        $row = $this->db()->fetchAssociative(
            'SELECT h.id, h.tenant_key, h.name, h.status, h.contact_email
               FROM tenants t
              INNER JOIN tenants h ON h.id = t.parent_tenant_id
              WHERE t.id = ? LIMIT 1',
            [$tenantId]
        );

        return $row === false ? null : $row;
    }

    /**
     * The HQs this tenant could be attached to: businesses that are nobody's
     * branch and are not closed.
     *
     * @return list<array<string,mixed>>
     */
    public function candidateParents(int $tenantId): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                "SELECT t.id, t.tenant_key, t.name, t.status
                   FROM tenants t
                  WHERE t.id <> ?
                    AND t.parent_tenant_id IS NULL
                    AND t.kind = 'business'
                    AND t.status IN ('active','suspended','pending_activation','provisioning','requested')
               ORDER BY t.name ASC",
                [$tenantId]
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Make `$childId` a branch of `$hqId`: the parent pointer, the billing
     * mode, and the group link (a fresh token) in one transaction.
     *
     * @return array{link_id:int,child_id:int,hq_id:int}
     *
     * @throws GroupRefusedException with the code of the rule that refused it
     */
    public function attach(int $childId, int $hqId, int $operatorId): array
    {
        $child = $this->tenant($childId);
        $hq = $this->tenant($hqId);

        if ($child === null || $hq === null) {
            throw new GroupRefusedException(CompanyGroup::SELF);
        }

        $refusal = CompanyGroup::refusal($child, $hq, $this->childCount($childId) > 0);

        if ($refusal !== null) {
            throw new GroupRefusedException($refusal);
        }

        $now = date('Y-m-d H:i:s');

        try {
            $this->db()->beginTransaction();

            $this->db()->update('tenants', [
                'parent_tenant_id' => $hqId,
                'billing_mode' => 'group',
                'updated_datetime' => $now,
            ], ['id' => $childId]);

            $linkId = $this->upsertLink($child, $hqId, $operatorId, $now);

            $this->db()->commit();
        } catch (\Throwable $e) {
            $this->rollBackQuietly();

            throw $e instanceof GroupRefusedException ? $e : new \RuntimeException('Could not attach the branch.', 0, $e);
        }

        return ['link_id' => $linkId, 'child_id' => $childId, 'hq_id' => $hqId];
    }

    /**
     * Create (or refresh) the `grade='group'` link and its token for a branch
     * whose parent pointer is already written — how `app:tenant:adopt --parent=`
     * links a database it has just registered (09 §3).
     */
    public function ensureLink(int $childId, int $hqId, int $operatorId): int
    {
        $child = $this->tenant($childId);

        if ($child === null) {
            throw new GroupRefusedException(CompanyGroup::SELF);
        }

        $now = date('Y-m-d H:i:s');

        try {
            $this->db()->beginTransaction();
            $linkId = $this->upsertLink($child, $hqId, $operatorId, $now);
            $this->db()->commit();
        } catch (\Throwable $e) {
            $this->rollBackQuietly();

            throw new \RuntimeException('Could not link the branch.', 0, $e);
        }

        return $linkId;
    }

    /**
     * The one place a group link is written: `status='active'`, a fresh token,
     * the branch's public base URL.
     *
     * @param array<string,mixed> $child
     */
    private function upsertLink(array $child, int $hqId, int $operatorId, string $now): int
    {
        $childId = (int) $child['id'];
        $token = $this->tokens->generate();

        $existing = $this->db()->fetchAssociative(
            "SELECT id FROM tenant_links
              WHERE supplier_tenant_id = ? AND buyer_tenant_id = ? AND grade = 'group' LIMIT 1",
            [$hqId, $childId]
        );

        if ($existing === false) {
            $this->db()->insert('tenant_links', [
                'supplier_tenant_id' => $hqId,
                'buyer_tenant_id' => $childId,
                'status' => 'active',
                'grade' => 'group',
                'api_base_url' => $this->publicBase((string) $child['tenant_key']),
                'api_token_cipher' => $this->tokens->encrypt($token),
                'api_token_hash' => $this->tokens->hash($token),
                'api_token_rotated_at' => $now,
                'api_scopes' => 'report:read,documents:read,status:read',
                'requested_by' => $operatorId,
                'approved_by' => $operatorId,
                'approved_datetime' => $now,
                'created_datetime' => $now,
                'updated_datetime' => $now,
            ]);

            return (int) $this->db()->lastInsertId();
        }

        $linkId = (int) $existing['id'];

        $this->db()->executeStatement(
            'UPDATE tenant_links
                SET status = ?, grade = ?, api_base_url = ?, api_token_cipher = ?, api_token_hash = ?,
                    api_token_rotated_at = ?, approved_by = ?, approved_datetime = ?, updated_datetime = ?
              WHERE id = ?',
            [
                'active',
                'group',
                $this->publicBase((string) $child['tenant_key']),
                $this->tokens->encrypt($token),
                $this->tokens->hash($token),
                $now,
                $operatorId,
                $now,
                $now,
                $linkId,
            ]
        );

        return $linkId;
    }

    /**
     * Take a branch out of its group. The period already paid runs to its end
     * (G-Q4): the subscription is not touched here — the next invoice is the
     * branch's own again because `billing_mode` is `self`.
     */
    public function detach(int $childId, string $reason = ''): void
    {
        $now = date('Y-m-d H:i:s');
        $child = $this->tenant($childId);

        if ($child === null || $child['parent_tenant_id'] === null) {
            throw new GroupRefusedException(CompanyGroup::SELF);
        }

        $hqId = (int) $child['parent_tenant_id'];

        $this->db()->beginTransaction();

        try {
            $this->db()->update('tenants', [
                'parent_tenant_id' => null,
                'billing_mode' => 'self',
                'updated_datetime' => $now,
            ], ['id' => $childId]);

            $this->db()->executeStatement(
                "UPDATE tenant_links
                    SET status = 'revoked', notes = ?, updated_datetime = ?
                  WHERE supplier_tenant_id = ? AND buyer_tenant_id = ? AND grade = 'group'",
                [mb_substr($reason, 0, 255), $now, $hqId, $childId]
            );

            $this->db()->commit();
        } catch (\Throwable $e) {
            $this->rollBackQuietly();

            throw new \RuntimeException('Could not detach the branch.', 0, $e);
        }
    }

    /** @return array<string,mixed>|null */
    private function tenant(int $id): ?array
    {
        $row = $this->db()->fetchAssociative('SELECT * FROM tenants WHERE id = ? LIMIT 1', [$id]);

        return $row === false ? null : $row;
    }

    /** `<key>.<base domain>` on the port this request arrived on (one port, always). */
    private function publicBase(string $tenantKey): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') ? 'https' : 'http';
        $forwarded = (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '');

        if ($forwarded !== '') {
            $scheme = strtolower(trim(explode(',', $forwarded)[0]));
        }

        $port = '';

        if (!empty($_SERVER['HTTP_HOST']) && str_contains((string) $_SERVER['HTTP_HOST'], ':')) {
            $port = ':' . explode(':', (string) $_SERVER['HTTP_HOST'], 2)[1];
        }

        return $scheme . '://' . $tenantKey . '.' . $this->baseDomain . $port;
    }

    private function rollBackQuietly(): void
    {
        try {
            if ($this->db()->isTransactionActive()) {
                $this->db()->rollBack();
            }
        } catch (\Throwable) {
            // nothing to undo twice
        }
    }
}
