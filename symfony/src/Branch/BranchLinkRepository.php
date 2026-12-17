<?php

declare(strict_types=1);

namespace App\Branch;

use App\Security\LinkToken;
use App\Tenancy\Registry;
use App\Tenancy\TenantContext;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Registry writes for the branch network (B2).
 *
 * One place owns `tenant_links`, the branch tenant row and the provisioning job,
 * so the Settings screen and the console command cannot create half a branch.
 * Nothing here reads a tenant's business data.
 */
final class BranchLinkRepository
{
    private const RESERVED = [
        'www', 'app', 'admin', 'api', 'signup', 'demo', 'help', 'mail', 'ftp',
        'cdn', 'static', 'assets', 'landlord', 'console', 'salepoint', 'worker',
    ];

    public function __construct(
        private readonly Registry $registry,
        private readonly TenantContext $tenant,
        private readonly LinkToken $tokens,
        private readonly LinkedPartyRepository $parties,
        #[Autowire('%env(SP_BASE_DOMAIN)%')] private readonly string $baseDomain,
    ) {
    }

    private function db(): Connection
    {
        return $this->registry->landlordConnection();
    }

    public function currentTenantId(): ?int
    {
        return $this->tenant->isResolved() ? $this->tenantId($this->tenant->key()) : null;
    }

    public function tenantId(string $key): ?int
    {
        $row = $this->db()->fetchAssociative('SELECT id FROM tenants WHERE tenant_key = ? LIMIT 1', [$key]);

        return $row === false ? null : (int) $row['id'];
    }

    /** @return list<array<string,mixed>> the group links this tenant owns */
    public function groupLinks(): array
    {
        $id = $this->currentTenantId();

        if ($id === null) {
            return [];
        }

        return $this->db()->fetchAllAssociative(
            "SELECT l.id, l.status, l.api_base_url, l.last_ok_at, l.last_error,
                    l.api_token_rotated_at, l.created_datetime,
                    b.id AS branch_tenant_id, b.tenant_key, b.name,
                    b.status AS tenant_status, b.contact_email
               FROM tenant_links l
               INNER JOIN tenants b ON b.id = l.buyer_tenant_id
              WHERE l.supplier_tenant_id = ? AND l.grade = 'group'
           ORDER BY b.name ASC",
            [$id]
        );
    }

    /**
     * Create a child tenant + its provisioning job + the API link, atomically.
     *
     * The branch database itself is created by the existing worker (CI3
     * `TenantProvisioner`); the token is written now, so the branch can answer
     * the moment it comes up.
     *
     * @param  array<string,mixed> $input name, key, owner, email, password, url, business_type, language
     * @return array{link_id:int,tenant_id:int,tenant_key:string,queue_id:int}
     *
     * @throws \InvalidArgumentException with a sentence for the operator
     */
    public function createBranch(array $input, int $userId): array
    {
        $parentId = $this->currentTenantId();

        if ($parentId === null) {
            throw new \InvalidArgumentException('No business is resolved for this request.');
        }

        $name = trim((string) ($input['name'] ?? ''));

        if (mb_strlen($name) < 2) {
            throw new \InvalidArgumentException('Enter the branch name.');
        }

        $key = strtolower(trim((string) ($input['key'] ?? '')));
        $key = $key !== '' ? $key : $this->slug($name);

        if (preg_match('/^[a-z0-9][a-z0-9-]{1,29}$/', $key) !== 1) {
            throw new \InvalidArgumentException('The branch address must be 2–30 characters: lower-case letters, numbers or dashes.');
        }

        if (\in_array($key, self::RESERVED, true)) {
            throw new \InvalidArgumentException('That branch address is reserved. Choose another one.');
        }

        $email = strtolower(trim((string) ($input['email'] ?? '')));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException('Enter a valid email — it becomes the branch owner’s sign-in.');
        }

        $password = (string) ($input['password'] ?? '');

        if (\strlen($password) < 6) {
            throw new \InvalidArgumentException('Choose a branch owner password of at least 6 characters.');
        }

        $owner = trim((string) ($input['owner'] ?? '')) ?: 'Owner';
        $url = trim((string) ($input['url'] ?? ''));
        $url = $url !== '' ? $url : $this->publicBase($key);
        $dbName = 'sp_' . str_replace('-', '_', $key);
        $now = date('Y-m-d H:i:s');

