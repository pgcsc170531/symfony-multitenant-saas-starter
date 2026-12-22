<?php

declare(strict_types=1);

namespace App\Security;

use App\Http\Json;
use App\Http\Refusal;
use App\Tenancy\TenantContext;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;

/**
 * The ONE place Symfony writes a session during the migration.
 *
 * Why this exists (decision D13, 2026-12-12):
 *
 *   The login door moved to Symfony before the legacy app is retired, but CI3
 *   still serves most screens. Both apps must therefore see the same sign-in.
 *   CI3 reads `ci_sessions` in ITS OWN serialisation format — a PHP session
 *   handler cannot write it. This class writes CI3's exact format, once, at
 *   login and at logout only. `Ci3SessionBridge` remains read-only, and nothing
 *   else in Symfony may touch the table. That keeps the invariant the original
 *   rule protected: one writer at a time, so two writers can never interleave.
 *
 * The format was taken from a real row in `sp_demo.ci_sessions`:
 *
 *   __ci_last_regenerate|i:1796807735;sessionid|s:3:"pos";user_id|s:1:"1";
 *   user_email|s:21:"admin@salepoint.local";user_role|s:1:"1";user_outlet|s:1:"1";
 *
 * Values are strings because CI3 stores them as strings, and the row id is 40
 * hex characters because the column is `varchar(40)`.
 */
