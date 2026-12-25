<?php

declare(strict_types=1);

namespace App\Repository;

use App\Tenancy\Registry;
use Doctrine\DBAL\Connection;

/**
 * F7.1 — Landlord console: audit trail (append only).
 *
 * Port of `application/models/landlord/Audit_model.php`. The application user is
 * granted SELECT and INSERT on `landlord_audit` and no UPDATE or DELETE, so a
 * bug or a careless operator cannot rewrite history: there is deliberately no
 * method here that edits or removes a row.
 */
final class LandlordAuditRepository
{
    public function __construct(private readonly Registry $registry)
    {
    }

    private function db(): Connection
    {
        return $this->registry->landlordConnection();
    }

    /**
     * @param string $action     e.g. auth.signed_in
     * @param string $targetType auth | tenant | plan | invoice
     * @param string $detail     human readable, no secrets
     */
    public function log(
        string $action,
        string $targetType,
        int $targetId,
        string $detail,
        int $actorId,
        string $actorEmail,
        string $ip,
        string $userAgent = ''
    ): void {
        $this->db()->insert('landlord_audit', [
            'actor_id' => $actorId,
            'actor_email' => $actorEmail,
            'action' => substr($action, 0, 60),
            'target_type' => substr($targetType, 0, 40),
            'target_id' => $targetId,
            'detail' => $detail,
            'ip' => substr($ip, 0, 45),
            'user_agent' => substr($userAgent, 0, 255),
            'created_datetime' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * The latest entries, newest first — the dashboard's "what changed lately".
     *
     * @return array<int,array<string,mixed>>
     */
    public function recent(int $limit = 8): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                'SELECT id, actor_email, action, target_type, target_id, detail, created_datetime
                   FROM landlord_audit
                  ORDER BY id DESC
                  LIMIT ' . max(1, $limit)
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * M3 — how many customers came over from CI3, and when the last one did.
     *
     * The retirement gate (09 §5) measures the soak from here: the tree is not
     * deleted until two weeks have passed since the last adoption. A customer
     * adopted twice (a resumed run) is one customer, and an adoption of a
     * tenant that has since been purged is none — the audit trail is append
     * only, so the join to `tenants` is what makes the count mean "customers".
     *
     * @return array{adopted:int,last_at:?string}
     */
    public function adoptions(): array
    {
        try {
            $row = $this->db()->fetchAssociative(
                "SELECT COUNT(DISTINCT a.target_id) AS adopted, MAX(a.created_datetime) AS last_at
                   FROM landlord_audit a
                   JOIN tenants t ON t.id = a.target_id
                  WHERE a.action = 'tenant.adopted'"
            );
        } catch (\Throwable) {
            return ['adopted' => 0, 'last_at' => null];
        }

        $last = $row['last_at'] ?? null;

        return [
            'adopted' => (int) ($row['adopted'] ?? 0),
            'last_at' => $last !== null && $last !== '' ? (string) $last : null,
        ];
    }

    /**
     * The audit screen's page: a free-text search over action / operator /
     * detail, an exact action filter, newest first.
     *
     * @return array<int,array<string,mixed>>
     */
    public function search(string $q = '', string $action = '', int $limit = 50, int $offset = 0): array
    {
        [$where, $params] = $this->filter($q, $action);

        try {
            return $this->db()->fetchAllAssociative(
                'SELECT id, actor_id, actor_email, action, target_type, target_id, detail, ip, user_agent, created_datetime'
                . ' FROM landlord_audit' . $where
                . ' ORDER BY id DESC LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset),
                $params
            );
        } catch (\Throwable) {
            return [];
        }
    }

    public function count(string $q = '', string $action = ''): int
    {
        [$where, $params] = $this->filter($q, $action);

        try {
            return (int) $this->db()->fetchOne('SELECT COUNT(*) FROM landlord_audit' . $where, $params);
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * One business's trail (the tenant detail page's "what changed lately").
     *
     * @return array<int,array<string,mixed>>
     */
    public function forTenant(int $tenantId, int $limit = 15): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                "SELECT * FROM landlord_audit
                  WHERE target_type = 'tenant' AND target_id = ?
                  ORDER BY id DESC LIMIT " . max(1, $limit),
                [$tenantId]
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * The distinct actions, for the filter dropdown.
     *
     * @return array<int,string>
     */
    public function actions(): array
    {
        try {
            $rows = $this->db()->fetchAllAssociative('SELECT DISTINCT action FROM landlord_audit ORDER BY action ASC');
        } catch (\Throwable) {
            return [];
        }

        return array_map(static fn (array $row): string => (string) $row['action'], $rows);
    }

    /**
     * @return array{0:string,1:array<int,string>}
     */
    private function filter(string $q, string $action): array
    {
        $where = ' WHERE 1 = 1';
        $params = [];

        if ($action !== '') {
            $where .= ' AND action = ?';
            $params[] = $action;
        }

        if ($q !== '') {
            $where .= ' AND (action LIKE ? OR actor_email LIKE ? OR detail LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like);
        }

        return [$where, $params];
    }
}