        $parent = $this->db()->fetchAssociative('SELECT plan_id FROM tenants WHERE id = ?', [$parentId]);
        $planId = $parent === false ? null : $parent['plan_id'];

        if ($this->db()->fetchOne('SELECT id FROM tenants WHERE tenant_key = ? OR db_name = ? LIMIT 1', [$key, $dbName]) !== false) {
            throw new \InvalidArgumentException('That branch address is already taken.');
        }

        $payload = json_encode([
            'password_hash' => md5($password),
            'business_type' => (string) ($input['business_type'] ?? 'general_merchant'),
            'language' => (string) ($input['language'] ?? 'english'),
            'source' => 'branch',
            'parent' => $this->tenant->key(),
        ], JSON_THROW_ON_ERROR);

        $token = $this->tokens->generate();

        try {
            $this->db()->beginTransaction();

            $this->db()->insert('tenants', [
                'tenant_key' => $key,
                'name' => $name,
                'db_name' => $dbName,
                'status' => 'requested',
                'plan_id' => $planId,
                'contact_name' => $owner,
                'contact_email' => $email,
                'notes' => 'Branch of ' . $this->tenant->key(),
                'created_datetime' => $now,
                'updated_datetime' => $now,
            ]);

            $tenantId = (int) $this->db()->lastInsertId();

            $this->db()->insert('provisioning_queue', [
                'tenant_id' => $tenantId,
                'status' => 'queued',
                'attempts' => 0,
                'available_at' => $now,
                'payload' => $payload,
                'created_datetime' => $now,
                'updated_datetime' => $now,
            ]);

            $queueId = (int) $this->db()->lastInsertId();

            $this->db()->insert('tenant_links', [
                'supplier_tenant_id' => $parentId,
                'buyer_tenant_id' => $tenantId,
                'status' => 'active',
                'grade' => 'group',
                'api_base_url' => $url,
                'api_token_cipher' => $this->tokens->encrypt($token),
                'api_token_hash' => $this->tokens->hash($token),
                'api_token_rotated_at' => $now,
                'api_scopes' => 'report:read,documents:read,status:read',
                'requested_by' => $userId,
                'approved_by' => $userId,
                'approved_datetime' => $now,
                'created_datetime' => $now,
                'updated_datetime' => $now,
            ]);

            $linkId = (int) $this->db()->lastInsertId();
            $this->db()->commit();
        } catch (UniqueConstraintViolationException) {
            $this->rollBackQuietly();

            throw new \InvalidArgumentException('That branch address is already taken.');
        } catch (\Throwable $e) {
            $this->rollBackQuietly();

            throw new \RuntimeException('Could not create the branch.', 0, $e);
        }

