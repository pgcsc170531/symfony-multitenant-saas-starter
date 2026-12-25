<?php

declare(strict_types=1);

namespace App\Repository;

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

    public function __construct(private readonly Registry $registry)
    {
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
}
