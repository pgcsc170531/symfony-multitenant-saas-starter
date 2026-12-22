<?php

declare(strict_types=1);

namespace App\Controller;

use App\Domain\Sale;
use App\Domain\SaleRefused;
use App\Http\AppPayload;
use App\Http\Csrf;
use App\Http\Json;
use App\Repository\OfflineRepository;
use App\Repository\SaleRepository;
use App\Security\Ci3SessionBridge;
use App\Security\SessionUser;
use App\Tenancy\TenantContext;
use App\Ui\LocaleOverride;
use App\Ui\Translator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * F4.3 — POS offline queue and devices.
 *
 * Port of the offline half of `Pos.php` + `Offline_model.php`: the reachability
 * probe, device registry + heartbeat, the bootstrap payload the till caches, the
 * idempotent offline-sale importer, and the four manager screens (devices,
 * pending queue, import audit, stock conflicts).
 *
 * The existing offline engine (`assets/js/pos-offline.js`) speaks the legacy
 * `{success, message, data}` shape; `Json` now carries `success` next to `ok` so
 * the same engine can sync against this app unchanged.
 */
final class PosOfflineController extends AbstractController
{
    private const STRINGS = [
        'offline_devices', 'offline_devices_hint', 'offline_devices_note', 'offline_minutes',
        'offline_device', 'offline_last_seen', 'offline_last_sync', 'offline_pending_count',
        'offline_app_version', 'offline_devices_empty', 'offline_device_stale',
        'offline_device_retired', 'offline_device_rename', 'offline_device_retire',
        'offline_device_revive', 'offline_device_retire_note', 'offline_manage_devices',
        'offline_imports', 'offline_imports_hint', 'offline_imports_empty', 'offline_imported_at',
        'offline_reference', 'offline_status_imported', 'offline_status_duplicate',
        'offline_status_error', 'offline_flags', 'offline_flag_offline_credit',
        'offline_flag_negative_stock', 'offline_flag_clock_skew', 'offline_flag_offline_deposit',
        'offline_details', 'offline_conflicts', 'offline_conflicts_hint', 'offline_conflicts_empty',
        'offline_qty_now', 'offline_import_count', 'offline_last_import',
        'offline_queue_title', 'offline_sync_now', 'offline_export_queue', 'offline_queue_warning',
        'offline_failed', 'offline_waiting', 'offline_print_receipt', 'offline_queue_empty',
        'back_to_pos', 'never', 'all', 'filter', 'reset', 'search', 'status', 'code', 'name',
        'outlet', 'date', 'customer_name', 'sale_id', 'total', 'save', 'cancel', 'back',
    ];

    public function __construct(
        private readonly Ci3SessionBridge $session,
        private readonly Csrf $csrf,
        private readonly AppPayload $payload,
        private readonly LocaleOverride $locale,
        private readonly Translator $translator,
        private readonly TenantContext $tenant,
        private readonly OfflineRepository $offline,
        private readonly SaleRepository $sales,
    ) {
    }

    /* --------------------------------------------------------------- probes */

    #[Route('/pos/ping', name: 'pos_ping', methods: ['GET'])]
    public function ping(): Response
    {
        return Json::ok([
            'time' => date('Y-m-d H:i:s'),
            'enabled' => $this->offline->isEnabled(),
        ], 'ok');
    }

    /* ------------------------------------------------------------ bootstrap */

    #[Route('/pos/offline_bootstrap', name: 'pos_offline_bootstrap', methods: ['GET'])]
    #[Route('/api/pos/offline/bootstrap', name: 'api_pos_offline_bootstrap', methods: ['GET'])]
    public function bootstrap(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Not authenticated. Please sign in again to sync your pending sales.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->offline->isEnabled()) {
            return Json::fail('Offline mode is switched off for this installation.', [], Json::BAD_REQUEST, ['enabled' => false]);
        }

        $outletId = (int) $request->query->get('outlet_id', '0');
        if ($outletId <= 0) {
            $outletId = (int) $user->outlet;
        }
        if ($outletId <= 0) {
            return Json::fail('No outlet selected.');
        }

        $isLocal = OfflineRepository::isLocalNetworkHost($request->getHost());
        $payload = $this->offline->bootstrapPayload($outletId, (int) $user->id, $isLocal);

