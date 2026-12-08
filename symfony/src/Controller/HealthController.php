<?php

namespace App\Controller;

use App\Http\Json;
use App\Tenancy\TenantContext;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * P0 — the tenancy proof.
 *
 * `/health` answers: which tenant this host resolved to, which database that
 * tenant uses, its status, and whether a real query runs against it. If this is
 * wrong, nothing else is worth debugging (docs/migration/00-PLAN.md §11).
 *
 * It exposes no business data and no credentials — only names.
 */
final class HealthController
{
    public function __construct(private readonly TenantContext $tenant)
    {
    }

    #[Route('/health', name: 'health', methods: ['GET'])]
    #[Route('/api/health', name: 'api_health', methods: ['GET'])]
    public function health(): JsonResponse
    {
        if (!$this->tenant->isResolved()) {
            return Json::fail('No tenant is resolved for this host.', [], Json::NOT_FOUND);
        }

        $tenant = $this->tenant->tenant();

        $data = $tenant->toArray() + [
            'php' => PHP_VERSION,
            'framework' => 'symfony ' . \Symfony\Component\HttpKernel\Kernel::VERSION,
            'read_only' => $tenant->isReadOnly(),
            'db_ok' => null,
            'db_error' => null,
        ];

        try {
            // One trivial read proves the connection, the credentials and the
            // database name in one go.
            $data['db_ok'] = (int) $this->tenant->db()->fetchOne('SELECT 1') === 1;
        } catch (\Throwable $e) {
            $data['db_ok'] = false;
            $data['db_error'] = $e->getMessage();
        }

        return Json::ok($data, 'ok');
    }
}
