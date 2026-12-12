<?php

declare(strict_types=1);

namespace App\Repository;

use App\Tenancy\TenantContext;
use Doctrine\DBAL\Connection;

/**
 * F0.1 — authentication.
 *
 * Port of `Auth_model::verifyLogIn()`. The password scheme is the legacy one
 * (`md5($password)`) and MUST NOT be changed or upgraded here: 200+ installs
 * hold md5 hashes, and the migration is a port, not a security refactor
 * (AGENTS.md §10 rule 2). The only change is that the query is parameterised —
 * the legacy model pasted the email into the SQL string.
 *
 * Error order is part of the contract and is preserved exactly:
 *   1. no user / duplicate address -> email-not-found
 *   2. wrong password              -> invalid-password (even when suspended)
 *   3. suspended                   -> account-suspended
 */
final class AuthRepository
{
    public function __construct(private readonly TenantContext $tenant)
    {
    }

    private function db(): Connection
    {
        return $this->tenant->db();
    }

    /**
     * The credential check.
     *
     * @return array{valid:bool,error?:string,user_id?:int,user_email?:string,role_id?:int,outlet_id?:int,fullname?:string}
     */
    public function verify(string $email, string $password): array
    {
        try {
            $rows = $this->db()->fetchAllAssociative(
                'SELECT id, fullname, email, password, role_id, outlet_id, status
                   FROM users
                  WHERE email = ?',
                [$email]
            );
        } catch (\Throwable) {
            // A tenant that has not finished provisioning: refuse like a bad
            // login, never a 500 on the sign-in screen.
            return ['valid' => false, 'error' => 'login_email_not_found'];
        }

        // The legacy code required exactly one row; duplicates are treated as
        // "no such account" rather than guessing which one to sign in.
        if (\count($rows) !== 1) {
            return ['valid' => false, 'error' => 'login_email_not_found'];
        }

        $row = $rows[0];

        // Legacy scheme, kept verbatim. hash_equals() avoids the timing leak the
        // old `==` had without changing the stored format.
        if (!hash_equals((string) $row['password'], md5($password))) {
            return ['valid' => false, 'error' => 'login_invalid_password'];
        }

        if ((int) $row['status'] === 0) {
            return ['valid' => false, 'error' => 'login_account_suspended'];
        }

        return [
            'valid' => true,
            'user_id' => (int) $row['id'],
            'user_email' => (string) $row['email'],
            'role_id' => (int) $row['role_id'],
            'outlet_id' => (int) $row['outlet_id'],
            'fullname' => (string) $row['fullname'],
        ];
    }

    /**
     * The dashboard's "logged in today" card. Optional by design: a tenant whose
     * migration has not created `login_logs` still signs in.
     */
    public function logLogin(int $userId, string $fullname, int $roleId): void
    {
        try {
            if (!$this->db()->createSchemaManager()->tablesExist(['login_logs'])) {
                return;
            }

            $this->db()->executeStatement(
                'INSERT INTO login_logs (user_id, fullname, role_id, login_datetime)
                 VALUES (?, ?, ?, ?)',
                [$userId, $fullname, $roleId, date('Y-m-d H:i:s')]
            );
        } catch (\Throwable) {
            // Never fail a sign-in because the activity log could not be written.
        }
    }
}