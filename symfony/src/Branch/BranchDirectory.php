<?php

declare(strict_types=1);

namespace App\Branch;

use App\Security\LinkToken;
use App\Tenancy\Registry;
use App\Tenancy\TenantContext;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Which branches this tenant has, and how to reach each one.
 *
 * The branch list is data, not a constant: active `tenant_links` rows of
 * `grade='group'` (docs/online/BRANCH_NETWORK.md §7). `SP_BRANCH_SOURCE` picks the
 * transport:
 *
 *   db    – the F3.4 adapter (legacy suffixes), development only
 *   api   – the branch API
 *   unset – `auto`: API as soon as one group link exists, else the dev adapter
 */
final class BranchDirectory
{
    /** @var list<array{key:string,name:string,url:?string,token:?string}>|null */
    private ?array $remote = null;

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly Registry $registry,
        private readonly LinkToken $tokens,
        private readonly DbBranchSource $dbSource,
        #[Autowire('%env(default::SP_BRANCH_SOURCE)%')] private readonly ?string $sourceMode = null,
    ) {
    }

    public function mode(): string
    {
        $forced = strtolower(trim((string) $this->sourceMode));

        if ($forced === 'db' || $forced === 'api') {
            return $forced;
        }

        return $this->remoteLinks() === [] ? 'db' : 'api';
    }

    /** @return list<Branch> */
    public function branches(): array
    {
        if ($this->mode() === 'db') {
            return $this->dbSource->branches();
        }

        $out = [];

        foreach ($this->remoteLinks() as $link) {
            $out[] = new Branch($link['key'], $link['name'], $link['url'], $link['token']);
        }

        return $out;
    }

    /** @return array<string,string> branch key => display name, for the picker */
    public function names(): array
    {
        $out = [];

        foreach ($this->branches() as $branch) {
            $out[$branch->key] = $branch->name;
        }

        return $out;
    }

    /**
     * Active group links owned by this tenant, with the endpoint and the
     * decrypted token. A link without either is still listed so the screen can
     * say why the branch is unavailable.
     *
     * @return list<array{key:string,name:string,url:?string,token:?string}>
     */
    private function remoteLinks(): array
    {
        if ($this->remote !== null) {
            return $this->remote;
        }

        if (!$this->tenant->isResolved()) {
            return $this->remote = [];
        }

        try {
            $landlord = $this->registry->landlordConnection();
            $parent = $landlord->fetchAssociative(
                'SELECT id FROM tenants WHERE tenant_key = ? LIMIT 1',
                [$this->tenant->key()]
            );

            if ($parent === false) {
                return $this->remote = [];
            }

            $rows = $landlord->fetchAllAssociative(
                "SELECT l.api_base_url, l.api_token_cipher, b.tenant_key, b.name
                   FROM tenant_links l
                   INNER JOIN tenants b ON b.id = l.buyer_tenant_id
                  WHERE l.supplier_tenant_id = ? AND l.status = 'active' AND l.grade = 'group'
               ORDER BY b.name ASC",
                [(int) $parent['id']]
            );
        } catch (\Throwable) {
            return $this->remote = [];
        }

        $out = [];

        foreach ($rows as $row) {
            $token = ($row['api_token_cipher'] ?? null) !== null
                ? $this->tokens->decrypt((string) $row['api_token_cipher'])
                : null;

            $out[] = [
                'key' => (string) $row['tenant_key'],
                'name' => (string) $row['name'],
                'url' => ($row['api_base_url'] ?? null) !== null ? (string) $row['api_base_url'] : null,
                'token' => $token,
            ];
        }

        return $this->remote = $out;
    }
}
