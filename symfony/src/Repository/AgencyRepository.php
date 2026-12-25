<?php

declare(strict_types=1);

namespace App\Repository;

use App\Security\LinkToken;
use App\Tenancy\Registry;
use Doctrine\DBAL\Connection;

/**
 * 10 — the delivery agency: its trust gate and its board.
 *
 * Two databases, one rule: the REGISTRY holds the board (`delivery_requests`),
 * the documents and the endorsements, because a shop and an agency are different
 * tenants; the AGENCY's own database holds its riders and its jobs.
 *
 * What must never happen here: reading a shop's database. A job's full address
 * is fetched from the shop's API by the agency that accepted it — this class
 * only ever sees a city and a quarter.
 */
final class AgencyRepository
{
    /** How many shops must vouch for an agency before it may take a job (10 §8, A-Q3). */
    public const ENDORSEMENTS_REQUIRED = 2;

    /** The trial an endorsed agency gets, unless its plan says otherwise (10 §5). */
    public const TRIAL_DAYS = 14;

    public function __construct(
        private readonly Registry $registry,
        private readonly LinkToken $tokens,
    ) {
    }

    private function db(): Connection
    {
        return $this->registry->landlordConnection();
    }

    public function tenantId(string $key): int
    {
        return (int) $this->db()->fetchOne('SELECT id FROM tenants WHERE tenant_key = ? LIMIT 1', [$key]);
    }

    /**
     * May this agency see a single order yet?
     *
     * It takes the shops' word for it: at least `ENDORSEMENTS_REQUIRED` shops
     * have endorsed the agency AND the console has accepted at least one of its
     * legal documents. Until then the board is empty — not "an error", an empty
     * board with the reason on it.
     *
     * @return array{approved:bool,endorsements:int,required:int,documents:int}
     */
    public function trustState(int $tenantId): array
    {
        $endorsements = 0;
        $documents = 0;

        try {
            $endorsements = (int) $this->db()->fetchOne(
                'SELECT COUNT(*) FROM agency_endorsements WHERE agency_tenant_id = ?',
                [$tenantId]
            );

            $documents = (int) $this->db()->fetchOne(
                "SELECT COUNT(*) FROM agency_documents WHERE tenant_id = ? AND status = 'accepted'",
                [$tenantId]
            );
        } catch (\Throwable) {
            // The tables arrive with landlord_013; a registry without them has
            // no approved agency, which is the safe answer.
        }

        return [
            'approved' => $endorsements >= self::ENDORSEMENTS_REQUIRED && $documents > 0,
            'endorsements' => $endorsements,
            'required' => self::ENDORSEMENTS_REQUIRED,
            'documents' => $documents,
        ];
    }

    /**
     * 10 §5 — the trial starts at the ENDORSEMENT, not at the signup.
     *
     * The agency signs up so it has a portal to upload its papers and collect
     * the two shop endorsements; the 14 days only begin once the trust gate is
     * complete (papers accepted AND two endorsements). The approval instant is
     * written once (`agency_approved_at`), so a later document upload cannot
     * restart the clock.
     *
     * @return array{approved:bool,until:?string} `approved` is true only when THIS call approved it
     */
    public function approveIfReady(int $agencyTenantId, ?int $days = null): array
    {
        $state = $this->trustState($agencyTenantId);

        if (!$state['approved']) {
            return ['approved' => false, 'until' => null];
        }

        try {
            $row = $this->db()->fetchAssociative(
                'SELECT id, status, trial_days, agency_approved_at FROM tenants WHERE id = ? AND kind = \'agency\' LIMIT 1',
                [$agencyTenantId]
            );
        } catch (\Throwable) {
            return ['approved' => false, 'until' => null];
        }

        if ($row === false || !empty($row['agency_approved_at'])) {
            return ['approved' => false, 'until' => null];
        }

        // A closed or rejected account is never resurrected by an endorsement.
        if (\in_array((string) $row['status'], ['closed', 'rejected', 'failed'], true)) {
            return ['approved' => false, 'until' => null];
        }

        $days = $days ?? (int) ($row['trial_days'] ?? 0);

        if ($days <= 0) {
            $days = self::TRIAL_DAYS;
        }

        $until = date('Y-m-d', strtotime('+' . $days . ' days'));

        $this->db()->update('tenants', [
            'agency_approved_at' => date('Y-m-d H:i:s'),
            'trial_ends' => $until,
            'status' => 'active',
        ], ['id' => $agencyTenantId]);

        return ['approved' => true, 'until' => $until];
    }

