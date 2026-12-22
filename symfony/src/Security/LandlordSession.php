<?php

declare(strict_types=1);

namespace App\Security;

use App\Repository\LandlordOperatorRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;

/**
 * F7.1 — the operator's console session.
 *
 * The console keeps its own door: a cookie of its own (`sp_sess_landlord`,
 * host-only, never `ci_session`), signed with `APP_SECRET` and carrying the
 * operator id and an expiry — the same shape as the storefront's remembered
 * device, so no console row is ever written into a business database.
 *
 * Revocation is by the registry, not by the cookie: the operator row is re-read
 * on every request and an operator whose `status` is no longer 1 is refused,
 * exactly as `Landlord_Controller` did in CI3.
 */
final class LandlordSession
{
    public const COOKIE = 'sp_sess_landlord';

    /** 12 hours — the console session window CI3 used (`sess_expiration`). */
    private const LIFETIME = 43200;

    public function __construct(
        private readonly LandlordOperatorRepository $operators,
        #[Autowire('%env(APP_SECRET)%')] private readonly string $secret,
    ) {
    }

    /**
     * The signed-in operator, or null. A tampered, expired or unknown cookie is
     * "not signed in" — never an exception.
     *
     * @return array<string,mixed>|null the operator row, without password_hash
     */
    public function operator(Request $request): ?array
    {
        $parts = explode('.', (string) $request->cookies->get(self::COOKIE, ''));

        if (\count($parts) !== 3) {
            return null;
        }

        [$rawId, $rawExpiry, $signature] = $parts;
        $id = (int) $rawId;
        $until = (int) $rawExpiry;

        if ($id <= 0 || $until < time()) {
            return null;
        }

        if (!hash_equals($this->signature($id, $until), $signature)) {
            return null;
        }

        $operator = $this->operators->get($id);

        if ($operator === null || (int) $operator['status'] !== 1) {
            return null;
        }

        return $operator;
    }

    /**
     * @param array<string,mixed> $operator the row from `LandlordOperatorRepository::byEmail()`
     */
    public function issue(array $operator, Request $request): Cookie
    {
        $id = (int) $operator['id'];
        $until = time() + self::LIFETIME;

        return Cookie::create(
            self::COOKIE,
            $id . '.' . $until . '.' . $this->signature($id, $until),
            $until,
            '/',
            null,
            $request->isSecure(),
            true,
            false,
            Cookie::SAMESITE_LAX
        );
    }

    /** Sign out: the same cookie, already expired. */
    public function forget(Request $request): Cookie
    {
        return Cookie::create(
            self::COOKIE,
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

    private function signature(int $id, int $until): string
    {
        return hash_hmac('sha256', 'landlord:' . $id . '.' . $until, $this->secret);
    }
}
