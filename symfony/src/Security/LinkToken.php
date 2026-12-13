<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * The per-link bearer token shared by two tenants (docs/online/BRANCH_NETWORK.md §7).
 *
 * Only a **hash** is stored for lookup (the branch validates the incoming token),
 * and a reversible copy (AES-256-GCM, key derived from APP_SECRET) is stored for
 * the parent to send. The plaintext token is never written to a log, a URL or a
 * browser cookie.
 */
final class LinkToken
{
    public function __construct(
        #[Autowire('%kernel.secret%')] private readonly string $secret,
    ) {
    }

    /** 32 random bytes, URL-safe, no padding. */
    public function generate(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    /** The branch-side lookup value. */
    public function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public function encrypt(string $token): string
    {
        $iv = random_bytes(12);
        $tag = '';

        $cipher = openssl_encrypt(
            $token,
            'aes-256-gcm',
            $this->key(),
            OPENSSL_RAW_DATA,
            $iv,
            $tag
        );

        if ($cipher === false) {
            throw new \RuntimeException('Could not encrypt the branch link token.');
        }

        return base64_encode($iv . $tag . $cipher);
    }

    public function decrypt(string $payload): ?string
    {
        $raw = base64_decode($payload, true);

        if ($raw === false || \strlen($raw) < 29) {
            return null;
        }

        $plain = openssl_decrypt(
            substr($raw, 28),
            'aes-256-gcm',
            $this->key(),
            OPENSSL_RAW_DATA,
            substr($raw, 0, 12),
            substr($raw, 12, 16)
        );

        return $plain === false ? null : $plain;
    }

    public function matches(string $presented, string $cipher): bool
    {
        $token = $this->decrypt($cipher);

        return $token !== null && hash_equals($token, $presented);
    }

    private function key(): string
    {
        // A domain-separated key: the same secret used for CSRF/cookies cannot be
        // used to decrypt a link token, and vice versa.
        return hash('sha256', 'branch-link|' . $this->secret, true);
    }
}
