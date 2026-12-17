<?php

declare(strict_types=1);

namespace App\Controller;

use App\Branch\BranchReportReader;
use App\Branch\BranchTokenAuth;
use App\Branch\StockTransferRepository;
use App\Branch\SupplyRepository;
use App\Http\Json;
use App\Repository\SettingRepository;
use App\Tenancy\TenantContext;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The branch-side read API (`docs/online/BRANCH_NETWORK.md` §6).
 *
 * Two GETs, bearer-authenticated by a link token, serving the branch's own tenant
 * database:
 *
 *   GET /api/branch/v1/ping     identity, contract, timezone, currency
 *   GET /api/branch/v1/report   sold lines + opening/closing stock for a period
 *
 * No session, no CSRF (read-only, cross-tenant machine call), and the response is
 * the same `{ok, message, data}` envelope the rest of the app uses. Money is a
 * decimal string; quantities are numbers.
 */
final class BranchApiController extends AbstractController
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly BranchTokenAuth $auth,
        private readonly BranchReportReader $reader,
        private readonly StockTransferRepository $transfers,
        private readonly SupplyRepository $supplies,
        private readonly SettingRepository $setting,
    ) {
    }

    #[Route('/api/branch/v1/ping', name: 'api_branch_ping', methods: ['GET'])]
    public function ping(Request $request): Response
    {
        $auth = $this->auth->authorize($request);

        if (!$auth['ok']) {
            return $this->refuse((string) ($auth['reason'] ?? 'unauthorized'));
        }

        return Json::ok([
            'tenant_key' => $this->tenant->key(),
            'name' => $this->tenant->tenant()->name,
            'contract' => 1,
            'timezone' => (string) $this->setting->get('timezone', 'UTC'),
            'currency' => (string) $this->setting->get('currency', ''),
        ]);
    }

    #[Route('/api/branch/v1/report', name: 'api_branch_report', methods: ['GET'])]
    public function report(Request $request): Response
    {
        $auth = $this->auth->authorize($request, 'report:read');

        if (!$auth['ok']) {
            return $this->refuse((string) ($auth['reason'] ?? 'unauthorized'));
        }

        $from = (string) $request->query->get('from', '');
        $to = (string) $request->query->get('to', '');

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) !== 1 || preg_match('/^\d{4}-\d{2}-\d{2}$/', $to) !== 1) {
            return Json::fail('from and to must be Y-m-d dates.', [], Json::INVALID);
        }

        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        $report = $this->reader->report($this->tenant->db(), $from, $to);

        $lines = array_map(static fn (array $line): array => [
            'product_code' => (string) $line['product_code'],
            'product_name' => (string) $line['product_name'],
            'opening_qty' => (float) $line['opening_qty'],
            'closing_qty' => (float) $line['closing_qty'],
            'qty_sold' => (float) $line['qty_sold'],
            'price' => self::money((float) $line['price']),
            'amount' => self::money((float) $line['amount']),
        ], $report['lines']);

        return Json::ok([
            'contract' => 1,
            'tenant' => [
                'key' => $this->tenant->key(),
                'name' => $this->tenant->tenant()->name,
            ],
            'period' => ['from' => $from, 'to' => $to],
            'timezone' => (string) $this->setting->get('timezone', 'UTC'),
            'currency' => (string) $this->setting->get('currency', ''),
            'generated_at' => date('c'),
            'lines' => $lines,
            'totals' => [
                'qty_sold' => (float) $report['totals']['qty_sold'],
                'sales' => self::money((float) $report['totals']['sales']),
                'opening_qty' => (float) $report['totals']['opening_qty'],
                'closing_qty' => (float) $report['totals']['closing_qty'],
            ],
        ]);
    }

    /**
     * Sender exposes its outbound transfer documents for the receiver to pull.
     *
     *   GET /api/branch/v1/documents?kind=transfer&since=<cursor>&limit=50
     *
     * The token identifies the link, so the caller is the other side and the
     * query only answers rows addressed to that caller.
     */
    #[Route('/api/branch/v1/documents', name: 'api_branch_documents', methods: ['GET'])]
    public function documents(Request $request): Response
    {
        $auth = $this->auth->authorize($request, 'documents:read');

        if (!$auth['ok']) {
            return $this->refuse((string) ($auth['reason'] ?? 'unauthorized'));
        }

        $kind = trim((string) $request->query->get('kind', 'transfer'));

        if (!\in_array($kind, ['transfer', 'supply'], true)) {
            return Json::fail('Branch API: kind must be transfer or supply.', [], Json::INVALID);
        }

        $since = (string) $request->query->get('since', '');
        $limit = (int) $request->query->get('limit', 50);
        $peerKey = (string) ($auth['peer_key'] ?? '');

        if ($kind === 'transfer') {
            if (($auth['grade'] ?? '') !== 'group') {
                return Json::fail('Branch API: transfers require a branch link.', [], Json::FORBIDDEN);
            }

            $page = $this->transfers->outboundDocuments($peerKey, $since, $limit);
        } else {
            $page = $this->supplies->outboundDocuments($peerKey, $since, $limit);
        }

        return Json::ok([
            'contract' => 1,
            'documents' => $page['documents'],
            'next_since' => $page['next_since'],
        ]);
    }

    /**
     * Receiver answers what it did with a document the sender issued. Every hop
     * is a GET; the sender polls this on its own schedule.
     */
    #[Route(
        '/api/branch/v1/documents/{ref}/status',
        name: 'api_branch_document_status',
        methods: ['GET'],
        requirements: ['ref' => '[A-Za-z0-9._-]+']
    )]
    public function documentStatus(Request $request, string $ref): Response
    {
        $auth = $this->auth->authorize($request, 'status:read');

        if (!$auth['ok']) {
            return $this->refuse((string) ($auth['reason'] ?? 'unauthorized'));
        }

        $status = $this->transfers->statusForDocument($ref, (string) ($auth['peer_key'] ?? ''));

        if ($status === null) {
            return Json::fail('Branch API: document not found.', [], Json::NOT_FOUND);
        }

        return Json::ok($status);
    }

    private function refuse(string $reason): Response
    {
        $status = $reason === 'scope denied' ? Json::FORBIDDEN : Json::UNAUTHENTICATED;

        return Json::fail('Branch API: ' . $reason . '.', [], $status);
    }

    private static function money(float $value): string
    {
        return number_format($value, 2, '.', '');
    }
}
