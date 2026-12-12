<?php

namespace App\Security;

use App\Tenancy\TenantContext;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;

/**
 * Reads the session the CI3 application already wrote — and never writes it.
 *
 * During the migration both apps must see the same login (docs 03 §3). CI3
 * keeps sessions in the tenant database's `ci_sessions` table in **its own**
 * serialisation format (`key|s:1:"1";user_id|…`), which PHP's own handlers
 * cannot read. This bridge parses that format into a SessionUser.
 *
 * Two hard rules:
 *   • never write to `ci_sessions` — two session writers corrupt a login;
 *   • a missing/garbled row is "not signed in", never an exception (the shell
 *     must still render the login redirect instead of a 500).
 */
final class Ci3SessionBridge
{
    public function __construct(
        private readonly TenantContext $tenant,
        #[Autowire('%env(SP_SESSION_COOKIE)%')] private readonly string $cookieName,
    ) {
    }

    public function user(Request $request): ?SessionUser
    {
        $data = $this->data($request);

        $userId = (int) ($data['user_id'] ?? 0);
        if ($userId <= 0) {
            return null;
        }

        $profile = $this->profile($userId);

        return new SessionUser(
            $userId,
            (string) ($data['user_email'] ?? ($profile['email'] ?? '')),
            (int) ($data['user_role'] ?? ($profile['role_id'] ?? 0)),
            (int) ($data['user_outlet'] ?? ($profile['outlet_id'] ?? 0)),
            (string) ($profile['fullname'] ?? ($data['user_email'] ?? '')),
            self::localeName((string) ($data['site_lang'] ?? 'english')),
            (string) ($data['sessionid'] ?? $this->id($request)),
        );
    }

    /**
     * The parsed session values, whether or not anybody is signed in.
     *
     * The login page needs `site_lang` from the anonymous session LangSwitch
     * writes, so the row is exposed without requiring a user_id.
     *
     * @return array<string,mixed>
     */
    public function data(Request $request): array
    {
        $sessionId = $this->id($request);

        if ($sessionId === '') {
            return [];
        }

        try {
            $row = $this->tenant->db()->fetchAssociative(
                'SELECT data FROM ci_sessions WHERE id = ? AND timestamp >= ?',
                [$sessionId, time() - 43200]
            );
        } catch (\Throwable) {
            // Table missing (a fresh tenant) or a broken connection: not signed in.
            return [];
        }

        if ($row === false || empty($row['data'])) {
            return [];
        }

        return self::parseCi3((string) $row['data']);
    }

    /** The active language of the current session (anonymous sessions included). */
    public function locale(Request $request): string
    {
        return self::localeName((string) ($this->data($request)['site_lang'] ?? 'english'));
    }

    /**
     * The session cookie, as the legacy app actually named it.
     *
     * `TenantBoot` renames the cookie PER TENANT (`sp_sess_<key>`) so two shops on
     * the same host cannot read each other's login; only the default install keeps
     * `ci_session`. Both are tried, tenant name first, because reading the wrong
     * cookie would silently sign everybody out.
     */
    public function id(Request $request): string
    {
        $names = [];

        try {
            $names[] = 'sp_sess_' . $this->tenant->key();
        } catch (\Throwable) {
            // no tenant resolved: fall through to the shared name
        }

        $names[] = $this->cookieName;

        foreach ($names as $name) {
            $value = (string) $request->cookies->get($name, '');

            if ($value !== '' && strlen($value) <= 128) {
                return $value;
            }
        }

        return '';
    }

    /** @return array<string,mixed> */
    private function profile(int $userId): array
    {
        try {
            $row = $this->tenant->db()->fetchAssociative(
                'SELECT fullname, email, role_id, outlet_id FROM users WHERE id = ?',
                [$userId]
            );
        } catch (\Throwable) {
            return [];
        }

        return $row === false ? [] : $row;
    }

    /**
     * CI3 keeps session values as `key|serialize(value)` concatenated with no
     * separators. Walk the keys, take the bytes between one key and the next,
     * and let PHP's unserialize() do the parsing it already knows how to do.
     *
     * @return array<string,mixed>
     */
    public static function parseCi3(string $raw): array
    {
        $out = [];
        if ($raw === '' || !preg_match_all('/([A-Za-z0-9_]+)\|/', $raw, $m, PREG_OFFSET_CAPTURE)) {
            return $out;
        }

        $keys = $m[1];
        $count = count($keys);

        for ($i = 0; $i < $count; ++$i) {
            $key = $keys[$i][0];
            $valueStart = $m[0][$i][1] + strlen($m[0][$i][0]);
            $valueEnd = ($i + 1 < $count) ? $keys[$i + 1][1] : strlen($raw);
            $chunk = substr($raw, $valueStart, $valueEnd - $valueStart);

            // The chunk already ends with the ";" that PHP's serialisation NEEDS —
            // `unserialize('i:1')` is an error, `unserialize('i:1;')` is not. Only
            // whitespace is trimmed here.
            $value = @unserialize(trim($chunk), ['allowed_classes' => false]);
            $out[$key] = $value === false && trim($chunk) !== 'b:0;' ? null : $value;
        }

        return $out;
    }

    private static function localeName(string $ci3): string
    {
        return match ($ci3) {
            'french' => 'french',
            'arabic' => 'arabic',
            default => 'english',
        };
    }
}