        return ['link_id' => $linkId, 'tenant_id' => $tenantId, 'tenant_key' => $key, 'queue_id' => $queueId];
    }

    /** @return array<string,mixed>|null the link, when this tenant owns it */
    public function ownedGroupLink(int $linkId): ?array
    {
        $parentId = $this->currentTenantId();

        if ($parentId === null) {
            return null;
        }

        $row = $this->db()->fetchAssociative(
            "SELECT l.*, b.tenant_key, b.name
               FROM tenant_links l
               INNER JOIN tenants b ON b.id = l.buyer_tenant_id
              WHERE l.id = ? AND l.supplier_tenant_id = ? AND l.grade = 'group'
              LIMIT 1",
            [$linkId, $parentId]
        );

        return $row === false ? null : $row;
    }

    /** @return array{action:string,status?:string} */
    public function groupAction(int $linkId, string $action): array
    {
        $link = $this->ownedGroupLink($linkId);

        if ($link === null) {
            throw new \InvalidArgumentException('That branch link no longer exists.');
        }

        $now = date('Y-m-d H:i:s');

        return match ($action) {
            'rotate' => $this->rotate($linkId, $now),
            'pause' => $this->setStatus($linkId, 'paused', $now),
            'activate' => $this->setStatus($linkId, 'active', $now),
            'revoke' => $this->setStatus($linkId, 'revoked', $now),
            default => throw new \InvalidArgumentException('Unknown branch action.'),
        };
    }

    public function recordTest(int $linkId, bool $ok, ?string $error = null): void
    {
        $this->db()->executeStatement(
            'UPDATE tenant_links SET last_ok_at = ?, last_error = ?, updated_datetime = ? WHERE id = ?',
            [$ok ? date('Y-m-d H:i:s') : null, $ok ? null : mb_substr((string) $error, 0, 255), date('Y-m-d H:i:s'), $linkId]
        );
    }

    /** The decrypted token for the owner to call its branch. */
    public function tokenFor(array $link): ?string
    {
        return $link['api_token_cipher'] !== null ? $this->tokens->decrypt((string) $link['api_token_cipher']) : null;
    }

    /**
     * @return array{incoming:list<array>,outgoing:list<array>,active:list<array>}
     */
    public function supplyLinks(): array
    {
        $me = $this->currentTenantId();

        if ($me === null) {
            return ['incoming' => [], 'outgoing' => [], 'active' => []];
        }

        $rows = $this->db()->fetchAllAssociative(
            "SELECT l.id, l.status, l.created_datetime, l.api_base_url,
                    l.supplier_tenant_id, l.buyer_tenant_id,
                    s.tenant_key AS supplier_key, s.name AS supplier_name,
                    b.tenant_key AS buyer_key, b.name AS buyer_name
               FROM tenant_links l
               INNER JOIN tenants s ON s.id = l.supplier_tenant_id
               INNER JOIN tenants b ON b.id = l.buyer_tenant_id
              WHERE l.grade = 'network' AND (l.supplier_tenant_id = ? OR l.buyer_tenant_id = ?)
           ORDER BY l.created_datetime DESC",
            [$me, $me]
        );

        $out = ['incoming' => [], 'outgoing' => [], 'active' => []];

        foreach ($rows as $row) {
            $isSupplier = (int) $row['supplier_tenant_id'] === $me;
            $entry = [
                'id' => (int) $row['id'],
                'counterpart_key' => $isSupplier ? (string) $row['buyer_key'] : (string) $row['supplier_key'],
                'counterpart_name' => $isSupplier ? (string) $row['buyer_name'] : (string) $row['supplier_name'],
                'side' => $isSupplier ? 'supplier' : 'buyer',
                'status' => (string) $row['status'],
                'created' => (string) $row['created_datetime'],
            ];

            if ($row['status'] === 'invited') {
                if ($isSupplier) {
                    $out['incoming'][] = $entry;
                } else {
                    $out['outgoing'][] = $entry;
                }

                continue;
            }

            if (\in_array($row['status'], ['active', 'paused'], true)) {
                $out['active'][] = $entry;
            }
        }

        return $out;
    }

    /**
     * Every active link this tenant may exchange documents over (group or
     * network), with the peer's reachable base URL and decrypted token.
     *
     * One row per link. A peer that has no reachable URL is still returned with
     * `url` = null so a command can record why nothing was pulled instead of
     * silently skipping it.
     *
     * @return list<array{link_id:int,peer_key:string,peer_name:string,grade:string,scopes:list<string>,url:?string,token:?string}>
     */
    public function activeDocumentLinks(): array
    {
        $me = $this->currentTenantId();

        if ($me === null) {
            return [];
        }

        try {
            $rows = $this->db()->fetchAllAssociative(
                "SELECT l.id, l.supplier_tenant_id, l.buyer_tenant_id, l.grade, l.api_scopes,
                        l.api_base_url, l.api_token_cipher,
                        s.tenant_key AS supplier_key, s.name AS supplier_name,
                        b.tenant_key AS buyer_key, b.name AS buyer_name
                   FROM tenant_links l
                   INNER JOIN tenants s ON s.id = l.supplier_tenant_id
                   INNER JOIN tenants b ON b.id = l.buyer_tenant_id
                  WHERE l.status = 'active'
                    AND (l.supplier_tenant_id = ? OR l.buyer_tenant_id = ?)
               ORDER BY l.id ASC",
                [$me, $me]
            );
        } catch (\Throwable) {
            return [];
        }

        $out = [];

        foreach ($rows as $row) {
            $isSupplier = (int) $row['supplier_tenant_id'] === $me;
            $peerKey = $isSupplier ? (string) $row['buyer_key'] : (string) $row['supplier_key'];
            $peerName = $isSupplier ? (string) $row['buyer_name'] : (string) $row['supplier_name'];
            $referenceUrl = ($row['api_base_url'] ?? null) !== null ? (string) $row['api_base_url'] : null;
            $token = ($row['api_token_cipher'] ?? null) !== null
                ? $this->tokens->decrypt((string) $row['api_token_cipher'])
                : null;

            $out[] = [
                'link_id' => (int) $row['id'],
                'peer_key' => $peerKey,
                'peer_name' => $peerName,
                'grade' => (string) $row['grade'],
                'scopes' => array_values(array_filter(array_map('trim', explode(',', (string) $row['api_scopes'])))),
                'url' => $this->baseUrlFor($peerKey, $referenceUrl),
                'token' => $token,
            ];
        }

        return $out;
    }

    /**
     * The peer tenant's base URL. In production every branch is HTTPS-reachable
     * (BRANCH_NETWORK.md D11); the registered domain wins, otherwise the
     * platform subdomain. Scheme and explicit port are copied from the link's
     * stored URL, which is what makes the development stack work without a
     * second column.
     */
    public function baseUrlFor(string $tenantKey, ?string $referenceUrl = null): string
    {
        $host = '';

        try {
            $row = $this->db()->fetchAssociative(
                'SELECT d.host
                   FROM tenant_domains d
                   INNER JOIN tenants t ON t.id = d.tenant_id
                  WHERE t.tenant_key = ?
               ORDER BY d.id ASC
                  LIMIT 1',
                [$tenantKey]
            );
            $host = $row === false ? '' : (string) $row['host'];
        } catch (\Throwable) {
            $host = '';
        }

        if ($host === '') {
            $host = $tenantKey . '.' . $this->baseDomain;
        }

        $scheme = 'https';
        $port = null;

        if ($referenceUrl !== null && $referenceUrl !== '') {
            $parts = parse_url($referenceUrl);

            if (\is_array($parts)) {
                if (($parts['scheme'] ?? '') !== '') {
                    $scheme = (string) $parts['scheme'];
                }

                if (($parts['port'] ?? 0) > 0) {
                    $port = (int) $parts['port'];
                }
            }
        }

        return $scheme . '://' . $host . ($port !== null ? ':' . $port : '');
    }

    /**
     * A tenant's public base URL, keeping the scheme and explicit port of the
     * current request. Production has no port and HTTPS; the dev stack runs on
     * :8091 and `localhost` subdomains, so a plain `https://key.base` would be
     * unreachable there.
     */
    private function publicBase(string $tenantKey): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            ? 'https'
            : 'http';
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

    /** @return array{link_id:int,status:string} */
    public function requestSupply(string $target): array
    {
        $me = $this->currentTenantId();

        if ($me === null) {
            throw new \InvalidArgumentException('No business is resolved for this request.');
        }

        $target = trim($target);

        if ($target === '') {
            throw new \InvalidArgumentException('Enter the other business’s address or owner email.');
        }

        $row = $this->db()->fetchAssociative(
            'SELECT id, tenant_key, name FROM tenants WHERE tenant_key = ? OR contact_email = ? LIMIT 1',
            [strtolower($target), strtolower($target)]
        );

        if ($row === false) {
            throw new \InvalidArgumentException('No business was found with that address or email.');
        }

        $targetId = (int) $row['id'];

        if ($targetId === $me) {
            throw new \InvalidArgumentException('You cannot create a supply link with yourself.');
        }

        $existing = $this->db()->fetchAssociative(
            'SELECT id, status FROM tenant_links WHERE (supplier_tenant_id = ? AND buyer_tenant_id = ?)
                OR (supplier_tenant_id = ? AND buyer_tenant_id = ?) LIMIT 1',
            [$me, $targetId, $targetId, $me]
        );

        if ($existing !== false && !\in_array((string) $existing['status'], ['revoked', 'rejected'], true)) {
            throw new \InvalidArgumentException('A link with that business already exists.');
        }

        $now = date('Y-m-d H:i:s');
        $token = $this->tokens->generate();
        $fields = [
            'supplier_tenant_id' => $targetId,
            'buyer_tenant_id' => $me,
            'status' => 'invited',
            'grade' => 'network',
            'api_base_url' => $this->publicBase((string) $row['tenant_key']),
            'api_token_cipher' => $this->tokens->encrypt($token),
            'api_token_hash' => $this->tokens->hash($token),
            'api_token_rotated_at' => $now,
            'api_scopes' => 'documents:read,status:read',
            'requested_by' => $me,
            'approved_by' => null,
            'approved_datetime' => null,
            'updated_datetime' => $now,
        ];

        if (\is_array($existing)) {
            $this->db()->update('tenant_links', $fields, ['id' => (int) $existing['id']]);

            return ['link_id' => (int) $existing['id'], 'status' => 'invited'];
        }

        $this->db()->insert('tenant_links', $fields + [
            'created_datetime' => $now,
        ]);

        return ['link_id' => (int) $this->db()->lastInsertId(), 'status' => 'invited'];
    }

    /** @return array{status:string} */
    public function supplyAction(int $linkId, string $action, int $userId): array
    {
        $me = $this->currentTenantId();

        if ($me === null) {
            throw new \InvalidArgumentException('No business is resolved for this request.');
        }

        $row = $this->db()->fetchAssociative(
            "SELECT l.id, l.supplier_tenant_id, l.buyer_tenant_id, l.status,
                    s.tenant_key AS supplier_key, s.name AS supplier_name,
                    b.tenant_key AS buyer_key, b.name AS buyer_name
               FROM tenant_links l
               INNER JOIN tenants s ON s.id = l.supplier_tenant_id
               INNER JOIN tenants b ON b.id = l.buyer_tenant_id
              WHERE l.id = ? AND l.grade = 'network'
                AND (l.supplier_tenant_id = ? OR l.buyer_tenant_id = ?)
              LIMIT 1",
            [$linkId, $me, $me]
        );

        if ($row === false) {
            throw new \InvalidArgumentException('That supply link no longer exists.');
        }

        $isSupplier = (int) $row['supplier_tenant_id'] === $me;
        $status = (string) $row['status'];
        $now = date('Y-m-d H:i:s');

        $new = match ($action) {
            'accept' => $isSupplier && $status === 'invited' ? 'active' : null,
            'reject' => $isSupplier && $status === 'invited' ? 'rejected' : null,
            'pause' => $status === 'active' ? 'paused' : null,
            'activate' => $status === 'paused' ? 'active' : null,
            'revoke' => \in_array($status, ['invited', 'active', 'paused'], true) ? 'revoked' : null,
            default => null,
        };

        if ($new === null) {
            throw new \InvalidArgumentException('That action is not available for this link.');
        }

        if (\in_array($new, ['active', 'rejected'], true)) {
            $this->db()->executeStatement(
                'UPDATE tenant_links SET status = ?, updated_datetime = ?, approved_by = ?,
                        approved_datetime = ? WHERE id = ?',
                [$new, $now, $userId, $now, $linkId]
            );
        } else {
            $this->db()->executeStatement(
                'UPDATE tenant_links SET status = ?, updated_datetime = ? WHERE id = ?',
                [$new, $now, $linkId]
            );
        }

        // Supplier side: the buyer becomes a linked customer in this tenant's
        // POS customer list. The buyer's supplier row is created when it pulls
        // the first supply document.
        if ($new === 'active' && $isSupplier) {
            $this->parties->ensureCustomerForLink(
                $linkId,
                (string) ($row['buyer_key'] ?? ''),
                (string) ($row['buyer_name'] ?? '')
            );
        }

        return ['status' => $new];
    }

    /** @return array{action:string,status?:string} */
    private function setStatus(int $linkId, string $status, string $now): array
    {
        $this->db()->executeStatement(
            'UPDATE tenant_links SET status = ?, updated_datetime = ? WHERE id = ?',
            [$status, $now, $linkId]
        );

        return ['action' => 'status', 'status' => $status];
    }

    /** @return array{action:string} */
    private function rotate(int $linkId, string $now): array
    {
        $token = $this->tokens->generate();

        $this->db()->executeStatement(
            'UPDATE tenant_links SET api_token_cipher = ?, api_token_hash = ?, api_token_rotated_at = ?,
                    updated_datetime = ? WHERE id = ?',
            [$this->tokens->encrypt($token), $this->tokens->hash($token), $now, $now, $linkId]
        );

        return ['action' => 'rotate'];
    }

    private function slug(string $name): string
    {
        $slug = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', $name), '-'));

        return substr($slug !== '' ? $slug : 'branch', 0, 30);
    }

    private function rollBackQuietly(): void
    {
        try {
            if ($this->db()->isTransactionActive()) {
                $this->db()->rollBack();
            }
        } catch (\Throwable) {
            // Nothing left to do; the original exception is the useful one.
        }
    }
}
