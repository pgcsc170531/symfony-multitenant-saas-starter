<?php

namespace App\Tests\Security;

use App\Security\LinkToken;
use PHPUnit\Framework\TestCase;

/**
 * The branch link token: reversible for the caller, hashable for the branch.
 */
final class LinkTokenTest extends TestCase
{
    private function token(?string $secret = null): LinkToken
    {
        return new LinkToken($secret ?? 'test-secret');
    }

    public function testATokenRoundTrips(): void
    {
        $tokens = $this->token();
        $plain = $tokens->generate();

        self::assertSame(43, \strlen($plain), '32 bytes, base64url without padding');

        $cipher = $tokens->encrypt($plain);

        self::assertNotSame($plain, $cipher);
        self::assertSame($plain, $tokens->decrypt($cipher));
        self::assertTrue($tokens->matches($plain, $cipher));
        self::assertFalse($tokens->matches($plain . 'x', $cipher));
    }

    public function testTheHashIsStableAndIsNotTheToken(): void
    {
        $tokens = $this->token();
        $plain = $tokens->generate();

        self::assertSame($tokens->hash($plain), hash('sha256', $plain));
        self::assertSame(64, \strlen($tokens->hash($plain)));
        self::assertNotSame($plain, $tokens->hash($plain));
    }

    public function testAnotherSecretCannotDecrypt(): void
    {
        $plain = $this->token('secret-a')->generate();
        $cipher = $this->token('secret-a')->encrypt($plain);

        self::assertNull($this->token('secret-b')->decrypt($cipher));
    }

    public function testATamperedCipherIsRefused(): void
    {
        $tokens = $this->token();
        $plain = $tokens->generate();
        $cipher = $tokens->encrypt($plain);

        $raw = base64_decode($cipher, true);
        self::assertIsString($raw);

        // Flip the last byte of the ciphertext: GCM must reject it.
        $raw[\strlen($raw) - 1] = \chr(\ord($raw[\strlen($raw) - 1]) ^ 0xFF);

        self::assertNull($tokens->decrypt(base64_encode($raw)));
    }
}
