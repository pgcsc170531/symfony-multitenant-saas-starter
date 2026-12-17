<?php

declare(strict_types=1);

namespace App\Branch;

use App\Tenancy\Registry;
use App\Tenancy\TenantContext;
use Symfony\Component\HttpFoundation\Request;

/**
 * Branch-side authentication for `GET /api/branch/v1/*`.
 *
 * The caller presents `Authorization: Bearer <token>`. Only its SHA-256 is stored
 * (registry `tenant_links.api_token_hash`), and the link must belong to **this**
 * tenant and be active. The token therefore identifies exactly one tenant: the
 * caller cannot name another tenant's key and read its books.
 */
final class BranchTokenAuth
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly Registry $registry,
    ) {
    }

    /**
     * @return array{ok:bool,reason?:string,scopes?:list<string>,grade?:string,link_id?:int,peer_key?:string,peer_name?:string}
     */
    public function authorize(Request $request, string $scope = ''): array
    {
        if (!$this->tenant->isResolved()) {
            return ['ok' => false, 'reason' => 'unknown tenant'];
        }

        $header = (string) $request->headers->get('Authorization', '');

        if (preg_match('/^Bearer\s+([A-Za-z0-9\-_.]+)$/i', $header, $m) !== 1) {
            return ['ok' => false, 'reason' => 'missing token'];
        }

        try {
            $row = $this->registry->landlordConnection()->fetchAssociative(
                "SELECT l.id, l.api_scopes, l.grade,
                        s.tenant_key AS supplier_key, s.name AS supplier_name,
                        b.tenant_key AS buyer_key, b.name AS buyer_name
                   FROM tenant_links l
                   INNER JOIN tenants s ON s.id = l.supplier_tenant_id
                   INNER JOIN tenants b ON b.id = l.buyer_tenant_id
                  WHERE l.api_token_hash = ?
                    AND (s.tenant_key = ? OR b.tenant_key = ?)
                    AND l.status = 'active'
                  LIMIT 1",
                [hash('sha256', $m[1]), $this->tenant->key(), $this->tenant->key()]
            );
        } catch (\Throwable) {
            return ['ok' => false, 'reason' => 'registry unavailable'];
        }

        if ($row === false) {
            return ['ok' => false, 'reason' => 'invalid token'];
        }

        $scopes = array_values(array_filter(array_map('trim', explode(',', (string) $row['api_scopes']))));

        if ($scope !== '' && !\in_array($scope, $scopes, true)) {
            return ['ok' => false, 'reason' => 'scope denied'];
        }

        $thisIsSupplier = (string) $row['supplier_key'] === $this->tenant->key();

        return [
            'ok' => true,
            'scopes' => $scopes,
            'grade' => (string) $row['grade'],
            'link_id' => (int) $row['id'],
            'peer_key' => $thisIsSupplier ? (string) $row['buyer_key'] : (string) $row['supplier_key'],
            'peer_name' => $thisIsSupplier ? (string) $row['buyer_name'] : (string) $row['supplier_name'],
        ];
    }
}
