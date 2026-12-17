<?php

declare(strict_types=1);

namespace App\Branch;

use App\Repository\SettingRepository;
use App\Tenancy\TenantContext;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/**
 * B4 — supply: a real sale at the supplier that lands in the buyer's PO.
 *
 * The supplier rings the sale from the normal POS with the linked buyer
 * selected as the customer. This class queues one supply document in
 * `supply_outbox`. The buyer pulls it with `branch:pull`, which creates a
 * purchase order with a unique `supply_ref`; receiving that PO runs the normal
 * purchase-order receive (stock in + supplier ledger payable).
 *
 * A supply never writes a transfer, and a transfer never writes a supply.
 */
final class SupplyRepository
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly BranchLinkRepository $links,
        private readonly LinkedPartyRepository $parties,
        private readonly SettingRepository $setting,
    ) {
    }

    private function db(): Connection
    {
        return $this->tenant->db();
    }

    /* -------------------------------------------------------------------- queue */

    /**
     * Called after a POS sale is stored. If the customer is a linked business,
     * queue the supply document for the buyer to pull.
     *
     * @return string|null the document ref, or null when this was a normal sale
     */
    public function queueSale(int $orderId, int $outletId, int $userId): ?string
    {
        try {
            $row = $this->db()->fetchAssociative(
                'SELECT o.id, o.subtotal, o.tax, o.grandtotal, o.ordered_datetime,
                        c.kind, c.linked_link_id, c.linked_tenant, c.fullname AS customer_name
                   FROM orders o
                   INNER JOIN customers c ON c.id = o.customer_id
                  WHERE o.id = ? LIMIT 1',
                [$orderId]
            );
        } catch (\Throwable) {
            return null;
        }

        if ($row === false || (string) ($row['kind'] ?? '') !== 'linked_tenant') {
            return null;
        }

        $linkId = (int) ($row['linked_link_id'] ?? 0);
        $buyerKey = (string) ($row['linked_tenant'] ?? '');
        $link = $this->activeLink($linkId);

        if ($link === null || $buyerKey === '' || $link['peer_key'] !== $buyerKey) {
            return null;
        }

        $ref = 'SUP-' . strtoupper(substr(preg_replace('/[^a-z0-9]/i', '', $this->tenant->key()) ?? 'S', 0, 10))
            . '-' . $orderId;

        try {
            $existing = $this->db()->fetchOne('SELECT ref FROM supply_outbox WHERE ref = ? LIMIT 1', [$ref]);

            if ($existing !== false && $existing !== null) {
                return (string) $existing;
            }
        } catch (\Throwable) {
            return null;
        }

        $items = $this->db()->fetchAllAssociative(
            'SELECT product_code, product_name, qty, price, cost
               FROM order_items WHERE order_id = ? ORDER BY id ASC',
            [$orderId]
        );

        $lines = [];

        foreach ($items as $item) {
            $qty = (float) $item['qty'];
            $price = (float) $item['price'];
            $cost = (float) $item['cost'];

            $lines[] = [
                'supplier_code' => (string) $item['product_code'],
                'name' => (string) $item['product_name'],
                'qty' => $qty,
                'unit_price' => self::money($price),
                'unit_cost' => self::money($cost),
                'amount' => self::money($qty * $price),
            ];
        }

        $payload = [
            'contract' => 1,
            'ref' => $ref,
            'kind' => 'supply',
            'status' => 'pending',
            'from' => ['key' => $this->tenant->key(), 'name' => $this->tenant->tenant()->name],
            'to' => ['key' => $buyerKey],
            'issued_at' => $this->isoDate((string) $row['ordered_datetime']),
            'currency' => (string) $this->setting->get('currency', ''),
            'lines' => $lines,
            'totals' => [
                'subtotal' => self::money((float) $row['subtotal']),
                'tax' => self::money((float) $row['tax']),
                'grand_total' => self::money((float) $row['grandtotal']),
            ],
            'payment' => ['status' => 'pending', 'settle' => 'buyer_choice'],
            'order_id' => $orderId,
        ];

        $now = date('Y-m-d H:i:s');

        try {
            $this->db()->insert('supply_outbox', [
                'link_id' => $linkId,
                'supplier_tenant' => $this->tenant->key(),
                'buyer_tenant' => $buyerKey,
                'order_id' => $orderId,
                'ref' => $ref,
                'kind' => 'supply',
                'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'status' => 'pending',
                'created_datetime' => $now,
                'updated_datetime' => $now,
                'delivered_datetime' => null,
            ]);
        } catch (UniqueConstraintViolationException) {
            return $ref;
        } catch (\Throwable) {
            return null;
        }

        return $ref;
    }

    /* ----------------------------------------------------------- supplier API */

    /**
     * @return array{documents:list<array<string,mixed>>,next_since:string}
     */
    public function outboundDocuments(string $callerKey, string $since, int $limit): array
    {
        $limit = max(1, min(200, $limit));
        [$cursorTime, $cursorId] = $this->parseCursor($since);

        $sql = "SELECT * FROM supply_outbox WHERE buyer_tenant = ? AND kind = 'supply'";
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
            $decoded = json_decode((string) $row['payload'], true);

            if (\is_array($decoded)) {
                $documents[] = $decoded;
            }
        }

        $next = $rows !== [] ? (string) $rows[\count($rows) - 1]['updated_datetime'] . '|' . (int) $rows[\count($rows) - 1]['id'] : $since;

        return ['documents' => $documents, 'next_since' => $next];
    }

    /* ------------------------------------------------------------ receiver */

    /**
     * Buyer side of `branch:pull`: create the purchase order once per
     * `supply_ref`.
     *
     * @param array<string,mixed> $doc
     */
    public function mirrorFromDocument(array $doc, int $linkId, string $myKey): string
    {
        $ref = trim((string) ($doc['ref'] ?? ''));
        $kind = (string) ($doc['kind'] ?? '');
        $from = \is_array($doc['from'] ?? null) ? $doc['from'] : [];
        $to = \is_array($doc['to'] ?? null) ? $doc['to'] : [];
        $fromKey = trim((string) ($from['key'] ?? ''));
        $fromName = trim((string) ($from['name'] ?? '')) ?: $fromKey;
        $toKey = trim((string) ($to['key'] ?? ''));

        if ($ref === '' || $kind !== 'supply') {
            throw new \InvalidArgumentException('The document is not a supply.');
        }

        if ($toKey !== $myKey) {
            throw new \InvalidArgumentException('The document is addressed to another business.');
        }

        if ($fromKey === '') {
            throw new \InvalidArgumentException('The document has no sender.');
        }

        try {
            if ($this->db()->fetchOne('SELECT id FROM purchase_order WHERE supply_ref = ? LIMIT 1', [$ref]) !== false) {
                return 'exists';
            }
        } catch (\Throwable) {
            // Older PO schema — fall through; the unique index will catch duplicates.
        }

        $supplierId = $this->parties->ensureSupplierForLink($linkId, $fromKey, $fromName);

        if ($supplierId === null) {
            throw new \RuntimeException('Could not create the linked supplier row.');
        }

        $outlet = $this->firstOutlet();

        if ($outlet === null) {
            throw new \RuntimeException('No outlet exists for the purchase order.');
        }

        $totals = \is_array($doc['totals'] ?? null) ? $doc['totals'] : [];
        $issued = (string) ($doc['issued_at'] ?? '');
        $issuedTs = strtotime($issued);
        $poDate = $issuedTs !== false ? date('Y-m-d', $issuedTs) : date('Y-m-d');
        $now = date('Y-m-d H:i:s');

        $db = $this->db();
        $db->beginTransaction();

        try {
            $header = [
                'po_number' => $ref,
                'discount_amount' => 0,
                'discount_percentage' => '',
                'subTotal' => (float) ($totals['subtotal'] ?? 0),
                'tax' => (float) ($totals['tax'] ?? 0),
                'grandTotal' => (float) ($totals['grand_total'] ?? 0),
                'supplier_id' => $supplierId,
                'supplier_tax' => 0,
                'supplier_name' => mb_substr($fromName, 0, 499),
                'supplier_email' => '',
                'supplier_address' => '',
                'supplier_tel' => '',
                'supplier_fax' => '',
                'outlet_id' => (int) $outlet['id'],
                'outlet_name' => (string) $outlet['name'],
                'outlet_address' => (string) ($outlet['address'] ?? ''),
                'outlet_contact' => (string) ($outlet['contact_number'] ?? ''),
                'po_date' => $poDate,
                'attachment_file' => '',
                'note' => 'Supplied by ' . $fromName,
                'created_user_id' => 0,
                'created_datetime' => $now,
                'updated_user_id' => 0,
                'updated_datetime' => $now,
                'received_user_id' => 0,
                'received_datetime' => '0000-00-00 00:00:00',
                'status' => 2,
                'is_edited' => 0,
                'return_change' => 0,
                'sale_value' => 0,
            ];

            if ($this->hasColumn('purchase_order', 'supply_ref')) {
                $header['supply_ref'] = $ref;
                $header['supply_from'] = $fromKey;
                $header['supply_from_name'] = mb_substr($fromName, 0, 190);
            }

            $db->insert('purchase_order', $header);
            $poId = (int) $db->lastInsertId();

            foreach ((array) ($doc['lines'] ?? []) as $line) {
                if (!\is_array($line)) {
                    continue;
                }

                $code = trim((string) ($line['supplier_code'] ?? $line['product_code'] ?? ''));
                $qty = (float) ($line['qty'] ?? 0);

                if ($code === '' || $qty <= 0) {
                    continue;
                }

                $cost = (float) ($line['unit_cost'] ?? 0);
                $price = (float) ($line['unit_price'] ?? 0);

                $db->insert('purchase_order_items', [
                    'po_id' => $poId,
                    'product_code' => $code,
                    'ordered_qty' => max(1, (int) round($qty)),
                    'received_qty' => 0,
                    'cost' => $cost,
                    'price' => $price,
                    'wholesale_price' => 0,
                    'exp_date' => null,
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

    /**
     * Buyer dashboard: supply POs waiting to be received.
     *
     * @return list<array<string,mixed>>
     */
    public function pendingDeliveries(int $limit = 10): array
    {
        try {
            $rows = $this->db()->fetchAllAssociative(
                "SELECT id, po_number, supplier_id, supplier_name,
                        supply_from, supply_from_name, grandTotal, po_date, created_datetime
                   FROM purchase_order
                  WHERE supply_ref IS NOT NULL AND supply_ref <> '' AND status <> 3
               ORDER BY id DESC LIMIT " . max(1, $limit)
            );
        } catch (\Throwable) {
            return [];
        }

        return array_map(static function (array $row): array {
            return [
                'id' => (int) $row['id'],
                'po_number' => (string) $row['po_number'],
                'supplier_id' => (int) $row['supplier_id'],
                'supplier_name' => (string) ($row['supply_from_name'] ?? $row['supplier_name'] ?? ''),
                'supplier_key' => (string) ($row['supply_from'] ?? ''),
                'grand_total' => (float) $row['grandTotal'],
                'po_date' => (string) $row['po_date'],
                'created' => (string) $row['created_datetime'],
            ];
        }, $rows);
    }

    /* ------------------------------------------------------------ sync state */

    public function cursorFor(int $linkId): string
    {
        try {
            $value = $this->db()->fetchOne(
                'SELECT supply_cursor FROM tenant_sync_state WHERE link_id = ? LIMIT 1',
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
                $this->db()->update('tenant_sync_state', [
                    'peer_tenant' => $peerKey,
                    'supply_cursor' => $cursor,
                    'supply_pull_at' => $now,
                    'supply_error' => null,
                    'updated_datetime' => $now,
                ], ['id' => (int) $existing]);

                return;
            }

            $this->db()->insert('tenant_sync_state', [
                'link_id' => $linkId,
                'peer_tenant' => $peerKey,
                'last_pull_cursor' => null,
                'supply_cursor' => $cursor,
                'supply_pull_at' => $now,
                'last_pull_at' => null,
                'last_status_at' => null,
                'last_error' => null,
                'supply_error' => null,
                'updated_datetime' => $now,
            ]);
        } catch (\Throwable) {
            // Cursor persistence is advisory; supply_ref keeps pulls idempotent.
        }
    }

    public function saveError(int $linkId, string $peerKey, string $error): void
    {
        $now = date('Y-m-d H:i:s');
        $error = mb_substr($error, 0, 255);

        try {
            $existing = $this->db()->fetchOne('SELECT id FROM tenant_sync_state WHERE link_id = ? LIMIT 1', [$linkId]);

            if ($existing !== false) {
                $this->db()->update('tenant_sync_state', [
                    'peer_tenant' => $peerKey,
                    'supply_error' => $error,
                    'updated_datetime' => $now,
                ], ['id' => (int) $existing]);

                return;
            }

            $this->db()->insert('tenant_sync_state', [
                'link_id' => $linkId,
                'peer_tenant' => $peerKey,
                'last_pull_cursor' => null,
                'supply_cursor' => null,
                'supply_pull_at' => null,
                'last_pull_at' => null,
                'last_status_at' => null,
                'last_error' => null,
                'supply_error' => $error,
                'updated_datetime' => $now,
            ]);
        } catch (\Throwable) {
            // Nothing useful left to do.
        }
    }

    /* ------------------------------------------------------------- internals */

    /** @return array{link_id:int,peer_key:string,peer_name:string,grade:string}|null */
    private function activeLink(int $linkId): ?array
    {
        foreach ($this->links->activeDocumentLinks() as $link) {
            if ($link['link_id'] === $linkId) {
                return $link;
            }
        }

        return null;
    }

    /** @return array<string,mixed>|null */
    private function firstOutlet(): ?array
    {
        try {
            $row = $this->db()->fetchAssociative(
                'SELECT id, name, address, contact_number FROM outlets WHERE status = 1 ORDER BY id ASC LIMIT 1'
            );

            if ($row === false) {
                $row = $this->db()->fetchAssociative(
                    'SELECT id, name, address, contact_number FROM outlets ORDER BY id ASC LIMIT 1'
                );
            }
        } catch (\Throwable) {
            return null;
        }

        return $row === false ? null : $row;
    }

    private function hasColumn(string $table, string $column): bool
    {
        try {
            return (int) $this->db()->fetchOne(
                'SELECT COUNT(*) FROM information_schema.COLUMNS
                  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                [$table, $column]
            ) > 0;
        } catch (\Throwable) {
            return false;
        }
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

    private static function money(float $value): string
    {
        return number_format($value, 2, '.', '');
    }
}
