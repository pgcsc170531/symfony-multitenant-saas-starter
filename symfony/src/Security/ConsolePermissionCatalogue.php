<?php

declare(strict_types=1);

namespace App\Security;

/**
 * F7.2 — the platform console's permission catalogue.
 *
 * The tenant app has had a catalogue since F1.3 (`PermissionCatalogue`, ported
 * from `Constant_model::permission_catalogue()`). The console had none: every
 * operator could do everything, because `landlord_users.role` was stored and
 * never read. This is the console's catalogue — one key per thing an operator
 * can do, and one required key on every console route.
 *
 * Same shape as the tenant catalogue and as PaySync's route filters
 * (`permission:landlord.tenant.manage`, `…billing.manage`, `…domain.manage`):
 * the KEY is stable and is what the code checks; the label is English because
 * the console is English only (docs/online/MULTITENANT.md §20.3 rule 10).
 *
 * What a role may do is a row in `landlord_role_permissions`, seeded by
 * `sql/landlord_schema.sql` and `sql/landlord_migrations/landlord_003_*.sql`:
 *
 *   owner     every key (implicit — never locked out by a missing row)
 *   billing   view everything commercial, and act on money
 *   support   read only: businesses, invoices, audit
 *   operator  the legacy default; treated as `support`
 *
 * A role with no rows is refused (fail closed), never quietly allowed.
 */
final class ConsolePermissionCatalogue
{
    /** The role that is always allowed everything (the vendor's own account). */
    public const OWNER = 'owner';

    /** @var array<string,string> key => what it guards, in menu order */
    public const KEYS = [
        'console.view' => 'Open the console and its overview',
        'console.tenant.view' => 'See the businesses on the platform and their pages',
        'console.tenant.manage' => 'Register, edit, suspend, resume and close a business',
        'console.domain.manage' => 'Attach a hostname to a business',
        'console.plan.manage' => 'See and edit the plan catalogue',
        'console.billing.view' => 'See invoices, payment claims and billing settings',
        'console.billing.manage' => 'Issue invoices, mark paid, approve claims, send reminders',
        'console.jobs.manage' => 'See the provisioning queue and run jobs',
        'console.audit.view' => 'See the audit trail',
    ];

    /**
     * The role map a fresh registry is seeded with (also the fallback when the
     * `landlord_role_permissions` table does not exist yet).
     *
     * @var array<string,array<int,string>>
     */
    public const ROLES = [
        'billing' => [
            'console.view', 'console.tenant.view', 'console.billing.view',
            'console.billing.manage', 'console.audit.view',
        ],
        'support' => [
            'console.view', 'console.tenant.view', 'console.billing.view', 'console.audit.view',
        ],
        // The default of `landlord_users.role` before roles existed.
        'operator' => [
            'console.view', 'console.tenant.view', 'console.billing.view', 'console.audit.view',
        ],
    ];

    /**
     * Every canonical key. `owner` is included: it guards the whole console.
     *
     * @return array<int,string>
     */
    public static function keys(): array
    {
        return array_keys(self::KEYS);
    }

    public static function knows(string $permission): bool
    {
        return isset(self::KEYS[$permission]);
    }

    /**
     * What a role may do, given the rows the registry returned.
     *
     * Pure, so the rule is unit-testable without a database: an unknown key in
     * the table is ignored, an unknown role gets nothing, and `owner` gets
     * everything.
     *
     * @param  array<int,string> $granted permission keys stored for the role
     * @return array<int,string>
     */
    public static function resolve(string $role, array $granted): array
    {
        if ($role === self::OWNER) {
            return self::keys();
        }

        $known = array_values(array_filter($granted, static fn (string $key): bool => self::knows($key)));

        return array_values(array_unique($known));
    }
}
