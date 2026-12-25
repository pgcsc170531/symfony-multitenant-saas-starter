<?php

declare(strict_types=1);

namespace App\Domains;

/**
 * 08 §6 — "does this hostname already have a working certificate?"
 *
 * The certificate itself is issued by whatever terminates TLS (Caddy on demand
 * from `GET /api/domains/allowed`, or certbot in a deployment job). The
 * application cannot issue one, so all it can do is *look*: open a TLS
 * handshake, read the certificate that came back, and check that it is valid
 * for this exact hostname.
 *
 * The interface exists so a test can answer "issued" without a socket.
 */
interface TlsProbe
{
    /**
     * @return array{ok:bool,error:?string,expires_at:?string,issuer:?string}
     */
    public function certificate(string $host): array;
}
