<?php

declare(strict_types=1);

namespace App\Repository;

use App\Tenancy\TenantContext;
use Doctrine\DBAL\Connection;

/**
 * F4.3 — POS offline queue and devices: data access.
 *
 * Port of `application/models/Offline_model.php`, reduced to what the server
 * needs while the till queues sales on the device: the feature switches, the
 * device registry + heartbeat, the cached bootstrap payload, and the import
 * bookkeeping (idempotency, sync log, conflicts, receipt archive).
 *
 * Every table/column is probed before use: an install that has not run the
 * offline migration yet answers "switched off", not a 500.
 */
final class OfflineRepository
{
    public const FLAG_NEGATIVE_STOCK = 'negative_stock';
    public const FLAG_CLOCK_SKEW = 'clock_skew';
    public const FLAG_OFFLINE_CREDIT = 'offline_credit';

    public const RECEIPT_IMPORTED = 'imported';
    public const RECEIPT_DUPLICATE = 'duplicate';
    public const RECEIPT_ERROR = 'error';

    public const CLOCK_SKEW_SECONDS = 900;

    /** @var array<string,bool> */
    private static array $schema = [];

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly LedgerRepository $ledger,
        private readonly SetRepository $sets,
        private readonly SettingRepository $setting,
        private readonly string $brand,
    ) {
    }

    private function db(): Connection
    {
        return $this->tenant->db();
    }

    /* ------------------------------------------------------ schema probes */

    public function tableExists(string $table): bool
    {
        $key = 'table:' . strtolower($table);

        if (isset(self::$schema[$key])) {
            return self::$schema[$key];
        }

        try {
            $found = (int) $this->db()->fetchOne(
                'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                [$table]
            ) > 0;
        } catch (\Throwable) {
            $found = false;
        }

        return self::$schema[$key] = $found;
    }

    public function columnExists(string $table, string $column): bool
    {
        $key = strtolower($table . '.' . $column);

        if (isset(self::$schema[$key])) {
            return self::$schema[$key];
        }

        try {
            $found = (int) $this->db()->fetchOne(
                'SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                [$table, $column]
            ) > 0;
        } catch (\Throwable) {
            $found = false;
        }

        return self::$schema[$key] = $found;
    }

    /* ----------------------------------------------------- feature switches */

    public function isEnabled(): bool
    {
        if (!$this->columnExists('site_setting', 'offline_pos_enabled')) {
            return false;
        }

        try {
            return (int) $this->db()->fetchOne('SELECT offline_pos_enabled FROM site_setting LIMIT 1') === 1;
        } catch (\Throwable) {
            return false;
        }
    }

    public function alwaysOnlineMode(): string
    {
        if (!$this->columnExists('site_setting', 'pos_always_online')) {
            return 'no';
        }

        try {
            $value = strtolower(trim((string) $this->db()->fetchOne('SELECT pos_always_online FROM site_setting LIMIT 1')));
        } catch (\Throwable) {
            return 'no';
        }

        if ($value === 'yes' || $value === '1' || $value === 'on') {
            return 'yes';
        }
        if ($value === 'no' || $value === '0' || $value === 'off') {
            return 'no';
        }

        return 'auto';
    }

    public function alwaysOnline(bool $isLocal): bool
    {
        $mode = $this->alwaysOnlineMode();

        if ($mode === 'yes') {
            return true;
        }
        if ($mode === 'no') {
            return false;
        }

        return $isLocal;
    }

    public function offlineSalesMode(): string
    {
        if (!$this->columnExists('site_setting', 'pos_offline_sales')) {
            return 'yes';
        }

        try {
            $value = strtolower(trim((string) $this->db()->fetchOne('SELECT pos_offline_sales FROM site_setting LIMIT 1')));
        } catch (\Throwable) {
            return 'auto';
        }

        if ($value === 'yes' || $value === '1' || $value === 'on') {
            return 'yes';
        }
        if ($value === 'no' || $value === '0' || $value === 'off') {
            return 'no';
        }

        return 'auto';
    }

    /** A local host or private/LAN/intranet name — a failed request means the server is down. */
    public static function isLocalNetworkHost(string $host): bool
    {
        $host = strtolower(trim((string) preg_replace('/:\d+$/', '', trim($host)), '[]'));

        if ($host === '') {
            return true;
        }

        if (\in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
            return true;
        }

        // RFC 6761 reserved names used by the local dev stack.
        if (str_ends_with($host, '.localhost')) {
            return true;
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
        }

        if (!str_contains($host, '.')) {
            return true;
        }

        foreach (['.local', '.lan', '.home', '.internal', '.localdomain', '.test'] as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return true;
            }
        }

        return false;
    }

    public function queueSalesEnabled(bool $isLocalNetwork): bool
    {
        if (!$this->isEnabled()) {
            return false;
        }

        if ($this->alwaysOnlineMode() === 'yes') {
            return false;
        }

        $mode = $this->offlineSalesMode();

        if ($mode === 'no') {
            return false;
        }
        if ($mode === 'yes') {
            return true;
        }

        return !$isLocalNetwork;
    }

    public function staleMinutes(): int
    {
        if (!$this->columnExists('site_setting', 'offline_stale_minutes')) {
            return 15;
        }

        try {
            $mins = (int) $this->db()->fetchOne('SELECT offline_stale_minutes FROM site_setting LIMIT 1');
        } catch (\Throwable) {
            return 15;
        }

        return $mins < 1 ? 15 : $mins;
    }

    public function installId(): string
    {
        if (!$this->columnExists('site_setting', 'install_id')) {
            return '';
        }

        try {
            $id = trim((string) $this->db()->fetchOne('SELECT install_id FROM site_setting LIMIT 1'));
        } catch (\Throwable) {
            return '';
        }

        if ($id !== '') {
            return $id;
        }

        $id = 'inst-' . substr(md5(uniqid('', true) . random_int(1, PHP_INT_MAX)), 0, 12);

        try {
            $this->db()->executeStatement('UPDATE site_setting SET install_id = ? WHERE id = 1', [$id]);
        } catch (\Throwable) {
            // the generated id still works for this response
        }

        return $id;
    }

    /** @return array<string,mixed> */
    public function settings(bool $isLocalNetwork): array
    {
        return [
            'enabled' => $this->isEnabled(),
            'fast_load' => $this->isEnabled(),
            'queue_sales' => $this->queueSalesEnabled($isLocalNetwork),
            'offline_sales_mode' => $this->offlineSalesMode(),
            'local_server' => $isLocalNetwork,
            'stale_minutes' => $this->staleMinutes(),
            'always_online' => $this->alwaysOnline($isLocalNetwork),
            'always_online_mode' => $this->alwaysOnlineMode(),
        ];
    }

    /* -------------------------------------------------------- device registry */

    public function hasDeviceTable(): bool
    {
        return $this->tableExists('pos_devices');
    }

    /**
     * Register (or refresh) a till. Called on every POS load and heartbeat.
     *
     * @param array<string,mixed> $d device_uuid, device_label, outlet_id, user_id,
     *                              pending_count, pending_total, pending_oldest, app_version
     */
    public function registerDevice(array $d): int|false
    {
        if (!$this->hasDeviceTable()) {
            return false;
        }

        $uuid = trim((string) ($d['device_uuid'] ?? ''));

        if ($uuid === '') {
            return false;
        }

        $now = date('Y-m-d H:i:s');
        $outlet = (int) ($d['outlet_id'] ?? 0);
        $pending = max(0, (int) ($d['pending_count'] ?? 0));
        $label = trim((string) ($d['device_label'] ?? ''));
        $hasTotal = $this->columnExists('pos_devices', 'pending_total');
        $pTotal = round((float) ($d['pending_total'] ?? 0), 2);
        $pOldestRaw = trim((string) ($d['pending_oldest'] ?? ''));
        $pOldest = ($pOldestRaw !== '' && strtotime($pOldestRaw) !== false)
            ? date('Y-m-d H:i:s', (int) strtotime($pOldestRaw))
            : null;

        $existing = $this->deviceByUuid($uuid);

        if ($existing !== null) {
            $update = [
                'outlet_id' => $outlet,
                'user_id' => isset($d['user_id']) ? (int) $d['user_id'] : (int) ($existing['user_id'] ?? 0),
                'pending_count' => $pending,
                'last_seen_datetime' => $now,
            ];

            if ($hasTotal) {
                $update['pending_total'] = $pTotal;
                $update['pending_oldest_datetime'] = $pOldest;
            }

            if ($label !== '' && trim((string) ($existing['device_label'] ?? '')) === '') {
                $update['device_label'] = $label;
            }

            if (!empty($d['app_version'])) {
                $update['app_version'] = substr((string) $d['app_version'], 0, 20);
            }

            $this->db()->update('pos_devices', $update, ['id' => (int) $existing['id']]);

            return (int) $existing['id'];
        }

        if ($label === '') {
            $label = $this->nextDeviceLabel($outlet);
        }

        $insert = [
            'device_uuid' => $uuid,
            'device_label' => $label,
            'outlet_id' => $outlet,
            'user_id' => isset($d['user_id']) ? (int) $d['user_id'] : 0,
            'pending_count' => $pending,
            'last_seen_datetime' => $now,
            'app_version' => !empty($d['app_version']) ? substr((string) $d['app_version'], 0, 20) : null,
            'status' => 1,
            'created_datetime' => $now,
        ];

        if ($hasTotal) {
            $insert['pending_total'] = $pTotal;
            $insert['pending_oldest_datetime'] = $pOldest;
        }

        $this->db()->insert('pos_devices', $insert);

        return (int) $this->db()->lastInsertId();
    }

    private function nextDeviceLabel(int $outletId): string
    {
        try {
            $rows = $this->db()->fetchFirstColumn(
                'SELECT device_label FROM pos_devices WHERE outlet_id = ?',
                [$outletId]
            );
        } catch (\Throwable) {
            $rows = [];
        }

        $used = [];
        foreach ($rows as $label) {
            $used[(string) $label] = true;
        }

        $n = 1;
        while (isset($used['Till ' . $n])) {
            $n++;
        }

        return 'Till ' . $n;
    }

    public function markSynced(string $uuid): void
    {
        if (!$this->hasDeviceTable() || !$this->columnExists('pos_devices', 'last_sync_datetime')) {
            return;
        }

        $now = date('Y-m-d H:i:s');
        $update = [
            'last_sync_datetime' => $now,
            'last_seen_datetime' => $now,
            'pending_count' => 0,
        ];

        if ($this->columnExists('pos_devices', 'pending_total')) {
            $update['pending_total'] = 0;
            $update['pending_oldest_datetime'] = null;
        }

        $this->db()->update('pos_devices', $update, ['device_uuid' => $uuid]);
    }

    /** @return array<int,array<string,mixed>> */
    public function devices(int $outletId = 0, bool $includeRetired = true): array
    {
        if (!$this->hasDeviceTable()) {
            return [];
        }

        $sql = 'SELECT * FROM pos_devices WHERE 1 = 1';
        $params = [];

        if ($outletId > 0) {
            $sql .= ' AND outlet_id = ?';
            $params[] = $outletId;
        }
        if (!$includeRetired) {
            $sql .= ' AND status = 1';
        }

        $sql .= ' ORDER BY outlet_id ASC, id ASC';

        try {
            return $this->db()->fetchAllAssociative($sql, $params);
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return array<string,mixed>|null */
    public function device(int $id): ?array
    {
        if (!$this->hasDeviceTable()) {
            return null;
        }

        try {
            $row = $this->db()->fetchAssociative('SELECT * FROM pos_devices WHERE id = ? LIMIT 1', [$id]);
        } catch (\Throwable) {
            return null;
        }

        return $row === false ? null : $row;
    }

    /** @return array<string,mixed>|null */
    public function deviceByUuid(string $uuid): ?array
    {
        if (!$this->hasDeviceTable() || $uuid === '') {
            return null;
        }

        try {
            $row = $this->db()->fetchAssociative('SELECT * FROM pos_devices WHERE device_uuid = ? LIMIT 1', [$uuid]);
        } catch (\Throwable) {
            return null;
        }

        return $row === false ? null : $row;
    }

    public function updateDevice(int $id, array $data): void
    {
        if (!$this->hasDeviceTable() || $data === []) {
            return;
        }

        $this->db()->update('pos_devices', $data, ['id' => $id]);
    }

    public function retireDevice(int $id, string $note = ''): void
    {
        if (!$this->hasDeviceTable()) {
            return;
        }

        $this->db()->update('pos_devices', [
            'status' => 0,
            'pending_count' => 0,
            'retired_note' => substr($note, 0, 255),
        ], ['id' => $id]);
    }

    public function reviveDevice(int $id): void
    {
        if (!$this->hasDeviceTable()) {
            return;
        }

        $this->db()->update('pos_devices', ['status' => 1, 'retired_note' => null], ['id' => $id]);
    }

    /* ---------------------------------------------------- import bookkeeping */

    /** @return array<string,mixed>|null */
    public function findOrderByRef(string $ref): ?array
    {
        if ($ref === '' || !$this->columnExists('orders', 'offline_ref')) {
            return null;
        }

        try {
            $row = $this->db()->fetchAssociative('SELECT * FROM orders WHERE offline_ref = ? LIMIT 1', [$ref]);
        } catch (\Throwable) {
            return null;
        }

        return $row === false ? null : $row;
    }

    public function hasSyncLog(string $ref): bool
    {
        if (!$this->tableExists('offline_sync_log')) {
            return false;
        }

        try {
            return (int) $this->db()->fetchOne(
                "SELECT COUNT(*) FROM offline_sync_log WHERE offline_ref = ? AND status = 'imported'",
                [$ref]
            ) > 0;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Current stock for the codes touched, so the import can detect an oversell.
     *
     * @param array<int,string> $codes
     * @return array<string,float>
     */
    public function inventorySnapshot(array $codes, int $outletId): array
    {
        $codes = array_values(array_unique(array_filter(array_map(
            static fn ($c): string => trim((string) $c),
            $codes
        ), static fn (string $c): bool => $c !== '')));

        if ($codes === []) {
            return [];
        }

        try {
            $rows = $this->db()->fetchAllAssociative(
                'SELECT product_code, SUM(qty) AS qty FROM inventory WHERE outlet_id = ?'
                . ' AND product_code IN (' . implode(',', array_fill(0, \count($codes), '?')) . ')'
                . ' GROUP BY product_code',
                array_merge([$outletId], $codes)
            );
        } catch (\Throwable) {
            return [];
        }

        $out = [];
        foreach ($rows as $r) {
            $out[(string) $r['product_code']] = (float) $r['qty'];
        }

        return $out;
    }

    /** Write the offline provenance onto a freshly imported order. */
    public function stampOfflineOrder(int $orderId, array $data): void
    {
        if (!$this->columnExists('orders', 'offline_ref')) {
            return;
        }

        $update = [];
        foreach (['offline_ref', 'device_label', 'offline_credit'] as $col) {
            if (\array_key_exists($col, $data) && $this->columnExists('orders', $col)) {
                $update[$col] = $data[$col];
            }
        }
        foreach (['offline_created_datetime', 'synced_datetime'] as $col) {
            if (!empty($data[$col]) && $this->columnExists('orders', $col)) {
                $update[$col] = $data[$col];
            }
        }

        if ($update === []) {
            return;
        }

        $this->db()->update('orders', $update, ['id' => $orderId]);
    }

    public function logSyncResult(string $ref, string $status, array $extra = []): bool
    {
        if (!$this->tableExists('offline_sync_log')) {
            return false;
        }

        $row = array_merge([
            'offline_ref' => $ref,
            'outlet_id' => 0,
            'device_uuid' => null,
            'device_label' => null,
            'status' => $status,
            'order_id' => null,
            'message' => null,
            'conflict_flags' => null,
            'payload_json' => null,
            'created_user_id' => null,
            'created_datetime' => date('Y-m-d H:i:s'),
        ], $extra);

        try {
            $this->db()->insert('offline_sync_log', $row);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /** @param array<string,float> $negative code => qty_after */
    public function recordConflicts(string $ref, int $orderId, array $negative, int $outletId, string $deviceLabel): void
    {
        if (!$this->tableExists('offline_conflicts') || $negative === []) {
            return;
        }

        $now = date('Y-m-d H:i:s');

        foreach ($negative as $code => $qtyAfter) {
            try {
                $this->db()->insert('offline_conflicts', [
                    'offline_ref' => $ref,
                    'order_id' => $orderId > 0 ? $orderId : null,
                    'product_code' => (string) $code,
                    'outlet_id' => $outletId,
                    'qty_after' => (float) $qtyAfter,
                    'device_label' => $deviceLabel !== '' ? substr($deviceLabel, 0, 64) : null,
                    'created_datetime' => $now,
                ]);
            } catch (\Throwable) {
                // one bad conflict row must not fail the import
            }
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function conflicts(int $outletId = 0, int $limit = 200): array
    {
        if (!$this->tableExists('offline_conflicts')) {
            return [];
        }

        $sql = 'SELECT c.product_code, MAX(p.name) AS product_name, c.outlet_id,
                       COUNT(*) AS import_count, MAX(c.created_datetime) AS last_import,
                       MAX(c.device_label) AS device_label
                  FROM offline_conflicts c
                  LEFT JOIN products p ON p.code = c.product_code
                 WHERE 1 = 1';
        $params = [];

        if ($outletId > 0) {
            $sql .= ' AND c.outlet_id = ?';
            $params[] = $outletId;
        }

        $sql .= ' GROUP BY c.product_code, c.outlet_id ORDER BY last_import DESC LIMIT ' . max(1, $limit);

        try {
            $rows = $this->db()->fetchAllAssociative($sql, $params);
        } catch (\Throwable) {
            return [];
        }

        foreach ($rows as &$row) {
            try {
                $row['qty_now'] = $this->db()->fetchOne(
                    'SELECT COALESCE(SUM(qty), 0) FROM inventory WHERE product_code = ? AND outlet_id = ?',
                    [(string) $row['product_code'], (int) $row['outlet_id']]
                );
                $row['qty_now'] = $row['qty_now'] === null ? null : (float) $row['qty_now'];

                $refs = $this->db()->fetchFirstColumn(
                    'SELECT offline_ref FROM offline_conflicts WHERE product_code = ? AND outlet_id = ? ORDER BY id DESC LIMIT 10',
                    [(string) $row['product_code'], (int) $row['outlet_id']]
                );
                $row['refs'] = array_values($refs);
            } catch (\Throwable) {
                $row['qty_now'] = null;
                $row['refs'] = [];
            }
        }
        unset($row);

        return $rows;
    }

    /** @return array<int,array<string,mixed>> */
    public function importLogs(array $filters = [], int $limit = 50, int $offset = 0): array
    {
        if (!$this->tableExists('offline_sync_log')) {
            return [];
        }

        [$where, $params] = $this->logWhere($filters);

        try {
            return $this->db()->fetchAllAssociative(
                'SELECT * FROM offline_sync_log' . $where . ' ORDER BY id DESC LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset),
                $params
            );
        } catch (\Throwable) {
            return [];
        }
    }

    public function importLogsCount(array $filters = []): int
    {
        if (!$this->tableExists('offline_sync_log')) {
            return 0;
        }

        [$where, $params] = $this->logWhere($filters);

        try {
            return (int) $this->db()->fetchOne('SELECT COUNT(*) FROM offline_sync_log' . $where, $params);
        } catch (\Throwable) {
            return 0;
        }
    }

    /** @return array{0:string,1:array<int,mixed>} */
    private function logWhere(array $filters): array
    {
        $where = ' WHERE 1 = 1';
        $params = [];

        if (!empty($filters['status'])) {
            $where .= ' AND status = ?';
            $params[] = (string) $filters['status'];
        }
        if (!empty($filters['outlet_id'])) {
            $where .= ' AND outlet_id = ?';
            $params[] = (int) $filters['outlet_id'];
        }
        if (!empty($filters['flag'])) {
            $where .= ' AND conflict_flags LIKE ?';
            $params[] = '%' . (string) $filters['flag'] . '%';
        }
        if (!empty($filters['from'])) {
            $where .= ' AND created_datetime >= ?';
            $params[] = (string) $filters['from'] . ' 00:00:00';
        }
        if (!empty($filters['to'])) {
            $where .= ' AND created_datetime <= ?';
            $params[] = (string) $filters['to'] . ' 23:59:59';
        }
        if (!empty($filters['q'])) {
            $like = '%' . (string) $filters['q'] . '%';
            $where .= ' AND (offline_ref LIKE ? OR device_label LIKE ? OR message LIKE ?)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }

        return [$where, $params];
    }

    /** Upsert the server's copy of one offline receipt (never downgrades an imported one). */
    public function recordReceipt(array $sale, string $state, array $extra = []): void
    {
        if (!$this->tableExists('offline_receipts')) {
            return;
        }

        $ref = trim((string) ($sale['offline_ref'] ?? ''));
        if ($ref === '') {
            $ref = 'noref-' . substr(md5((string) json_encode($sale)), 0, 16);
        }

        $items = \is_array($sale['items'] ?? null) ? $sale['items'] : [];
        $itemCount = 0;
        $totalQty = 0.0;
        foreach ($items as $it) {
            if (!\is_array($it)) {
                continue;
            }
            $itemCount++;
            $totalQty += (float) ($it['qty'] ?? 0);
        }

        $paid = (float) ($sale['paid'] ?? 0)
            + (float) ($sale['transfer_paid'] ?? 0)
            + (float) ($sale['transfer_paid_bank'] ?? 0)
            + (float) ($sale['deposit_used'] ?? 0);

        $receiptDt = trim((string) ($sale['created_datetime'] ?? ''));
        $receiptDt = ($receiptDt !== '' && strtotime($receiptDt) !== false)
            ? date('Y-m-d H:i:s', (int) strtotime($receiptDt))
            : null;

        $now = date('Y-m-d H:i:s');

        $row = [
            'install_id' => substr(trim((string) ($sale['install_id'] ?? '')), 0, 40) ?: null,
            'origin' => substr(trim((string) ($sale['origin'] ?? '')), 0, 120) ?: null,
            'outlet_id' => (int) ($sale['outlet_id'] ?? 0),
            'device_uuid' => isset($extra['device_uuid']) ? substr((string) $extra['device_uuid'], 0, 64) : null,
            'device_label' => isset($extra['device_label']) ? substr((string) $extra['device_label'], 0, 64) : null,
            'user_id' => isset($extra['user_id']) ? (int) $extra['user_id'] : null,
            'receipt_status' => $state,
            'order_id' => isset($extra['order_id']) ? (int) $extra['order_id'] : null,
            'grandtotal' => round((float) ($sale['grandtotal'] ?? 0), 2),
            'paid_total' => round($paid, 2),
            'item_count' => $itemCount,
            'total_qty' => round($totalQty, 4),
            'customer_name' => substr((string) (!empty($sale['customer_name']) ? $sale['customer_name'] : ($sale['walk_in_name'] ?? '')), 0, 120),
            'payment_method' => isset($sale['payment_method']) ? substr(trim((string) $sale['payment_method']), 0, 64) : null,
            'receipt_datetime' => $receiptDt,
            'payload_json' => json_encode($sale),
            'conflict_flags' => isset($extra['conflict_flags']) ? substr((string) $extra['conflict_flags'], 0, 255) : null,
            'last_message' => isset($extra['message']) ? substr((string) $extra['message'], 0, 255) : null,
            'updated_datetime' => $now,
        ];

        try {
            $existing = $this->db()->fetchAssociative('SELECT * FROM offline_receipts WHERE offline_ref = ? LIMIT 1', [$ref]);

            if ($existing !== false) {
                if ((string) ($existing['receipt_status'] ?? '') === self::RECEIPT_IMPORTED && $state !== self::RECEIPT_IMPORTED) {
                    $row['receipt_status'] = self::RECEIPT_IMPORTED;
                    unset($row['order_id']);
                }
                $row['attempts'] = (int) ($existing['attempts'] ?? 0) + 1;
                $this->db()->update('offline_receipts', $row, ['id' => (int) $existing['id']]);

                return;
            }

            $row['offline_ref'] = $ref;
            $row['attempts'] = 1;
            $row['created_datetime'] = $now;
            $this->db()->insert('offline_receipts', $row);
        } catch (\Throwable) {
            // the archive is an aid; the import itself already succeeded or failed cleanly
        }
    }

    /* ------------------------------------------------------ bootstrap payload */

    /** @return array<string,mixed> */
    public function bootstrapPayload(int $outletId, int $userId, bool $isLocalNetwork): array
    {
        $catalog = [];
        try {
            $rows = $this->db()->fetchAllAssociative(
                'SELECT pi.code, pi.name, pi.retail_price, pi.qty,
                        COALESCE(pr.wholesale_price, 0) AS wholesale_price,
                        COALESCE(pr.purchase_price, 0) AS purchase_price,
                        COALESCE(pc.category_name, "") AS category_name
                   FROM pos_item pi
                   LEFT JOIN products pr ON pr.code = pi.code
                   LEFT JOIN product_cat pc ON pc.code = pi.code
                  WHERE pi.outlet_id = ?',
                [$outletId]
            );

            $index = [];
            foreach ($rows as $p) {
                $code = (string) $p['code'];
                if (isset($index[$code])) {
                    $catalog[$index[$code]]['qty'] += (float) $p['qty'];
                    continue;
                }
                $index[$code] = \count($catalog);
                $catalog[] = [
                    'code' => $code,
                    'name' => (string) $p['name'],
                    'category' => (string) $p['category_name'],
                    'price' => (float) $p['retail_price'],
                    'wholesale' => (float) $p['wholesale_price'],
                    'cost' => (float) $p['purchase_price'],
                    'qty' => (float) $p['qty'],
                ];
            }
        } catch (\Throwable) {
            $catalog = [];
        }

        $customers = [];
        try {
            $rows = $this->db()->fetchAllAssociative(
                'SELECT id, fullname, COALESCE(mobile, "") AS mobile, COALESCE(email, "") AS email
                   FROM customers ORDER BY id ASC'
            );
            foreach ($rows as $c) {
                $id = (int) $c['id'];
                $balance = $this->ledger->balance($id);
                $customers[] = [
                    'cust_id' => (string) $id,
                    'cust_name' => (string) $c['fullname'],
                    'cust_mobile' => (string) $c['mobile'],
                    'cust_balance' => $balance,
                    'cust_deposit' => $balance < 0 ? abs($balance) : 0.0,
                ];
            }
        } catch (\Throwable) {
            $customers = [];
        }

        $payments = [];
        try {
            $rows = $this->db()->fetchAllAssociative("SELECT id, name FROM payment_method WHERE status = '1' ORDER BY id ASC");
            foreach ($rows as $pm) {
                $payments[] = ['id' => (string) $pm['id'], 'name' => (string) $pm['name']];
            }
        } catch (\Throwable) {
            $payments = [];
        }

        $sets = [];
        if ($this->sets->enabled()) {
            foreach ($this->sets->forOutlet($outletId) as $set) {
                if ((int) ($set['status'] ?? 0) !== 1) {
                    continue;
                }
                $members = [];
                foreach (($set['members'] ?? []) as $m) {
                    $members[] = [
                        'pcode' => (string) $m['pcode'],
                        'name' => (string) $m['name'],
                        'price' => (float) $m['price'],
                        'wholesale_price' => (float) $m['wholesale_price'],
                        'qty' => (int) $m['required_qty'],
                        'in_stock' => (float) $m['in_stock'],
                    ];
                }
                $sets[] = [
                    'code' => (string) $set['code'],
                    'name' => (string) $set['name'],
                    'sellable' => (bool) $set['sellable'],
                    'reason' => (string) $set['reason'],
                    'sets_available' => (int) $set['sets_available'],
                    'retail_total' => (float) $set['retail_total'],
                    'wholesale_total' => (float) $set['wholesale_total'],
                    'members' => $members,
                ];
            }
        }

        $outlet = [];
        try {
            $row = $this->db()->fetchAssociative('SELECT name, address, contact_number, receipt_footer FROM outlets WHERE id = ? LIMIT 1', [$outletId]);
            if ($row !== false) {
                $outlet = [
                    'name' => (string) ($row['name'] ?? ''),
                    'address' => (string) ($row['address'] ?? ''),
                    'contact' => (string) ($row['contact_number'] ?? ''),
                    'receipt_footer' => (string) ($row['receipt_footer'] ?? ''),
                ];
            }
        } catch (\Throwable) {
            $outlet = [];
        }

        $cashier = '';
        try {
            $name = $this->db()->fetchOne('SELECT fullname FROM users WHERE id = ? LIMIT 1', [$userId]);
            $cashier = \is_string($name) ? $name : '';
        } catch (\Throwable) {
            $cashier = '';
        }

        return [
            'generated_at' => date('Y-m-d H:i:s'),
            'install_id' => $this->installId(),
            'outlet_id' => $outletId,
            'products' => $catalog,
            'sets' => $sets,
            'customers' => $customers,
            'payment_methods' => $payments,
            'default_customer_id' => (string) $this->setting->get('default_customer_id', ''),
            'tax' => (float) $this->setting->get('tax', 0),
            'currency' => $this->setting->currencySymbol(),
            'site_name' => (string) $this->setting->get('site_name', ''),
            'brand' => $this->brand,
            'date_format' => (string) $this->setting->get('datetime_format', 'Y-m-d'),
            'offline' => $this->settings($isLocalNetwork),
            'cashier' => ['user_id' => $userId, 'name' => $cashier],
            'outlet' => $outlet,
        ];
    }
}