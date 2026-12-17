<?php

declare(strict_types=1);

namespace App\Branch;

use App\Repository\ProductsRepository;
use App\Repository\SettingRepository;
use App\Tenancy\TenantContext;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/**
 * B3 — stock transfers between linked tenants (docs/online/BRANCH_NETWORK.md §8.2).
 *
 * A transfer is inventory plus a movement log — nothing else. It never writes
 * `orders`, `order_items`, `purchase_order*`, `supplier_ledger`,
 * `customer_ledger`, `order_payments` or any report table. Both tenants keep a
 * mirror row: the sender `direction='out'`, the receiver `direction='in'`, paired
 * by the unique `supply_ref`. Stock leaves on dispatch (sender) and enters only
 * when the receiver confirms; a shortage is recorded as `qty_received < qty_sent`
 * with no accounting entry.
 */
final class StockTransferRepository
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly BranchLinkRepository $links,
        private readonly ProductsRepository $products,
        private readonly SettingRepository $setting,
    ) {
    }

    private function db(): Connection
    {
        return $this->tenant->db();
    }

    /* -------------------------------------------------------------------- reads */

    /** @return list<array<string,mixed>> */
    public function all(): array
    {
        try {
            $rows = $this->db()->fetchAllAssociative(
                'SELECT t.*,
                        COALESCE(x.item_count, 0) AS item_count,
                        COALESCE(x.total_amount, 0) AS total_amount
                   FROM stock_transfers t
                   LEFT JOIN (
                        SELECT transfer_id, COUNT(*) AS item_count,
                               SUM(ROUND(qty_sent * unit_cost, 2)) AS total_amount
                          FROM stock_transfer_items
                      GROUP BY transfer_id
                   ) x ON x.transfer_id = t.id
               ORDER BY t.id DESC
                  LIMIT 500'
            );
        } catch (\Throwable) {
            return [];
        }

        return array_map(fn (array $row): array => $this->present($row), $rows);
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        try {
            $row = $this->db()->fetchAssociative('SELECT * FROM stock_transfers WHERE id = ? LIMIT 1', [$id]);
        } catch (\Throwable) {
            return null;
        }

        if ($row === false) {
            return null;
        }

        $row = $this->present($row);
        $row['items'] = $this->items($id);
        $row['total_amount'] = array_sum(array_column($row['items'], 'amount'));

        return $row;
    }

    /** @return list<array<string,mixed>> */
    public function items(int $transferId): array
    {
        try {
            $rows = $this->db()->fetchAllAssociative(
                'SELECT * FROM stock_transfer_items WHERE transfer_id = ? ORDER BY id ASC',
                [$transferId]
            );
        } catch (\Throwable) {
            return [];
        }

        return array_map(static function (array $row): array {
            $sent = (float) $row['qty_sent'];
            $received = (float) $row['qty_received'];
            $cost = (float) $row['unit_cost'];

            return [
                'id' => (int) $row['id'],
                'product_code' => (string) $row['product_code'],
                'product_name' => (string) $row['product_name'],
                'qty_sent' => $sent,
                'qty_received' => $received,
                'unit_cost' => $cost,
                'amount' => round($sent * $cost, 2),
                'shortage' => max(0.0, $sent - $received),
            ];
        }, $rows);
    }

    /** @return list<array{code:string,name:string,cost:float}> */
    public function products(): array
    {
        try {
            $rows = $this->db()->fetchAllAssociative(
                'SELECT code, name, purchase_price FROM products ORDER BY name ASC LIMIT 2000'
            );
        } catch (\Throwable) {
            return [];
        }

        return array_map(static fn (array $row): array => [
            'code' => (string) $row['code'],
            'name' => (string) $row['name'],
            'cost' => (float) $row['purchase_price'],
        ], $rows);
    }

    /** @return list<array{id:int,name:string}> */
    public function outlets(): array
    {
        try {
            $rows = $this->db()->fetchAllAssociative("SELECT id, name FROM outlets WHERE status = 1 ORDER BY name ASC");
        } catch (\Throwable) {
            return [];
        }

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
        ], $rows);
    }

    /**
     * Transfers are only between a head office and its branches
     * (grade='group'). A free supply link between two independent businesses
     * uses POS supply, not internal transfers.
     *
     * @return list<array<string,mixed>> active branch links
     */
    public function partners(): array
    {
        $out = [];

        foreach ($this->links->activeDocumentLinks() as $link) {
            if ($link['grade'] !== 'group') {
                continue;
            }

            $out[] = [
                'id' => $link['link_id'],
                'key' => $link['peer_key'],
                'name' => $link['peer_name'],
                'grade' => $link['grade'],
            ];
        }

        return $out;
    }

    /* ------------------------------------------------------------------- writes */

    /**
     * Build a draft transfer from this tenant to a linked partner.
     *
     * @param  array<string,mixed> $input link_id, outlet_id, note, lines[]
     * @return array{id:int,ref:string}
     */
    public function create(array $input, int $userId): array
    {
        $linkId = (int) ($input['link_id'] ?? 0);
        $link = null;

        foreach ($this->links->activeDocumentLinks() as $candidate) {
            if ($candidate['link_id'] === $linkId) {
                $link = $candidate;
                break;
            }
        }

        if ($link === null) {
            throw new \InvalidArgumentException('Choose an active linked business.');
        }

        $outletId = $this->validOutlet((int) ($input['outlet_id'] ?? 0));
        $lines = $this->normaliseLines($input['lines'] ?? []);

        if ($lines === []) {
            throw new \InvalidArgumentException('Add at least one product.');
        }

        $note = trim((string) ($input['note'] ?? ''));
        $now = date('Y-m-d H:i:s');
        $key = strtoupper(preg_replace('/[^a-z0-9]/i', '', $this->tenant->key()) ?? '');
        $key = substr($key !== '' ? $key : 'TRF', 0, 10);

        $db = $this->db();
        $db->beginTransaction();

        try {
            $db->insert('stock_transfers', [
                'transfer_no' => 'PENDING-' . bin2hex(random_bytes(4)),
                'direction' => 'out',
                'counter_tenant' => $link['peer_key'],
                'counter_name' => $link['peer_name'],
                'link_id' => $link['link_id'],
                'outlet_id' => $outletId,
                'status' => 'draft',
                'note' => $note !== '' ? mb_substr($note, 0, 255) : null,
                'supply_ref' => null,
                'created_user_id' => $userId,
                'created_datetime' => $now,
                'dispatched_datetime' => null,
                'received_datetime' => null,
                'received_user_id' => null,
                'updated_datetime' => $now,
            ]);

            $id = (int) $db->lastInsertId();
            $ref = 'TRF-' . $key . '-' . str_pad((string) $id, 4, '0', STR_PAD_LEFT);

            $db->update('stock_transfers', [
                'transfer_no' => $ref,
                'supply_ref' => $ref,
            ], ['id' => $id]);

            foreach ($lines as $line) {
                $db->insert('stock_transfer_items', [
                    'transfer_id' => $id,
                    'product_code' => $line['product_code'],
                    'product_name' => $line['product_name'],
                    'qty_sent' => $line['qty_sent'],
                    'qty_received' => 0,
                    'unit_cost' => $line['unit_cost'],
                ]);
            }

            $db->commit();
        } catch (\Throwable $e) {
            if ($db->isTransactionActive()) {
                $db->rollBack();
            }

            throw $e;
        }

        return ['id' => $id, 'ref' => $ref];
    }

    /**
     * Dispatch a draft: remove the stock from the sender's outlet and write the
     * movement log. Refuses a shortfall instead of letting the shelf go negative
     * (there is no oversell switch for transfers).
     *
     * @return array{id:int,ref:string,status:string}
     */
    public function dispatch(int $id, int $userId): array
    {
        $transfer = $this->find($id);

        if ($transfer === null) {
            throw new \InvalidArgumentException('That transfer no longer exists.');
        }

        if ($transfer['direction'] !== 'out') {
            throw new \InvalidArgumentException('Only an outgoing transfer can be dispatched.');
        }

        if ($transfer['status'] !== 'draft') {
            throw new \InvalidArgumentException('This transfer has already been dispatched or cancelled.');
        }

        $outletId = $this->validOutlet((int) $transfer['outlet_id']);
        $items = $transfer['items'];

        if ($items === []) {
            throw new \InvalidArgumentException('Add at least one product.');
        }

        foreach ($items as $item) {
            $have = $this->stockAt((string) $item['product_code'], $outletId);

            if ($have + 0.0001 < (float) $item['qty_sent']) {
                throw new \InvalidArgumentException(sprintf(
                    'Not enough stock for %s (have %s).',
                    (string) $item['product_name'],
                    rtrim(rtrim(number_format($have, 3, '.', ''), '0'), '.')
                ));
            }
        }

        $now = date('Y-m-d H:i:s');
        $db = $this->db();
        $db->beginTransaction();

        try {
            foreach ($items as $item) {
                $qty = (float) $item['qty_sent'];
                $this->takeStock((string) $item['product_code'], $outletId, $qty);
                $this->logMovement(
                    'out',
                    (string) $transfer['supply_ref'],
                    (string) $item['product_code'],
                    (string) $item['product_name'],
                    $qty,
                    $outletId,
                    (float) $item['unit_cost'],
                    (string) $transfer['counter_tenant'],
                    '',
                    $userId,
                    $now
                );
                $this->updateDailyCount((string) $item['product_code'], $outletId, $now);
            }

            $db->executeStatement(
                "UPDATE stock_transfers
                    SET status = 'dispatched',
                        dispatched_datetime = ?,
                        updated_datetime = GREATEST(?, DATE_ADD(updated_datetime, INTERVAL 1 SECOND))
                  WHERE id = ?",
                [$now, $now, $id]
            );

            $db->commit();
        } catch (\Throwable $e) {
            if ($db->isTransactionActive()) {
                $db->rollBack();
            }

            throw $e;
        }

        return ['id' => $id, 'ref' => (string) $transfer['supply_ref'], 'status' => 'dispatched'];
    }

    /**
     * Receiver confirms what arrived. Stock enters the chosen outlet; a shortage
     * is recorded on the line and nothing else.
     *
     * @param  array<string,mixed> $input outlet_id, items (item id => qty received)
     * @return array{id:int,status:string,received:int}
     */
    public function receive(int $id, int $userId, array $input): array
    {
        $transfer = $this->find($id);

        if ($transfer === null) {
            throw new \InvalidArgumentException('That transfer no longer exists.');
        }

        if ($transfer['direction'] !== 'in') {
            throw new \InvalidArgumentException('Only an incoming transfer can be confirmed.');
        }

        if ($transfer['status'] !== 'dispatched') {
            throw new \InvalidArgumentException('This transfer is no longer waiting for receipt.');
        }

        $outletId = $this->validOutlet((int) ($input['outlet_id'] ?? 0));
        $receivedInput = $this->receivedMap($input['items'] ?? []);
        $now = date('Y-m-d H:i:s');

        $planned = [];

        foreach ($transfer['items'] as $item) {
            $itemId = (int) $item['id'];
            $sent = (float) $item['qty_sent'];
            $qty = \array_key_exists($itemId, $receivedInput)
                ? (float) $receivedInput[$itemId]
                : $sent;

            if ($qty < 0) {
                throw new \InvalidArgumentException('Received quantity cannot be negative.');
            }

            if ($qty > $sent + 0.0001) {
                throw new \InvalidArgumentException('Received quantity cannot be more than sent.');
            }

            $planned[] = ['item' => $item, 'qty' => $qty];
        }

        $db = $this->db();
        $db->beginTransaction();

        try {
            foreach ($planned as $entry) {
                $item = $entry['item'];
                $qty = (float) $entry['qty'];
                $code = (string) $item['product_code'];

                $db->update('stock_transfer_items', ['qty_received' => $qty], ['id' => (int) $item['id']]);

                if ($qty > 0) {
                    $this->products->addStock($code, $outletId, $qty);
                    $this->logMovement(
                        'in',
                        (string) $transfer['supply_ref'],
                        $code,
                        (string) $item['product_name'],
                        $qty,
                        $outletId,
                        (float) $item['unit_cost'],
                        (string) $transfer['counter_tenant'],
                        '',
                        $userId,
                        $now
                    );
                    $this->updateDailyCount($code, $outletId, $now);
                }
            }

            $db->executeStatement(
                "UPDATE stock_transfers
                    SET status = 'received',
                        outlet_id = ?,
                        received_datetime = ?,
                        received_user_id = ?,
                        updated_datetime = GREATEST(?, DATE_ADD(updated_datetime, INTERVAL 1 SECOND))
                  WHERE id = ?",
                [$outletId, $now, $userId, $now, $id]
            );

            $db->commit();
        } catch (\Throwable $e) {
            if ($db->isTransactionActive()) {
                $db->rollBack();
            }

            throw $e;
        }

        return ['id' => $id, 'status' => 'received', 'received' => \count($planned)];
    }

    /**
     * Cancel a transfer that has not been received. A dispatched transfer puts
     * its stock back in the sender's outlet; a draft changes nothing.
     *
     * @return array{id:int,status:string}
     */
    public function cancel(int $id, int $userId): array
    {
        $transfer = $this->find($id);

        if ($transfer === null) {
            throw new \InvalidArgumentException('That transfer no longer exists.');
        }

        if ($transfer['direction'] !== 'out') {
            throw new \InvalidArgumentException('This transfer cannot be cancelled.');
        }

        if (!\in_array($transfer['status'], ['draft', 'dispatched'], true)) {
            throw new \InvalidArgumentException('This transfer cannot be cancelled.');
        }

        $now = date('Y-m-d H:i:s');
        $db = $this->db();
        $db->beginTransaction();

        try {
            if ($transfer['status'] === 'dispatched') {
                $outletId = $this->validOutlet((int) $transfer['outlet_id']);

                foreach ($transfer['items'] as $item) {
                    $qty = (float) $item['qty_sent'];
                    $this->products->addStock((string) $item['product_code'], $outletId, $qty);
                    $this->logMovement(
                        'in',
                        (string) $transfer['supply_ref'],
                        (string) $item['product_code'],
                        (string) $item['product_name'],
                        $qty,
                        $outletId,
                        (float) $item['unit_cost'],
                        (string) $transfer['counter_tenant'],
                        'Transfer cancelled',
                        $userId,
                        $now
                    );
                    $this->updateDailyCount((string) $item['product_code'], $outletId, $now);
                }
            }

            $db->executeStatement(
                "UPDATE stock_transfers
                    SET status = 'cancelled',
                        updated_datetime = GREATEST(?, DATE_ADD(updated_datetime, INTERVAL 1 SECOND))
                  WHERE id = ?",
                [$now, $id]
            );

            $db->commit();
        } catch (\Throwable $e) {
            if ($db->isTransactionActive()) {
                $db->rollBack();
            }

            throw $e;
        }

        return ['id' => $id, 'status' => 'cancelled'];
    }

    /**
     * Receiver side of `branch:pull`: mirror an outbound document into this
     * tenant. `supply_ref` is unique, so a repeated pull is harmless.
     *
     * @param  array<string,mixed> $doc
     * @return string created|exists|cancelled
     */
    public function mirrorFromDocument(array $doc, int $linkId, string $myKey): string
    {
        $normalised = BranchDocument::normaliseTransfer($doc, $myKey);
        $ref = $normalised['ref'];
        $fromKey = $normalised['from_key'];
        $cancelled = $normalised['status'] === 'cancelled';

        try {
            $existing = $this->db()->fetchAssociative(
                'SELECT id, status, direction FROM stock_transfers WHERE supply_ref = ? LIMIT 1',
                [$ref]
            );
        } catch (\Throwable) {
            throw new \RuntimeException('The transfer tables are not installed yet.');
        }

        if (\is_array($existing)) {
            if ($cancelled && (string) $existing['direction'] === 'in' && (string) $existing['status'] === 'dispatched') {
                $this->db()->executeStatement(
                    "UPDATE stock_transfers
                        SET status = 'cancelled',
                            updated_datetime = GREATEST(?, DATE_ADD(updated_datetime, INTERVAL 1 SECOND))
                      WHERE id = ?",
                    [date('Y-m-d H:i:s'), (int) $existing['id']]
                );

                return 'cancelled';
            }

            return 'exists';
        }

        $issued = $normalised['issued_at'];
        $issuedTs = strtotime($issued);

        if ($issuedTs === false) {
            $issuedTs = time();
        }

        $issuedAt = date('Y-m-d H:i:s', $issuedTs);
        $now = date('Y-m-d H:i:s');
        $fromName = $normalised['from_name'];

        $db = $this->db();
        $db->beginTransaction();

        try {
            $db->insert('stock_transfers', [
                'transfer_no' => $ref,
                'direction' => 'in',
                'counter_tenant' => $fromKey,
                'counter_name' => mb_substr($fromName, 0, 190),
                'link_id' => $linkId,
                'outlet_id' => 0,
                'status' => $cancelled ? 'cancelled' : 'dispatched',
                'note' => null,
                'supply_ref' => $ref,
                'created_user_id' => 0,
                'created_datetime' => $issuedAt,
                'dispatched_datetime' => $issuedAt,
                'received_datetime' => null,
                'received_user_id' => null,
                'updated_datetime' => $now,
            ]);

            $id = (int) $db->lastInsertId();

            foreach ($normalised['lines'] as $line) {
                $db->insert('stock_transfer_items', [
                    'transfer_id' => $id,
                    'product_code' => $line['product_code'],
                    'product_name' => $line['product_name'],
                    'qty_sent' => $line['qty_sent'],
                    'qty_received' => 0,
                    'unit_cost' => $line['unit_cost'],
                ]);
            }

            $db->commit();
        } catch (UniqueConstraintViolationException) {
            if ($db->isTransactionActive()) {
                $db->rollBack();
            }

            return 'exists';
        } catch (\Throwable $e) {
            if ($db->isTransactionActive()) {
                $db->rollBack();
            }

            throw $e;
        }

        return 'created';
    }

    /* ----------------------------------------------------------- branch documents */

    /**
     * Sender side of `GET /api/branch/v1/documents`.
     *
     * @return array{documents:list<array<string,mixed>>,next_since:string}
     */
    public function outboundDocuments(string $callerKey, string $since, int $limit): array
    {
        $limit = max(1, min(200, $limit));
        [$cursorTime, $cursorId] = $this->parseCursor($since);

        $sql = "SELECT * FROM stock_transfers WHERE direction = 'out' AND counter_tenant = ?";
        $params = [$callerKey];

        if ($cursorTime !== null) {
            $sql .= ' AND (updated_datetime > ? OR (updated_datetime = ? AND id > ?))';
            array_push($params, $cursorTime, $cursorTime, $cursorId);
        }

        $sql .= ' ORDER BY updated_datetime ASC, id ASC LIMIT ' . $limit;

        try {
            $rows = $this->db()->fetchAllAssociative($sql, $params);
        } catch (\Throwable) {
            return ['documents' => [], 'next_since' => $since];
        }

        $documents = [];

        foreach ($rows as $row) {
            $documents[] = $this->documentForRow($row);
        }

        $next = $rows !== [] ? $this->cursorOf($rows[\count($rows) - 1]) : ($since !== '' ? $since : '');

        return ['documents' => $documents, 'next_since' => $next];
    }

    /**
     * Receiver side of `GET /api/branch/v1/documents/{ref}/status`.
     *
     * @return array{ref:string,status:string,at:?string}|null
     */
    public function statusForDocument(string $ref, string $callerKey): ?array
    {
        try {
            $row = $this->db()->fetchAssociative(
                "SELECT supply_ref, status, received_datetime, dispatched_datetime, updated_datetime
                   FROM stock_transfers
                  WHERE supply_ref = ? AND direction = 'in' AND counter_tenant = ?
                  LIMIT 1",
                [$ref, $callerKey]
            );
        } catch (\Throwable) {
            return null;
        }

        if ($row === false) {
            return null;
        }

        $at = $row['received_datetime'] !== null && $row['received_datetime'] !== ''
            ? (string) $row['received_datetime']
            : ($row['dispatched_datetime'] !== null && $row['dispatched_datetime'] !== ''
                ? (string) $row['dispatched_datetime']
                : (string) $row['updated_datetime']);

        return [
            'ref' => (string) $row['supply_ref'],
            'status' => (string) $row['status'],
            'at' => $at !== '' ? $at : null,
        ];
    }

    /** @return list<array{ref:string,id:int}> outbound transfers still waiting for the peer */
    public function pendingOutbound(string $peerKey): array
    {
        try {
            $rows = $this->db()->fetchAllAssociative(
                "SELECT id, supply_ref FROM stock_transfers
                  WHERE direction = 'out' AND status = 'dispatched' AND counter_tenant = ?
               ORDER BY id ASC",
                [$peerKey]
            );
        } catch (\Throwable) {
            return [];
        }

        $out = [];

        foreach ($rows as $row) {
            $ref = trim((string) ($row['supply_ref'] ?? ''));

            if ($ref !== '') {
                $out[] = ['ref' => $ref, 'id' => (int) $row['id']];
            }
        }

        return $out;
    }

    public function markReceived(string $ref, ?string $at = null): void
    {
        $when = $at !== null && $at !== '' && strtotime($at) !== false
            ? date('Y-m-d H:i:s', (int) strtotime($at))
            : date('Y-m-d H:i:s');

        try {
            $this->db()->executeStatement(
                "UPDATE stock_transfers
                    SET status = 'received',
                        received_datetime = COALESCE(received_datetime, ?),
                        updated_datetime = GREATEST(?, DATE_ADD(updated_datetime, INTERVAL 1 SECOND))
                  WHERE supply_ref = ? AND direction = 'out' AND status = 'dispatched'",
                [$when, $when, $ref]
            );
        } catch (\Throwable) {
            // A poll is advisory; the next tick tries again.
        }
    }

    /* -------------------------------------------------------------- sync state */

    public function cursorFor(int $linkId): string
    {
        try {
            $value = $this->db()->fetchOne(
                'SELECT last_pull_cursor FROM tenant_sync_state WHERE link_id = ? LIMIT 1',
                [$linkId]
            );
        } catch (\Throwable) {
            return '';
        }

        return $value === false || $value === null ? '' : (string) $value;
    }

    public function saveCursor(int $linkId, string $peerKey, string $cursor): void
    {
        $now = date('Y-m-d H:i:s');

        try {
            $existing = $this->db()->fetchOne('SELECT id FROM tenant_sync_state WHERE link_id = ? LIMIT 1', [$linkId]);

            if ($existing !== false) {
                $this->db()->update(
                    'tenant_sync_state',
                    [
                        'peer_tenant' => $peerKey,
                        'last_pull_cursor' => $cursor,
                        'last_pull_at' => $now,
                        'last_error' => null,
                        'updated_datetime' => $now,
                    ],
                    ['id' => (int) $existing]
                );

                return;
            }

            $this->db()->insert('tenant_sync_state', [
                'link_id' => $linkId,
                'peer_tenant' => $peerKey,
                'last_pull_cursor' => $cursor,
                'last_pull_at' => $now,
                'last_status_at' => null,
                'last_error' => null,
                'updated_datetime' => $now,
            ]);
        } catch (\Throwable) {
            // Sync state is a convenience; documents remain idempotent.
        }
    }

    public function saveSyncError(int $linkId, string $peerKey, string $error): void
    {
        $now = date('Y-m-d H:i:s');
        $error = mb_substr($error, 0, 255);

        try {
            $existing = $this->db()->fetchOne('SELECT id FROM tenant_sync_state WHERE link_id = ? LIMIT 1', [$linkId]);

            if ($existing !== false) {
                $this->db()->update(
                    'tenant_sync_state',
                    ['peer_tenant' => $peerKey, 'last_error' => $error, 'updated_datetime' => $now],
                    ['id' => (int) $existing]
                );

                return;
            }

            $this->db()->insert('tenant_sync_state', [
                'link_id' => $linkId,
                'peer_tenant' => $peerKey,
                'last_pull_cursor' => null,
                'last_pull_at' => null,
                'last_status_at' => null,
                'last_error' => $error,
                'updated_datetime' => $now,
            ]);
        } catch (\Throwable) {
            // Never let a status note hide the real result.
        }
    }

    public function touchStatusPoll(int $linkId, string $peerKey, ?string $error = null): void
    {
        $now = date('Y-m-d H:i:s');

        try {
            $existing = $this->db()->fetchOne('SELECT id FROM tenant_sync_state WHERE link_id = ? LIMIT 1', [$linkId]);

            if ($existing !== false) {
                $this->db()->update(
                    'tenant_sync_state',
                    [
                        'peer_tenant' => $peerKey,
                        'last_status_at' => $now,
                        'last_error' => $error !== null ? mb_substr($error, 0, 255) : null,
                        'updated_datetime' => $now,
                    ],
                    ['id' => (int) $existing]
                );

                return;
            }

            $this->db()->insert('tenant_sync_state', [
                'link_id' => $linkId,
                'peer_tenant' => $peerKey,
                'last_pull_cursor' => null,
                'last_pull_at' => null,
                'last_status_at' => $now,
                'last_error' => $error !== null ? mb_substr($error, 0, 255) : null,
                'updated_datetime' => $now,
            ]);
        } catch (\Throwable) {
            // Advisory metadata only.
        }
    }

    /* --------------------------------------------------------------- internals */

    /** @param array<string,mixed> $row */
    private function present(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'transfer_no' => (string) $row['transfer_no'],
            'direction' => (string) $row['direction'],
            'counter_tenant' => (string) $row['counter_tenant'],
            'counter_name' => (string) $row['counter_name'],
            'link_id' => $row['link_id'] !== null ? (int) $row['link_id'] : null,
            'outlet_id' => (int) $row['outlet_id'],
            'status' => (string) $row['status'],
            'note' => (string) ($row['note'] ?? ''),
            'supply_ref' => (string) ($row['supply_ref'] ?? ''),
            'created_user_id' => (int) $row['created_user_id'],
            'created_datetime' => (string) $row['created_datetime'],
            'dispatched_datetime' => $row['dispatched_datetime'] !== null ? (string) $row['dispatched_datetime'] : null,
            'received_datetime' => $row['received_datetime'] !== null ? (string) $row['received_datetime'] : null,
            'received_user_id' => $row['received_user_id'] !== null ? (int) $row['received_user_id'] : null,
            'updated_datetime' => (string) $row['updated_datetime'],
            'item_count' => isset($row['item_count']) ? (int) $row['item_count'] : null,
            'total_amount' => isset($row['total_amount']) ? (float) $row['total_amount'] : null,
        ];
    }

    private function validOutlet(int $outletId): int
    {
        if ($outletId <= 0) {
            throw new \InvalidArgumentException('Choose an outlet for this transfer.');
        }

        try {
            $exists = $this->db()->fetchOne('SELECT id FROM outlets WHERE id = ? LIMIT 1', [$outletId]);
        } catch (\Throwable) {
            $exists = false;
        }

        if ($exists === false) {
            throw new \InvalidArgumentException('Choose an outlet for this transfer.');
        }

        return $outletId;
    }

    /**
     * @param  mixed $raw
     * @return list<array{product_code:string,product_name:string,qty_sent:float,unit_cost:float}>
     */
    private function normaliseLines(mixed $raw): array
    {
        if (!\is_array($raw)) {
            return [];
        }

        $out = [];

        foreach ($raw as $line) {
            if (!\is_array($line)) {
                continue;
            }

            $code = trim((string) ($line['product_code'] ?? $line['code'] ?? ''));

            if ($code === '') {
                continue;
            }

            $qty = (float) ($line['qty_sent'] ?? $line['qty'] ?? 0);

            if ($qty <= 0) {
                throw new \InvalidArgumentException('Quantity must be greater than zero.');
            }

            try {
                $product = $this->db()->fetchAssociative(
                    'SELECT code, name, purchase_price FROM products WHERE code = ? LIMIT 1',
                    [$code]
                );
            } catch (\Throwable) {
                $product = false;
            }

            if ($product === false) {
                throw new \InvalidArgumentException('That product no longer exists: ' . $code . '.');
            }

            $costRaw = $line['unit_cost'] ?? null;
            $cost = ($costRaw === null || $costRaw === '')
                ? (float) $product['purchase_price']
                : (float) $costRaw;

            if ($cost < 0) {
                throw new \InvalidArgumentException('Unit cost cannot be negative.');
            }

            $out[] = [
                'product_code' => (string) $product['code'],
                'product_name' => (string) $product['name'],
                'qty_sent' => round($qty, 3),
                'unit_cost' => round($cost, 2),
            ];
        }

        return $out;
    }

    /** @return array<int,float> item id => qty received */
    private function receivedMap(mixed $raw): array
    {
        if (!\is_array($raw)) {
            return [];
        }

        $out = [];

        foreach ($raw as $key => $value) {
            if (\is_array($value)) {
                $id = (int) ($value['id'] ?? $key);

                if (isset($value['qty_received']) && is_numeric($value['qty_received'])) {
                    $out[$id] = (float) $value['qty_received'];
                }

                continue;
            }

            if (is_numeric($value)) {
                $out[(int) $key] = (float) $value;
            }
        }

        return $out;
    }

    private function stockAt(string $code, int $outletId): float
    {
        try {
            return (float) $this->db()->fetchOne(
                'SELECT COALESCE(SUM(qty), 0) FROM inventory WHERE product_code = ? AND outlet_id = ?',
                [$code, $outletId]
            );
        } catch (\Throwable) {
            return 0.0;
        }
    }

    private function takeStock(string $code, int $outletId, float $qty): void
    {
        $remaining = $qty;

        if ($remaining <= 0) {
            return;
        }

        $rows = $this->db()->fetchAllAssociative(
            'SELECT id, qty FROM inventory WHERE product_code = ? AND outlet_id = ? ORDER BY id ASC',
            [$code, $outletId]
        );

        foreach ($rows as $row) {
            if ($remaining <= 0) {
                break;
            }

            $have = (float) $row['qty'];

            if ($have <= 0) {
                continue;
            }

            $take = min($have, $remaining);
            $this->db()->update('inventory', ['qty' => $have - $take], ['id' => (int) $row['id']]);
            $remaining -= $take;
        }

        if ($remaining > 0 && $rows !== []) {
            $this->db()->executeStatement(
                'UPDATE inventory SET qty = qty - ? WHERE id = ?',
                [$remaining, (int) $rows[0]['id']]
            );
        }
    }

    private function updateDailyCount(string $code, int $outletId, string $now): void
    {
        try {
            $qty = (float) $this->db()->fetchOne(
                'SELECT COALESCE(SUM(qty), 0) FROM inventory WHERE product_code = ? AND outlet_id = ?',
                [$code, $outletId]
            );

            $existing = $this->db()->fetchAssociative(
                'SELECT id FROM daily_inventory WHERE product_id = ? AND count_date = ? LIMIT 1',
                [$code, $now]
            );

            if (\is_array($existing)) {
                $this->db()->update('daily_inventory', ['quantity' => $qty], ['id' => (int) $existing['id']]);

                return;
            }

            $this->db()->insert('daily_inventory', [
                'product_id' => $code,
                'count_date' => $now,
                'quantity' => $qty,
            ]);
        } catch (\Throwable) {
            // The daily sheet is a convenience; it must never fail a transfer.
        }
    }

    private function logMovement(
        string $direction,
        string $ref,
        string $code,
        string $name,
        float $qty,
        int $outletId,
        float $unitCost,
        string $counterTenant,
        string $note,
        int $userId,
        string $now
    ): void {
        try {
            $this->db()->insert('inventory_movement', [
                'source' => 'transfer',
                'direction' => $direction,
                'ref' => $ref,
                'product_code' => $code,
                'product_name' => $name,
                'qty' => $qty,
                'outlet_id' => $outletId,
                'unit_cost' => $unitCost,
                'counter_tenant' => $counterTenant !== '' ? $counterTenant : null,
                'note' => $note !== '' ? mb_substr($note, 0, 255) : null,
                'created_user_id' => $userId,
                'created_datetime' => $now,
            ]);
        } catch (\Throwable) {
            // The stock change and the transfer row are the authority.
        }
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function documentForRow(array $row): array
    {
        $items = $this->items((int) $row['id']);
        $total = 0.0;
        $lines = [];

        foreach ($items as $item) {
            $amount = round((float) $item['qty_sent'] * (float) $item['unit_cost'], 2);
            $total += $amount;

            $lines[] = [
                'product_code' => (string) $item['product_code'],
                'product_name' => (string) $item['product_name'],
                'qty_sent' => (float) $item['qty_sent'],
                'unit_cost' => self::money((float) $item['unit_cost']),
                'amount' => self::money($amount),
            ];
        }

        $when = $row['dispatched_datetime'] ?? $row['created_datetime'] ?? date('Y-m-d H:i:s');

        return [
            'contract' => 1,
            'ref' => (string) $row['supply_ref'],
            'kind' => 'transfer',
            'status' => (string) $row['status'],
            'from' => [
                'key' => $this->tenant->key(),
                'name' => $this->tenant->tenant()->name,
            ],
            'to' => ['key' => (string) $row['counter_tenant']],
            'issued_at' => $this->isoDate((string) $when),
            'currency' => (string) $this->setting->get('currency', ''),
            'lines' => $lines,
            'totals' => ['amount' => self::money($total)],
            'note' => (string) ($row['note'] ?? ''),
        ];
    }

    private function isoDate(string $datetime): string
    {
        $tz = (string) $this->setting->get('timezone', 'UTC') ?: 'UTC';

        try {
            return (new \DateTimeImmutable($datetime, new \DateTimeZone($tz)))->format('c');
        } catch (\Throwable) {
            return date('c', strtotime($datetime) ?: time());
        }
    }

    /** @return array{0:?string,1:int} */
    private function parseCursor(string $since): array
    {
        $since = trim($since);

        if ($since === '') {
            return [null, 0];
        }

        $parts = explode('|', $since, 2);

        if (\count($parts) === 2
            && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $parts[0]) === 1
            && ctype_digit($parts[1])) {
            return [$parts[0], (int) $parts[1]];
        }

        return [null, 0];
    }

    /** @param array<string,mixed> $row */
    private function cursorOf(array $row): string
    {
        return (string) $row['updated_datetime'] . '|' . (int) $row['id'];
    }

    private static function money(float $value): string
    {
        return number_format($value, 2, '.', '');
    }
}
