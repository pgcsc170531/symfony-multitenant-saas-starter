<?php

namespace App\Http;

use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * The one JSON envelope of the whole application.
 *
 * docs/migration/01-CONVENTIONS.md §2:
 *
 *   { ok, message, data, meta, errors, redirect }
 *
 * Every endpoint returns this — success, validation failure, permission
 * refusal, 404, 500. The legacy `api_helper.php` (`api_response`) is the same
 * idea; this class is its replacement, and `meta.trace` replaces the habit of
 * printing a PHP notice into the response.
 */
final class Json
{
    public const OK = 200;
    public const CREATED = 201;
    public const BAD_REQUEST = 400;
    public const UNAUTHENTICATED = 401;
    public const FORBIDDEN = 403;
    public const NOT_FOUND = 404;
    public const CONFLICT = 409;
    public const TOO_MANY = 429;
    public const INVALID = 422;
    public const SERVER_ERROR = 500;
    public const UNAVAILABLE = 503;

    /**
     * @param mixed                $data    payload (array/object/scalar/null)
     * @param array<string,string> $errors  field => message (validation)
     * @param array<string,mixed>  $meta    extras (page, total, trace)
     */
    public static function ok(
        mixed $data = null,
        string $message = '',
        array $meta = [],
        ?string $redirect = null,
        int $status = self::OK
    ): JsonResponse {
        return self::respond(true, $message, $data, $meta, [], $redirect, $status);
    }

    /**
     * @param array<string,string> $errors
     * @param array<string,mixed>  $meta
     */
    public static function fail(
        string $message,
        array $errors = [],
        int $status = self::BAD_REQUEST,
        array $meta = []
    ): JsonResponse {
        return self::respond(false, $message, null, $meta, $errors, null, $status);
    }

    /**
     * @param array<string,mixed>  $meta
     * @param array<string,string> $errors
     */
    private static function respond(
        bool $ok,
        string $message,
        mixed $data,
        array $meta,
        array $errors,
        ?string $redirect,
        int $status
    ): JsonResponse {
        return new JsonResponse([
            'ok' => $ok,
            // Legacy alias (`success`): the existing offline POS engine
            // (assets/js/pos-offline.js) reads `success`/`data`, so both names
            // travel together while the two applications share the database.
            'success' => $ok,
            // A message is never empty in a failure: an error toast that says
            // nothing is indistinguishable from a bug (docs 01 §5).
            'message' => $message !== '' ? $message : ($ok ? '' : self::fallback($status)),
            'data' => $data,
            'meta' => (object) $meta,
            'errors' => (object) $errors,
            'redirect' => $redirect,
        ], $status, [], false);
    }

    private static function fallback(int $status): string
    {
        return match ($status) {
            self::UNAUTHENTICATED => 'Your session has expired. Sign in again and repeat the last action.',
            self::FORBIDDEN => 'Your account is not allowed to do this.',
            self::NOT_FOUND => 'That record no longer exists. Reload the page to see the current list.',
            self::CONFLICT => 'Someone else changed this record while you were editing it.',
            self::TOO_MANY => 'Too many attempts in a short time. Wait a moment and try again.',
            self::UNAVAILABLE => 'The platform is not reachable right now. Nothing was saved.',
            default => 'The action did not complete. Try again, and if it repeats, tell support the time it happened.',
        };
    }
}