        $uuid = trim((string) $request->query->get('device_uuid', ''));
        if ($uuid !== '') {
            $this->offline->registerDevice([
                'device_uuid' => $uuid,
                'device_label' => (string) $request->query->get('device_label', ''),
                'outlet_id' => $outletId,
                'user_id' => (int) $user->id,
                'pending_count' => (int) $request->query->get('pending_count', 0),
                'pending_total' => $request->query->get('pending_total', 0),
                'pending_oldest' => (string) $request->query->get('pending_oldest', ''),
                'app_version' => (string) $request->query->get('app_version', ''),
            ]);

            $device = $this->offline->deviceByUuid($uuid);
            if ($device !== null) {
                $payload['device_label'] = (string) $device['device_label'];
            }
        }

        return Json::ok($payload, 'Ready');
    }

    /* ------------------------------------------------------------ heartbeat */

    #[Route('/pos/device_ping', name: 'pos_device_ping', methods: ['POST'])]
    public function devicePing(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Not authenticated. Please sign in again to sync your pending sales.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->offline->isEnabled()) {
            return Json::ok(['enabled' => false], 'ok');
        }

        $this->csrf->assert($request);
        $in = $this->body($request);

        $id = $this->offline->registerDevice([
            'device_uuid' => (string) ($in['device_uuid'] ?? ''),
            'device_label' => (string) ($in['device_label'] ?? ''),
            'outlet_id' => (int) ($in['outlet_id'] ?? $user->outlet),
            'user_id' => (int) $user->id,
            'pending_count' => (int) ($in['pending_count'] ?? 0),
            'pending_total' => $in['pending_total'] ?? 0,
            'pending_oldest' => $in['pending_oldest'] ?? '',
            'app_version' => $in['app_version'] ?? '',
        ]);

        if ($id === false) {
            return Json::ok(['enabled' => false, 'note' => 'Device registry is not available yet.'], 'ok');
        }

        return Json::ok([
            'device_id' => $id,
            'stale_minutes' => $this->offline->staleMinutes(),
            'server_time' => date('Y-m-d H:i:s'),
        ], 'ok');
    }

    /* ----------------------------------------------------------- import sync */

    #[Route('/pos/offline_sync', name: 'pos_offline_sync', methods: ['POST'])]
    #[Route('/api/pos/offline/sync', name: 'api_pos_offline_sync', methods: ['POST'])]
    public function sync(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Not authenticated. Please sign in again to sync your pending sales.', [], Json::UNAUTHENTICATED);
        }

        if (!$this->offline->isEnabled()) {
            return Json::fail('Offline mode is switched off on the server.');
        }

        $this->csrf->assert($request);
        $in = $this->body($request);

        $sales = \is_array($in['sales'] ?? null) ? $in['sales'] : [];

        if ($sales === []) {
            return Json::fail('Nothing to sync.');
        }

        if (\count($sales) > 200) {
            $sales = \array_slice($sales, 0, 200);
        }

        // A queue built against another database is refused whole (db_upgrade_038).
        $serverInstall = $this->offline->installId();
        $queueInstall = trim((string) ($in['install_id'] ?? ''));

        if ($serverInstall !== '' && $queueInstall !== '' && $queueInstall !== $serverInstall) {
            return new JsonResponse([
                'ok' => false,
                'success' => false,
                'message' => 'These receipts belong to another installation. Nothing was uploaded.',
                'data' => [
                    'foreign_install' => true,
                    'queue_install_id' => $queueInstall,
                    'install_id' => $serverInstall,
                ],
                'meta' => (object) [],
                'errors' => (object) [],
                'redirect' => null,
            ], 200, [], false);
        }

        $deviceUuid = (string) ($in['device_uuid'] ?? '');
        $deviceLabel = (string) ($in['device_label'] ?? '');

        if ($deviceLabel === '' && $deviceUuid !== '') {
            $device = $this->offline->deviceByUuid($deviceUuid);
            if ($device !== null) {
                $deviceLabel = (string) $device['device_label'];
            }
        }

        // Clock skew = the DEVICE's clock against the server's, never the age of
        // the queued sale (a till offline for two days is normal).
        $deviceTime = (string) ($in['device_time'] ?? '');
        $skew = 0;
        if ($deviceTime !== '' && strtotime($deviceTime) !== false) {
            $skew = abs(time() - (int) strtotime($deviceTime));
        }

        $results = [];
        foreach ($sales as $sale) {
            if (!\is_array($sale)) {
                continue;
            }
            $results[] = $this->importOneSale($sale, $deviceUuid, $deviceLabel, $user, $skew);
        }

        if ($deviceUuid !== '') {
            $this->offline->markSynced($deviceUuid);
        }

        $imported = 0;
        foreach ($results as $r) {
            if (($r['status'] ?? '') !== 'error') {
                $imported++;
            }
        }

        return Json::ok(
            ['results' => $results],
            'Processed ' . $imported . ' of ' . \count($results)
        );
    }

    /**
     * Import ONE queued offline sale through the one sale writer.
     *
     * Contract with the device: a sale leaves the queue only on `imported` or
     * `duplicate`; anything else keeps it on the till.
     *
     * @param array<string,mixed> $sale
     * @return array{ref:string,status:string,order_id?:int|null,message:string,flags?:array<int,string>}
     */
    private function importOneSale(array $sale, string $deviceUuid, string $deviceLabel, SessionUser $user, int $skew): array
    {
        $ref = trim((string) ($sale['offline_ref'] ?? ''));

        if ($ref === '') {
            return ['ref' => '', 'status' => 'error', 'message' => 'Missing offline reference.'];
        }

        // Idempotency: a retry after a timeout must not double-post.
        $existing = $this->offline->findOrderByRef($ref);
        if ($existing !== null || $this->offline->hasSyncLog($ref)) {
            $this->offline->recordReceipt($sale, OfflineRepository::RECEIPT_DUPLICATE, [
                'device_uuid' => $deviceUuid,
                'device_label' => $deviceLabel,
                'user_id' => (int) $user->id,
                'order_id' => $existing !== null ? (int) $existing['id'] : null,
                'message' => 'Already imported.',
            ]);

            return [
                'ref' => $ref,
                'status' => 'duplicate',
                'order_id' => $existing !== null ? (int) $existing['id'] : null,
                'message' => 'Already imported.',
            ];
        }

        $items = [];
        foreach ((\is_array($sale['items'] ?? null) ? $sale['items'] : []) as $it) {
            if (\is_array($it) && !empty($it['pcode'])) {
                $items[] = $it;
            }
        }

        if ($items === []) {
            return $this->failSale($sale, $ref, 'Sale has no line items.', $deviceUuid, $deviceLabel, $user, []);
        }

        $grandTotal = round((float) ($sale['grandtotal'] ?? 0), 2);
        if ($grandTotal <= 0) {
            return $this->failSale($sale, $ref, 'Sale total is zero.', $deviceUuid, $deviceLabel, $user, []);
        }

        $outletId = (int) ($sale['outlet_id'] ?? 0);
        if ($outletId <= 0) {
            return $this->failSale($sale, $ref, 'Unknown outlet.', $deviceUuid, $deviceLabel, $user, []);
        }

        // The sale's real time on the till — NOT the sync time.
        $offlineDt = trim((string) ($sale['created_datetime'] ?? ''));
        $offlineDt = ($offlineDt !== '' && strtotime($offlineDt) !== false)
            ? date('Y-m-d H:i:s', (int) strtotime($offlineDt))
            : date('Y-m-d H:i:s');

        $paidTotal = round(
            (float) ($sale['paid'] ?? 0)
            + (float) ($sale['transfer_paid'] ?? 0)
            + (float) ($sale['transfer_paid_bank'] ?? 0)
            + (float) ($sale['deposit_used'] ?? 0),
            2
        );

        $flags = [];
        if ($paidTotal + 0.01 < $grandTotal) {
            $flags[] = OfflineRepository::FLAG_OFFLINE_CREDIT;
        }
        if ((float) ($sale['deposit_used'] ?? 0) > 0) {
            $flags[] = 'offline_deposit';
        }
        if ($skew > OfflineRepository::CLOCK_SKEW_SECONDS) {
            $flags[] = OfflineRepository::FLAG_CLOCK_SKEW;
        }

        $lines = [];
        $codes = [];
        foreach ($items as $it) {
            $lines[] = [
                'code' => (string) $it['pcode'],
                'price' => (float) ($it['price'] ?? 0),
                'qty' => (float) ($it['qty'] ?? 0),
                'set' => '',
            ];
            $codes[] = (string) $it['pcode'];
        }

        try {
            $domain = new Sale(
                lines: $lines,
                discountRaw: (string) ($sale['discount_total'] ?? '0'),
                grandTotal: $grandTotal,
                tax: (float) ($sale['tax_amt'] ?? 0),
                customerId: (string) ($sale['customer_id'] ?? '0'),
                paidBy: (string) ($sale['payment_method'] ?? ''),
                paidCash: (float) ($sale['paid'] ?? 0),
                paidPos: (float) ($sale['transfer_paid'] ?? 0),
                paidBank: (float) ($sale['transfer_paid_bank'] ?? 0),
                depositUsed: (float) ($sale['deposit_used'] ?? 0),
                returnChange: (string) ($sale['returned_change'] ?? ''),
                cardNumber: (string) ($sale['gift_card'] ?? ''),
                cheque: (string) ($sale['cheque_number'] ?? ''),
                walkInName: (string) ($sale['walk_in_name'] ?? ''),
                suspendId: '0'
            );

            $orderId = $this->sales->store($domain, [
                'customer_id' => (string) ($sale['customer_id'] ?? '0'),
                'paid_by' => (string) ($sale['payment_method'] ?? ''),
                'outlet' => $outletId,
                'suspend_id' => '0',
                'card_number' => (string) ($sale['gift_card'] ?? ''),
                'cheque' => (string) ($sale['cheque_number'] ?? ''),
                'addi_card_number' => (string) ($sale['card_number'] ?? ''),
                'user_id' => (int) $user->id,
                'datetime' => $offlineDt,
            ]);
        } catch (SaleRefused $e) {
            return $this->failSale($sale, $ref, $e->getMessage(), $deviceUuid, $deviceLabel, $user, $flags);
        } catch (\Throwable $e) {
            error_log('Offline import failed for ' . $ref . ': ' . $e->getMessage());

            return $this->failSale(
                $sale,
                $ref,
                'Import failed. The sale is still queued on your device.',
                $deviceUuid,
                $deviceLabel,
                $user,
                $flags
            );
        }

        // Bookkeeping outside the sale transaction.
        $this->offline->stampOfflineOrder($orderId, [
            'offline_ref' => $ref,
            'device_label' => $deviceLabel,
            'offline_credit' => \in_array(OfflineRepository::FLAG_OFFLINE_CREDIT, $flags, true) ? 1 : 0,
            'offline_created_datetime' => $offlineDt,
            'synced_datetime' => date('Y-m-d H:i:s'),
        ]);

        // Anything the sale pushed below zero is recorded for the stock-take screen.
        $negative = [];
        foreach ($this->offline->inventorySnapshot($codes, $outletId) as $code => $qty) {
            if ($qty < 0) {
                $negative[$code] = $qty;
            }
        }

        if ($negative !== []) {
            $flags[] = OfflineRepository::FLAG_NEGATIVE_STOCK;
            $this->offline->recordConflicts($ref, $orderId, $negative, $outletId, $deviceLabel);
        }

        $flagString = $flags !== [] ? implode(',', $flags) : null;

        $this->offline->logSyncResult($ref, 'imported', [
            'outlet_id' => $outletId,
            'device_uuid' => $deviceUuid !== '' ? $deviceUuid : null,
            'device_label' => $deviceLabel !== '' ? $deviceLabel : null,
            'order_id' => $orderId,
            'message' => 'Imported.',
            'conflict_flags' => $flagString,
            'payload_json' => json_encode($sale),
            'created_user_id' => (int) $user->id,
        ]);

        $this->offline->recordReceipt($sale, OfflineRepository::RECEIPT_IMPORTED, [
            'device_uuid' => $deviceUuid,
            'device_label' => $deviceLabel,
            'user_id' => (int) $user->id,
            'order_id' => $orderId,
            'message' => 'Imported.',
            'conflict_flags' => $flagString,
        ]);

        return [
            'ref' => $ref,
            'status' => 'imported',
            'order_id' => $orderId,
            'message' => 'Imported.',
            'flags' => $flags,
        ];
    }

    /** @param array<string,mixed> $sale @param array<int,string> $flags */
    private function failSale(
        array $sale,
        string $ref,
        string $message,
        string $deviceUuid,
        string $deviceLabel,
        SessionUser $user,
        array $flags
    ): array {
        $flagString = $flags !== [] ? implode(',', $flags) : null;

        $this->offline->logSyncResult($ref, 'error', [
            'outlet_id' => (int) ($sale['outlet_id'] ?? 0),
            'device_uuid' => $deviceUuid !== '' ? $deviceUuid : null,
            'device_label' => $deviceLabel !== '' ? $deviceLabel : null,
            'message' => substr($message, 0, 255),
            'conflict_flags' => $flagString,
            'payload_json' => json_encode($sale),
            'created_user_id' => (int) $user->id,
        ]);

        $this->offline->recordReceipt($sale, OfflineRepository::RECEIPT_ERROR, [
            'device_uuid' => $deviceUuid,
            'device_label' => $deviceLabel,
            'user_id' => (int) $user->id,
            'message' => $message,
            'conflict_flags' => $flagString,
        ]);

        return [
            'ref' => $ref,
            'status' => 'error',
            'message' => $message,
            'flags' => $flags,
        ];
    }

    /* ------------------------------------------------------------- device save */

    #[Route('/pos/device_save', name: 'pos_device_save', methods: ['POST'])]
    #[Route('/api/pos/devices', name: 'api_pos_devices_save', methods: ['POST'])]
    public function deviceSave(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return Json::fail('Not authenticated. Please sign in again to sync your pending sales.', [], Json::UNAUTHENTICATED);
        }

        if ((int) $user->role >= 3) {
            return Json::fail('Not allowed.', [], Json::FORBIDDEN);
        }

        if ($this->tenant->isReadOnly()) {
            return Json::fail('This shop is read-only right now, so nothing can be saved.', [], Json::FORBIDDEN);
        }

        $this->csrf->assert($request);
        $in = $this->body($request);

        $id = (int) ($in['id'] ?? 0);
        if ($id <= 0) {
            return Json::fail('Missing device.');
        }

        if ($this->offline->device($id) === null) {
            return Json::fail('Device not found.', [], Json::NOT_FOUND);
        }

        $action = (string) ($in['action'] ?? '');

        if ($action === 'retire') {
            $this->offline->retireDevice($id, (string) ($in['note'] ?? ''));

            return Json::ok(['id' => $id], 'Device retired. It no longer raises the report flag.');
        }

        if ($action === 'revive') {
            $this->offline->reviveDevice($id);

            return Json::ok(['id' => $id], 'Device restored.');
        }

        if ($action === 'rename') {
            $label = trim((string) ($in['label'] ?? ''));

            if ($label === '') {
                return Json::fail('Please enter a name.', ['label' => 'Required'], Json::INVALID);
            }

            $this->offline->updateDevice($id, ['device_label' => substr($label, 0, 64)]);

            return Json::ok(['id' => $id, 'label' => substr($label, 0, 64)], 'Renamed.');
        }

        return Json::fail('Unknown action.');
    }

    /* ---------------------------------------------------------------- screens */

    #[Route('/pos/devices', name: 'pos_devices', methods: ['GET'])]
    public function devices(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }
        if ((int) $user->role >= 3) {
            return $this->redirect('/dashboard');
        }

        $user = $this->locale->apply($user, $request);
        $token = $this->csrf->token($request);
        $staleMinutes = $this->offline->staleMinutes();

        $outletNames = [];
        try {
            foreach ($this->tenant->db()->fetchAllAssociative('SELECT id, name FROM outlets') as $o) {
                $outletNames[(int) $o['id']] = (string) $o['name'];
            }
        } catch (\Throwable) {
            $outletNames = [];
        }

        $title = $this->translator->t('offline_devices', $user->locale);
        $data = $this->payload->shell($user, $title, 'pos', self::STRINGS);
        $data += [
            'devices' => $this->offline->devices(),
            'outlet_names' => $outletNames,
            'stale_cutoff' => time() - ($staleMinutes * 60),
            'stale_minutes' => $staleMinutes,
            'pageJs' => '/assets/js/pages/pos-offline.js',
            'csrf' => $token,
        ];
        $data['app_json'] = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $response = $this->render('pos/devices.html.twig', $data);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/pos/offline_imports', name: 'pos_offline_imports', methods: ['GET'])]
    public function importLogs(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }
        if ((int) $user->role >= 3) {
            return $this->redirect('/dashboard');
        }

        $user = $this->locale->apply($user, $request);
        $token = $this->csrf->token($request);

        $filters = [
            'q' => trim(strip_tags((string) $request->query->get('q', ''))),
            'status' => trim(strip_tags((string) $request->query->get('status', ''))),
            'flag' => trim(strip_tags((string) $request->query->get('flag', ''))),
            'outlet_id' => (int) $request->query->get('outlet_id', 0),
            'from' => trim(strip_tags((string) $request->query->get('from', ''))),
            'to' => trim(strip_tags((string) $request->query->get('to', ''))),
        ];

        $perPage = 50;
        $page = max(1, (int) $request->query->get('page', 1));
        $offset = ($page - 1) * $perPage;

        $logs = $this->offline->importLogs($filters, $perPage, $offset);
        if ($logs !== []) {
            $flagMap = [
                'negative_stock' => 'offline_flag_negative_stock',
                'clock_skew' => 'offline_flag_clock_skew',
                'offline_credit' => 'offline_flag_offline_credit',
                'offline_deposit' => 'offline_flag_offline_deposit',
            ];

            foreach ($logs as &$log) {
                $decoded = json_decode((string) ($log['payload_json'] ?? ''), true);
                $log['payload_pretty'] = $decoded !== null ? json_encode($decoded, JSON_PRETTY_PRINT) : '';

                $flags = array_filter(array_map('trim', explode(',', (string) ($log['conflict_flags'] ?? ''))));
                $log['flag_labels'] = [];
                foreach ($flags as $flag) {
                    $log['flag_labels'][] = $this->translator->t($flagMap[$flag] ?? $flag, $user->locale);
                }
            }
            unset($log);
        }

        $total = $this->offline->importLogsCount($filters);
        $flattened = [];
        foreach ($request->query->all() as $key => $value) {
            if ($key !== 'page' && \is_scalar($value)) {
                $flattened[(string) $key] = (string) $value;
            }
        }

        $outletNames = [];
        $outlets = [];
        try {
            $outlets = $this->tenant->db()->fetchAllAssociative("SELECT id, name FROM outlets WHERE status = '1' ORDER BY name ASC");
            foreach ($outlets as $o) {
                $outletNames[(int) $o['id']] = (string) $o['name'];
            }
        } catch (\Throwable) {
            $outlets = [];
        }

        $title = $this->translator->t('offline_imports', $user->locale);
        $data = $this->payload->shell($user, $title, 'pos', self::STRINGS);
        $data += [
            'logs' => $logs,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'pages' => (int) ceil($total / max(1, $perPage)),
            'filters' => $filters,
            'outlets' => $outlets,
            'outlet_names' => $outletNames,
            'conflict_count' => \count($this->offline->conflicts()),
            'base_qs' => http_build_query($flattened),
            'pageJs' => '',
            'csrf' => $token,
        ];
        $data['app_json'] = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $response = $this->render('pos/offline_imports.html.twig', $data);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/pos/offline_conflicts', name: 'pos_offline_conflicts', methods: ['GET'])]
    public function conflicts(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }
        if ((int) $user->role >= 3) {
            return $this->redirect('/dashboard');
        }

        $user = $this->locale->apply($user, $request);
        $token = $this->csrf->token($request);
        $outletId = (int) $request->query->get('outlet_id', 0);

        $outletNames = [];
        try {
            foreach ($this->tenant->db()->fetchAllAssociative('SELECT id, name FROM outlets') as $o) {
                $outletNames[(int) $o['id']] = (string) $o['name'];
            }
        } catch (\Throwable) {
            $outletNames = [];
        }

        $title = $this->translator->t('offline_conflicts', $user->locale);
        $data = $this->payload->shell($user, $title, 'pos', self::STRINGS);
        $data += [
            'rows' => $this->offline->conflicts($outletId),
            'outlet_names' => $outletNames,
            'pageJs' => '',
            'csrf' => $token,
        ];
        $data['app_json'] = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $response = $this->render('pos/offline_conflicts.html.twig', $data);

        return $this->csrf->attach($response, $token);
    }

    #[Route('/pos/offline_queue', name: 'pos_offline_queue', methods: ['GET'])]
    public function queue(Request $request): Response
    {
        $user = $this->session->user($request);

        if ($user === null) {
            return $this->redirect('/');
        }

        $user = $this->locale->apply($user, $request);
        $token = $this->csrf->token($request);
        $outletId = (int) $user->outlet;
        if ($outletId <= 0 && (int) $user->role === 1) {
            $outletId = (int) $request->cookies->get('outlet', 0);
        }
        if ($outletId <= 0) {
            try {
                $outletId = (int) $this->tenant->db()->fetchOne('SELECT id FROM outlets ORDER BY id ASC LIMIT 1');
            } catch (\Throwable) {
                $outletId = 0;
            }
        }

        $title = $this->translator->t('offline_queue_title', $user->locale);
        $data = $this->payload->shell($user, $title, 'pos', self::STRINGS);
        $data += [
            'offline_enabled' => $this->offline->isEnabled(),
            'outlet_id' => $outletId,
            'pageJs' => '',
            'csrf' => $token,
        ];
        $data['app_json'] = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $response = $this->render('pos/offline_queue.html.twig', $data);

        return $this->csrf->attach($response, $token);
    }

    private function body(Request $request): array
    {
        $data = json_decode((string) $request->getContent(), true);

        return \is_array($data) ? $data : $request->request->all();
    }
}