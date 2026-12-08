<?php

namespace App\Http;

use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * CSRF for a stateless app — double submit, no session required.
 *
 * The Symfony app deliberately does not own a session yet (the CI3 contract does,
 * and two session writers corrupting a login is the one thing `03-TENANCY-DATA-
 * CUTOVER.md` §3 forbids). So the token lives in its own cookie AND is rendered
 * into the page; a write must send it back in `X-CSRF-Token` and both must match.
 *
 * A cross-site form post cannot read the cookie (it is HttpOnly and same-origin),
 * so it cannot produce the header — which is the whole point.
 */
final class Csrf
{
    public const COOKIE = 'sp_csrf';
    public const HEADER = 'X-CSRF-Token';

    /** The token for this response, issuing one when the visitor has none. */
    public function token(Request $request): string
    {
        $existing = (string) $request->cookies->get(self::COOKIE, '');

        if ($existing !== '' && preg_match('/^[a-f0-9]{64}$/', $existing) === 1) {
            return $existing;
        }

        return bin2hex(random_bytes(32));
    }

    /** Attach the cookie so the NEXT request can be validated. */
    public function attach(Response $response, string $token): Response
    {
        $response->headers->setCookie(Cookie::create(
            self::COOKIE,
            $token,
            time() + 43200,
            '/',
            null,
            false,   // secure: the LAN installs still run plain http
            true,    // httpOnly: JavaScript must never need to read it
            false,   // raw
            Cookie::SAMESITE_LAX
        ));

        return $response;
    }

    /** Refuse the request unless the header matches the cookie. */
    public function assert(Request $request): void
    {
        $cookie = (string) $request->cookies->get(self::COOKIE, '');
        $header = (string) $request->headers->get(self::HEADER, '');

        if ($cookie === '' || $header === '' || !hash_equals($cookie, $header)) {
            // 403 with a sentence that says what to DO. "You do not have
            // permission" would send the operator to their admin for nothing.
            throw new Refusal('Your session token expired. Reload the page and try again.', Json::FORBIDDEN);
        }
    }
}
