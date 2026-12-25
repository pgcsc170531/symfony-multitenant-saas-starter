<?php

declare(strict_types=1);

namespace App\Domains;

/**
 * The real probe: one TLS handshake on 443, then read the certificate that came
 * back.
 *
 * Verification is on (`verify_peer` + `verify_peer_name`), so a self-signed or
 * wrong-host certificate reads as "not issued yet" — which is exactly the
 * answer that matters: a customer's shop must never be announced as HTTPS-ready
 * on the strength of a certificate browsers would refuse.
 *
 * A failed handshake is **not** an error the app acts on: Caddy's on-demand TLS
 * issues the certificate *because* the first handshake asked for it, so the
 * first probe frequently fails and the second one succeeds. Nothing here
 * writes to the database — the caller decides what a "no" means.
 */
final class SystemTlsProbe implements TlsProbe
{
    private const TIMEOUT = 5;

    /**
     * @return array{ok:bool,error:?string,expires_at:?string,issuer:?string}
     */
    public function certificate(string $host): array
    {
        $host = strtolower(trim($host, " \t\n\r."));
        $fail = static fn (string $error): array => ['ok' => false, 'error' => $error, 'expires_at' => null, 'issuer' => null];

        if ($host === '' || !\function_exists('openssl_x509_parse')) {
            return $fail('no openssl');
        }

        $context = stream_context_create([
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'peer_name' => $host,
                'SNI_enabled' => true,
                'capture_peer_cert' => true,
            ],
        ]);

        $errno = 0;
        $errstr = '';
        $stream = @stream_socket_client(
            'ssl://' . $host . ':443',
            $errno,
            $errstr,
            self::TIMEOUT,
            \STREAM_CLIENT_CONNECT,
            $context
        );

        if ($stream === false) {
            return $fail($errstr !== '' ? mb_substr($errstr, 0, 200) : 'handshake failed');
        }

        $params = stream_context_get_params($stream);
        fclose($stream);

        $certificate = $params['options']['ssl']['peer_certificate'] ?? null;

        if ($certificate === null) {
            return $fail('no certificate');
        }

        $parsed = @openssl_x509_parse($certificate);

        if (!\is_array($parsed)) {
            return $fail('unreadable certificate');
        }

        return [
            'ok' => true,
            'error' => null,
            'expires_at' => isset($parsed['validTo_time_t']) ? date('Y-m-d H:i:s', (int) $parsed['validTo_time_t']) : null,
            'issuer' => (string) ($parsed['issuer']['O'] ?? $parsed['issuer']['CN'] ?? ''),
        ];
    }
}