    /**
     * The jobs any approved agency may claim: paid, undelivered, still open and
     * inside the 24-hour window.
     *
     * @return list<array<string,mixed>>
     */
    public function openBoard(int $agencyTenantId): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                "SELECT r.*, t.name AS shop_name, t.tenant_key AS shop_key
                   FROM delivery_requests r
                   INNER JOIN tenants t ON t.id = r.shop_tenant_id
                  WHERE r.status = 'open' AND r.expires_at > NOW()
               ORDER BY r.created_datetime ASC",
                [$agencyTenantId]
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * The jobs this agency has taken, read from its OWN database.
     *
     * @return list<array<string,mixed>>
     */
    public function jobsFor(string $dbName): array
    {
        try {
            return $this->registry->connectionFor($dbName)->fetchAllAssociative(
                'SELECT * FROM jobs ORDER BY id DESC LIMIT 100'
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /* ------------------------------------------------------------ A1 documents */

    /** @return list<array<string,mixed>> */
    public function documents(int $tenantId): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                'SELECT * FROM agency_documents WHERE tenant_id = ? ORDER BY id DESC',
                [$tenantId]
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /** @return array<string,mixed>|null */
    public function document(int $id): ?array
    {
        $row = $this->db()->fetchAssociative('SELECT * FROM agency_documents WHERE id = ? LIMIT 1', [$id]);

        return $row === false ? null : $row;
    }

    public function addDocument(int $tenantId, string $kind, string $path): int
    {
        $now = date('Y-m-d H:i:s');

        $this->db()->insert('agency_documents', [
            'tenant_id' => $tenantId,
            'kind' => $kind,
            'path' => $path,
            'status' => 'uploaded',
            'created_datetime' => $now,
        ]);

        return (int) $this->db()->lastInsertId();
    }

    public function setDocumentStatus(int $id, string $status, string $note = ''): void
    {
        $this->db()->update('agency_documents', [
            'status' => $status,
            'note' => $note !== '' ? mb_substr($note, 0, 255) : null,
            'updated_datetime' => date('Y-m-d H:i:s'),
        ], ['id' => $id]);
    }

    /* --------------------------------------------------------- A1 endorsements */

    /**
     * A shop vouches for an agency. One row per pair (UNIQUE `uq_pair`), so a
     * shop cannot endorse twice and two shops really are two votes.
     *
     * @return bool false when this shop had already endorsed it
     */
    public function endorse(int $agencyTenantId, int $shopTenantId, string $note = ''): bool
    {
        if ((int) $this->db()->fetchOne(
            'SELECT COUNT(*) FROM agency_endorsements WHERE agency_tenant_id = ? AND shop_tenant_id = ?',
            [$agencyTenantId, $shopTenantId]
        ) > 0) {
            return false;
        }

        $this->db()->insert('agency_endorsements', [
            'agency_tenant_id' => $agencyTenantId,
            'shop_tenant_id' => $shopTenantId,
            'note' => $note !== '' ? mb_substr($note, 0, 255) : null,
            'created_datetime' => date('Y-m-d H:i:s'),
        ]);

        return true;
    }

    /** @return list<int> the agencies this shop has endorsed */
    public function endorsedBy(int $shopTenantId): array
    {
        try {
            return array_map('intval', $this->db()->fetchFirstColumn(
                'SELECT agency_tenant_id FROM agency_endorsements WHERE shop_tenant_id = ?',
                [$shopTenantId]
            ));
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Every agency account, for the console's register and the shop's endorse
     * screen: the trust facts are counted here so neither has to ask twice.
     *
     * @return list<array<string,mixed>>
     */
    public function agencies(): array
    {
        try {
            return $this->db()->fetchAllAssociative(
                "SELECT t.id, t.tenant_key, t.name, t.status, t.contact_email, t.notes, t.created_datetime,
                        t.agency_approved_at, t.trial_ends,
                        (SELECT COUNT(*) FROM agency_documents d WHERE d.tenant_id = t.id) AS documents,
                        (SELECT COUNT(*) FROM agency_documents d WHERE d.tenant_id = t.id AND d.status = 'accepted') AS documents_accepted,
                        (SELECT COUNT(*) FROM agency_endorsements e WHERE e.agency_tenant_id = t.id) AS endorsements
                   FROM tenants t
                  WHERE t.kind = 'agency'
               ORDER BY t.name ASC"
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /** The agency's own database name, by registry id. */
    public function tenantDbName(int $tenantId): ?string
    {
        $name = $this->db()->fetchOne('SELECT db_name FROM tenants WHERE id = ? LIMIT 1', [$tenantId]);

        return \is_string($name) && $name !== '' ? $name : null;
    }

    /** @return array<string,mixed>|null an agency tenant row, by id */
    public function agencyById(int $id): ?array
    {
        $row = $this->db()->fetchAssociative(
            "SELECT id, tenant_key, name, status FROM tenants WHERE id = ? AND kind = 'agency' LIMIT 1",
            [$id]
        );

        return $row === false ? null : $row;
    }

    /* --------------------------------------------------------------- A2 the board */

    /** @return array<string,mixed>|null one delivery request */
    public function request(int $id): ?array
    {
        $row = $this->db()->fetchAssociative('SELECT * FROM delivery_requests WHERE id = ? LIMIT 1', [$id]);

        return $row === false ? null : $row;
    }

    /**
     * The live request for one shop order, if any: a shop asks once per order,
     * not once per click.
     *
     * @return array<string,mixed>|null
     */
    public function liveRequestFor(int $shopTenantId, int $orderId): ?array
    {
        try {
            $row = $this->db()->fetchAssociative(
                "SELECT * FROM delivery_requests
                  WHERE shop_tenant_id = ? AND order_id = ?
                    AND status IN ('open','accepted','picked')
               ORDER BY id DESC LIMIT 1",
                [$shopTenantId, $orderId]
            );
        } catch (\Throwable) {
            return null;
        }

        return $row === false ? null : $row;
    }

    /**
     * Put a paid delivery order on the board (10 §4.1). The row carries the city
     * and a quarter only — the customer's address never enters the registry.
     *
     * @param array<string,mixed> $data
     */
    public function createRequest(array $data): int
    {
        $now = date('Y-m-d H:i:s');

        $this->db()->insert('delivery_requests', [
            'shop_tenant_id' => (int) $data['shop_tenant_id'],
            'order_id' => (int) $data['order_id'],
            'order_number' => (string) $data['order_number'],
            'city' => (string) $data['city'],
            'drop_area' => (string) $data['drop_area'],
            'fee' => number_format((float) ($data['fee'] ?? 0), 2, '.', ''),
            'cash_on_delivery' => !empty($data['cash_on_delivery']) ? 1 : 0,
            'status' => 'open',
            'note' => isset($data['note']) ? mb_substr((string) $data['note'], 0, 255) : null,
            'expires_at' => date('Y-m-d H:i:s', time() + 86400),
            'created_datetime' => $now,
            'updated_datetime' => $now,
        ]);

        return (int) $this->db()->lastInsertId();
    }

    /**
     * Take an open request. The UPDATE is the lock: `WHERE status = 'open'` means
     * two agencies pressing Accept at the same moment cannot both win.
     */
    public function claim(int $id, int $agencyTenantId): bool
    {
        $now = date('Y-m-d H:i:s');
        $claimed = $this->db()->executeStatement(
            "UPDATE delivery_requests
                SET status = 'accepted', agency_tenant_id = ?, accepted_at = ?, updated_datetime = ?
              WHERE id = ? AND status = 'open' AND expires_at > ?",
            [$agencyTenantId, $now, $now, $id, $now]
        );

        return $claimed > 0;
    }

    /**
     * The agency's own copy of the job (its database): the portal reads this,
     * never the shop's orders table.
     *
     * @param array<string,mixed> $request the `delivery_requests` row
     */
    public function openJob(string $dbName, array $request, string $agencyKey): void
    {
        $now = date('Y-m-d H:i:s');

        try {
            $this->registry->connectionFor($dbName)->insert('jobs', [
                'request_id' => (int) $request['id'],
                'order_number' => (string) $request['order_number'],
                'shop_tenant_id' => (int) $request['shop_tenant_id'],
                'shop_key' => (string) $agencyKey,
                'city' => (string) $request['city'],
                'area' => (string) $request['drop_area'],
                'fee' => (string) $request['fee'],
                'status' => 'accepted',
                'accepted_at' => $now,
                'created_datetime' => $now,
                'updated_datetime' => $now,
            ]);
        } catch (\Throwable) {
            // A job row already there (a re-accept after a retry) is not an error.
        }
    }

    /** True when this agency holds the job for that request. */
    public function ownedJob(int $agencyTenantId, int $requestId): bool
    {
        $row = $this->db()->fetchAssociative(
            'SELECT id FROM delivery_requests WHERE id = ? AND agency_tenant_id = ? LIMIT 1',
            [$requestId, $agencyTenantId]
        );

        return $row !== false;
    }

    /** @return list<array<string,mixed>> */
    public function ridersFor(string $dbName): array
    {
        try {
            return $this->registry->connectionFor($dbName)->fetchAllAssociative(
                'SELECT id, fullname, phone, active FROM riders WHERE active = 1 ORDER BY fullname ASC'
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /** Add one rider to the agency's own list. */
    public function addRider(string $dbName, string $name, string $phone): int
    {
        $db = $this->registry->connectionFor($dbName);

        $db->insert('riders', [
            'fullname' => mb_substr($name, 0, 120),
            'phone' => $phone !== '' ? mb_substr($phone, 0, 40) : null,
            'active' => 1,
            'created_datetime' => date('Y-m-d H:i:s'),
        ]);

        return (int) $db->lastInsertId();
    }

    /** @return array<string,mixed>|null */
    public function rider(string $dbName, int $riderId): ?array
    {
        try {
            $row = $this->registry->connectionFor($dbName)->fetchAssociative(
                'SELECT id, fullname, phone FROM riders WHERE id = ? AND active = 1 LIMIT 1',
                [$riderId]
            );
        } catch (\Throwable) {
            return null;
        }

        return $row === false ? null : $row;
    }

    public function setRider(string $dbName, int $requestId, int $riderId, string $name, string $phone): void
    {
        $now = date('Y-m-d H:i:s');

        $this->registry->connectionFor($dbName)->executeStatement(
            'UPDATE jobs SET rider_id = ?, updated_datetime = ? WHERE request_id = ?',
            [$riderId, $now, $requestId]
        );

        $this->db()->executeStatement(
            'UPDATE delivery_requests SET rider_name = ?, rider_phone = ?, updated_datetime = ? WHERE id = ?',
            [mb_substr($name, 0, 120), mb_substr($phone, 0, 40), $now, $requestId]
        );
    }

    /**
     * Move the job in the agency's database and the request in the registry.
     *
     * `$dbName` may be null: the registry row is the one the shop reads, so a
     * rider's report still lands when the agency's own database is unreachable.
     */
    public function moveJob(?string $dbName, int $requestId, string $status, string $note): void
    {
        $now = date('Y-m-d H:i:s');
        $column = match ($status) {
            'picked' => 'picked_at',
            'delivered' => 'delivered_at',
            default => null,
        };

        $fields = ['status' => $status, 'note' => $note !== '' ? mb_substr($note, 0, 255) : null, 'updated_datetime' => $now];

        if ($column !== null) {
            $fields[$column] = $now;
        }

        if ($dbName !== null && $dbName !== '') {
            try {
                $this->registry->connectionFor($dbName)->update('jobs', $fields, ['request_id' => $requestId]);
            } catch (\Throwable) {
                // the registry row below is the one the shop reads
            }
        }

        $registryFields = [
            'status' => $status,
            'note' => $note !== '' ? mb_substr($note, 0, 255) : null,
            'updated_datetime' => $now,
        ];

        if ($column !== null) {
            $registryFields[$column] = $now;
        }

        $this->db()->update('delivery_requests', $registryFields, ['id' => $requestId]);
    }

    /* ------------------------------------------------------ A3 the statement */

    /**
     * 10 §7 A3 — what the agency's riders actually carried, month by month.
     *
     * Read from the agency's own `jobs` table: jobs taken, delivered and failed,
     * and the delivery fees collected on the delivered ones. One row per month,
     * newest first — the statement a dispatcher checks at the end of the month.
     *
     * @return list<array<string,mixed>>
     */
    public function statement(string $dbName, int $months = 12): array
    {
        $limit = max(1, min(36, $months));

        try {
            return $this->registry->connectionFor($dbName)->fetchAllAssociative(
                "SELECT DATE_FORMAT(COALESCE(delivered_at, picked_at, accepted_at, created_datetime), '%Y-%m') AS month,
                        COUNT(*) AS jobs,
                        SUM(status = 'delivered') AS delivered,
                        SUM(status = 'failed') AS failed,
                        SUM(CASE WHEN status = 'delivered' THEN fee ELSE 0 END) AS fees
                   FROM jobs
               GROUP BY month
               ORDER BY month DESC
                  LIMIT " . $limit
            );
        } catch (\Throwable) {
            return [];
        }
    }

    /* ------------------------------------------------- A3 the board's health */

    /**
     * What the console should look at today: the requests nobody claimed, the
     * ones that ran out of their 24 hours (closed here, once), and the accepted
     * jobs that have not moved for two days — a rider out with a parcel nobody
     * has heard about.
     *
     * @return array{expired:int,open:int,stale:list<array<string,mixed>>}
     */
    public function boardHealth(): array
    {
        $out = ['expired' => 0, 'open' => 0, 'stale' => []];

        try {
            // A-Q2: the board closes an unclaimed job after 24 h.
            $out['expired'] = (int) $this->db()->executeStatement(
                "UPDATE delivery_requests
                    SET status = 'expired', updated_datetime = ?
                  WHERE status = 'open' AND expires_at <= NOW()",
                [date('Y-m-d H:i:s')]
            );

            $out['open'] = (int) $this->db()->fetchOne(
                "SELECT COUNT(*) FROM delivery_requests WHERE status = 'open' AND expires_at > NOW()"
            );

            $out['stale'] = $this->db()->fetchAllAssociative(
                "SELECT r.id, r.order_number, r.city, r.status, r.agency_tenant_id,
                        t.name AS agency_name,
                        COALESCE(r.updated_datetime, r.accepted_at) AS last_move
                   FROM delivery_requests r
                   LEFT JOIN tenants t ON t.id = r.agency_tenant_id
                  WHERE r.status IN ('accepted','picked')
                    AND COALESCE(r.updated_datetime, r.accepted_at) < DATE_SUB(NOW(), INTERVAL 48 HOUR)
               ORDER BY last_move ASC
                  LIMIT 20"
            );
        } catch (\Throwable) {
            // The tables arrive with landlord_013: a registry without them has
            // no board, which is the safe answer.
        }

        return $out;
    }

    /* ------------------------------------------------- A3 the rider's phone page */

    /** How long a rider's link stays open, and how long its code is good for. */
    public const RIDER_LINK_HOURS = 24;

    /**
     * 10 §7 A3 — give ONE job a magic link and a six-digit code.
     *
     * The link is the bearer secret; the code is the second factor, read out by
     * the dispatcher, so a forwarded link alone opens nothing. Both are stored
     * hashed, and issuing a new link replaces the old one (a job has one rider).
     *
     * @return array{token:string,otp:string,expires:string}|null null when the agency does not hold the job
     */
    public function issueRiderLink(int $requestId, int $agencyTenantId): ?array
    {
        if (!$this->ownedJob($agencyTenantId, $requestId)) {
            return null;
        }

        $token = bin2hex(random_bytes(24));
        $otp = (string) random_int(100000, 999999);
        $now = date('Y-m-d H:i:s');
        $expires = date('Y-m-d H:i:s', time() + self::RIDER_LINK_HOURS * 3600);

        $this->db()->update('delivery_requests', [
            'rider_token_hash' => hash('sha256', $token),
            'rider_token_at' => $now,
            'rider_otp_hash' => hash('sha256', $token . ':' . $otp),
            'rider_otp_expires' => $expires,
            'rider_verified_at' => null,
            'updated_datetime' => $now,
        ], ['id' => $requestId]);

        return ['token' => $token, 'otp' => $otp, 'expires' => $expires];
    }

    /**
     * The job behind a rider's link: still held, still live, still inside the
     * link's own window. Anything else is "that link has expired".
     *
     * @return array<string,mixed>|null
     */
    public function byRiderToken(string $token): ?array
    {
        if (preg_match('/^[a-f0-9]{32,64}$/', $token) !== 1) {
            return null;
        }

        try {
            $row = $this->db()->fetchAssociative(
                "SELECT * FROM delivery_requests
                  WHERE rider_token_hash = ? AND agency_tenant_id IS NOT NULL
                    AND status IN ('accepted','picked')
               LIMIT 1",
                [hash('sha256', $token)]
            );
        } catch (\Throwable) {
            return null;
        }

        if ($row === false) {
            return null;
        }

        // The code's own window is the link's window: when it runs out the
        // dispatcher issues a new one (and a new code with it).
        if (empty($row['rider_otp_expires']) || strtotime((string) $row['rider_otp_expires']) < time()) {
            return null;
        }

        return $row;
    }

    /**
     * Check the six-digit code and remember that it was typed — after this the
     * page shows the job on that phone.
     *
     * @param array<string,mixed> $request the `delivery_requests` row
     */
    public function verifyRiderOtp(array $request, string $token, string $otp): bool
    {
        $otp = (string) preg_replace('/\D+/', '', $otp);

        if (strlen($otp) !== 6 || empty($request['rider_otp_hash'])) {
            return false;
        }

        // The code's hash is salted with the token, so the code alone is not
        // enough — the link has to be the one that was issued with it.
        if (!hash_equals((string) $request['rider_otp_hash'], hash('sha256', $token . ':' . $otp))) {
            return false;
        }

        $now = date('Y-m-d H:i:s');

        $this->db()->update('delivery_requests', [
            'rider_verified_at' => $now,
            'updated_datetime' => $now,
        ], ['id' => (int) $request['id']]);

        return true;
    }

    /**
     * Create (or refresh) the `grade='delivery'` link a shop ⇄ agency pair needs
     * for the partner API: the shop accepts that token, the agency presents it.
     */
    public function linkDelivery(int $agencyTenantId, int $shopTenantId): void
    {
        $row = $this->db()->fetchAssociative(
            "SELECT id FROM tenant_links WHERE supplier_tenant_id = ? AND buyer_tenant_id = ? AND grade = 'delivery' LIMIT 1",
            [$shopTenantId, $agencyTenantId]
        );

        if ($row !== false) {
            return;
        }

        $token = bin2hex(random_bytes(24));
        $now = date('Y-m-d H:i:s');

        $this->db()->insert('tenant_links', [
            'supplier_tenant_id' => $shopTenantId,
            'buyer_tenant_id' => $agencyTenantId,
            'status' => 'active',
            'grade' => 'delivery',
            'api_token_hash' => $this->tokens->hash($token),
            'api_token_cipher' => $this->tokens->encrypt($token),
            'api_token_rotated_at' => $now,
            'api_scopes' => 'delivery:read,delivery:status',
            'approved_by' => 0,
            'approved_datetime' => $now,
            'created_datetime' => $now,
            'updated_datetime' => $now,
        ]);
    }

    /**
     * The token (and the shop's host) for the delivery link to one shop, so the
     * agency portal can call that shop's partner API.
     *
     * @return array{token:string,host:string}|null
     */
    public function deliveryCredentials(int $agencyTenantId, int $shopTenantId): ?array
    {
        $row = $this->db()->fetchAssociative(
            "SELECT l.api_token_cipher, d.host
               FROM tenant_links l
               LEFT JOIN tenant_domains d ON d.tenant_id = l.supplier_tenant_id AND d.is_primary = 1
              WHERE l.supplier_tenant_id = ? AND l.buyer_tenant_id = ? AND l.grade = 'delivery' AND l.status = 'active'
              LIMIT 1",
            [$shopTenantId, $agencyTenantId]
        );

        if ($row === false || empty($row['api_token_cipher']) || empty($row['host'])) {
            return null;
        }

        $token = $this->tokens->decrypt((string) $row['api_token_cipher']);

        if ($token === null) {
            return null;
        }

        return ['token' => $token, 'host' => (string) $row['host']];
    }
}
