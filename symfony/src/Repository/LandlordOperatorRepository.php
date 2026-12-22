<?php

declare(strict_types=1);

namespace App\Repository;

use App\Tenancy\Registry;
use Doctrine\DBAL\Connection;

/**
 * F7.1 — Landlord console: operators.
 *
 * Port of `application/models/landlord/Landlord_user_model.php`: the same
 * `landlord_users` table in the registry database and the same three queries.
 *
 * Operators are separate from a business's own `users` table: a business owner
 * never sees the platform console, and a console operator never becomes a user
 * inside a business. The registry connection is the only connection this class
 * may use — it never opens a tenant database.
 */
final class LandlordOperatorRepository
{
    public function __construct(private readonly Registry $registry)
    {
    }

    private function db(): Connection
    {
        return $this->registry->landlordConnection();
    }

    /**
     * @return array<string,mixed>|null the operator, WITHOUT password_hash
     */
    public function get(int $id): ?array
    {
        $row = $this->db()->fetchAssociative(
            'SELECT id, fullname, email, role, status, last_login, created_datetime
               FROM landlord_users
              WHERE id = ?',
            [$id]
        );

        return $row === false ? null : $row;
    }

    /**
     * The sign-in lookup — the only query that reads `password_hash`.
     *
     * @return array<string,mixed>|null
     */
    public function byEmail(string $email): ?array
    {
        $row = $this->db()->fetchAssociative(
            'SELECT * FROM landlord_users WHERE email = ? AND status = 1',
            [strtolower(trim($email))]
        );

        return $row === false ? null : $row;
    }

    public function touchLogin(int $id): void
    {
        $now = date('Y-m-d H:i:s');

        $this->db()->update(
            'landlord_users',
            ['last_login' => $now, 'updated_datetime' => $now],
            ['id' => $id]
        );
    }
}