final class LegacySessionWriter
{
    /** Same idle window as `$config['sess_expiration']` in the legacy app. */
    private const LIFETIME = 43200;

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly Ci3SessionBridge $bridge,
    ) {
    }

    /**
     * The cookie the legacy app actually uses for this tenant.
     *
     * `TenantBoot` renames `ci_session` to `sp_sess_<key>` for every hosted
     * business, so two shops on one host cannot read each other's login.
     */
    public function cookieName(): string
    {
        return 'sp_sess_' . $this->tenant->key();
    }

    /**
     * Create the signed-in row and return its id.
     *
     * The anonymous row the browser arrived with is removed: a fresh id on
     * login is the one place this port is deliberately safer than CI3, which
     * reuses the anonymous id (session fixation).
     *
     * @param array{user_id:int,user_email:string,role_id:int,outlet_id:int} $user
     */
    public function create(array $user, Request $request, string $locale): string
    {
        $id = bin2hex(random_bytes(20));
        $old = $this->bridge->id($request);

        $data = [
            '__ci_last_regenerate' => time(),
            'sessionid' => 'pos',
            'user_id' => (string) $user['user_id'],
            'user_email' => (string) $user['user_email'],
            'user_role' => (string) $user['role_id'],
            'user_outlet' => (string) $user['outlet_id'],
            'site_lang' => $locale,
        ];

        try {
            $db = $this->tenant->db();

            $db->executeStatement(
                'INSERT INTO ci_sessions (id, ip_address, timestamp, data) VALUES (?, ?, ?, ?)',
                [$id, (string) ($request->getClientIp() ?? '0.0.0.0'), time(), self::encode($data)]
            );

            if ($old !== '' && $old !== $id) {
                $db->executeStatement('DELETE FROM ci_sessions WHERE id = ?', [$old]);
            }
        } catch (\Throwable) {
            throw new Refusal(
                'The session store is unavailable, so nothing was saved. Try again in a moment.',
                Json::UNAVAILABLE
            );
        }

        return $id;
    }

    /** Remove a session row (logout). A missing row is already signed out. */
    public function destroy(string $id): void
    {
        if ($id === '') {
            return;
        }

        try {
            $this->tenant->db()->executeStatement('DELETE FROM ci_sessions WHERE id = ?', [$id]);
        } catch (\Throwable) {
            // The cookie is still expired by the caller; a stale row will age out.
        }
    }

    /**
     * Set the active language on the current session.
     *
     * The language switch runs before anyone is signed in (it is on the login
     * screen), so a visitor with no row gets an anonymous one. An existing row
     * keeps its user keys: the operator stays signed in and only `site_lang`
     * changes, exactly as CI3's `set_userdata('site_lang', …)` did.
     *
     * @return string|null a new session id when a row had to be created (the
     *                     caller must set the cookie), null when updated in place
     */
    public function setLocale(Request $request, string $locale): ?string
    {
        $id = $this->bridge->id($request);
        $created = $id === '';

        if ($created) {
            $id = bin2hex(random_bytes(20));
        }

        $data = $this->bridge->data($request);
        $data['__ci_last_regenerate'] = time();
        $data['site_lang'] = $locale;

        try {
            $this->tenant->db()->executeStatement(
                'INSERT INTO ci_sessions (id, ip_address, timestamp, data)
                 VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE data = VALUES(data), timestamp = VALUES(timestamp)',
                [$id, (string) ($request->getClientIp() ?? '0.0.0.0'), time(), self::encode($data)]
            );
        } catch (\Throwable) {
            throw new Refusal(
                'The session store is unavailable, so the language was not changed. Try again in a moment.',
                Json::UNAVAILABLE
            );
        }

        return $created ? $id : null;
    }

    public function cookie(string $id, Request $request): Cookie
    {
        return Cookie::create(
            $this->cookieName(),
            $id,
            time() + self::LIFETIME,
            '/',
            null,
            $request->isSecure(),
            true,
            false,
            Cookie::SAMESITE_LAX
        );
    }

    /**
     * Sign out: the same cookie, already expired (logout pairs this with
     * `destroy()` — the row goes, and the browser stops sending its id).
     */
    public function forget(Request $request): Cookie
    {
        return Cookie::create(
            $this->cookieName(),
            '',
            time() - 3600,
            '/',
            null,
            $request->isSecure(),
            true,
            false,
            Cookie::SAMESITE_LAX
        );
    }

    /* ------------------------------------------------------- storefront customer */

    /**
     * Sign a storefront customer in (F6.1).
     *
     * The keys are the legacy `shop_customer_*` ones, so the CI3 screens still
     * served (shop admin) read the same shopper; the shopper never shares the
     * operator keys (`user_id`, …) — a customer cannot open the back office.
     * A fresh session id is issued, like the operator login (anti-fixation);
     * the route is only reachable from a shopper's own browser, and the
     * operator login is issued again by signing in, never by copying keys.
     *
     * @param array{id:int,fullname:string,mobile:string} $customer
     * @return string the new session id — the caller must set the cookie
     */
    public function setShopCustomer(Request $request, array $customer): string
    {
        $id = bin2hex(random_bytes(20));
        $old = $this->bridge->id($request);

        // A storefront sign-in starts a storefront session: operator keys are
        // NOT carried over, so a customer login on a shop PC cannot inherit
        // whoever was signed in to the back office on that machine.
        $data = [
            '__ci_last_regenerate' => time(),
            'site_lang' => (string) ($this->bridge->data($request)['site_lang'] ?? 'english'),
            'shop_customer_id' => (string) $customer['id'],
            'shop_customer_name' => (string) $customer['fullname'],
            'shop_customer_mobile' => (string) $customer['mobile'],
        ];

        try {
            $db = $this->tenant->db();

            $db->executeStatement(
                'INSERT INTO ci_sessions (id, ip_address, timestamp, data) VALUES (?, ?, ?, ?)',
                [$id, (string) ($request->getClientIp() ?? '0.0.0.0'), time(), self::encode($data)]
            );

            if ($old !== '' && $old !== $id) {
                $db->executeStatement('DELETE FROM ci_sessions WHERE id = ?', [$old]);
            }
        } catch (\Throwable) {
            throw new Refusal(
                'The session store is unavailable, so nothing was saved. Try again in a moment.',
                Json::UNAVAILABLE
            );
        }

        return $id;
    }

    /** Storefront logout: remove the three customer keys, keep the row. */
    public function clearShopCustomer(Request $request): void
    {
        $id = $this->bridge->id($request);

        if ($id === '') {
            return;
        }

        $data = $this->bridge->data($request);

        unset($data['shop_customer_id'], $data['shop_customer_name'], $data['shop_customer_mobile']);
        $data['__ci_last_regenerate'] = time();

        try {
            $this->tenant->db()->executeStatement(
                'UPDATE ci_sessions SET data = ?, timestamp = ? WHERE id = ?',
                [self::encode($data), time(), $id]
            );
        } catch (\Throwable) {
            // The cookie stays; the next request simply reads no customer.
        }
    }

    /**
     * CI3's session serialisation: `key|serialize(value)` concatenated.
     *
     * Public and static so the contract test can pin it against a real row
     * without a database.
     *
     * @param array<string,mixed> $data
     */
    public static function encode(array $data): string
    {
        $out = '';

        foreach ($data as $key => $value) {
            $out .= $key . '|' . serialize($value);
        }

        return $out;
    }
}
