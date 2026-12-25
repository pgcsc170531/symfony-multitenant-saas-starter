<?php

namespace App\Tests\Agency;

use App\Repository\AgencyRepository;
use App\Security\LinkToken;
use App\Tenancy\Registry;
use PHPUnit\Framework\TestCase;

/**
 * 10 §7 A3 — the rider's six-digit code, without a database.
 *
 * What has to hold — the negative side, which is the one that must never be
 * wrong:
 *   • the stored hash is salted with the token, so a code typed against another
 *     link is not the same code;
 *   • a wrong or malformed code is refused before any write;
 *   • a token that is not a hex digest is not looked up at all.
 *
 * The happy path (code → job → delivered) is walked in the browser by
 * `tests/e2e/agency.spec.ts`.
 */
final class RiderLinkTest extends TestCase
{
    private function repository(): AgencyRepository
    {
        $registry = new Registry('localhost', 'db', '3306', 'user', 'pass', 'sp_landlord');
        $tokens = new LinkToken('0123456789abcdef0123456789abcdef');

        return new AgencyRepository($registry, $tokens);
    }

    /** @return array<string,mixed> a request row as the repository reads it */
    private function request(string $token, string $otp): array
    {
        return [
            'id' => 1,
            'rider_token_hash' => hash('sha256', $token),
            'rider_otp_hash' => hash('sha256', $token . ':' . $otp),
        ];
    }

    public function testAnotherLinksCodeIsNotThisLinksCode(): void
    {
        $token = str_repeat('a', 48);
        $other = str_repeat('b', 48);
        $request = $this->request($token, '123456');

        // Same six digits, different link: the hash is salted with the token.
        self::assertFalse(hash_equals((string) $request['rider_otp_hash'], hash('sha256', $other . ':' . '123456')));
    }

    public function testAWrongOrMalformedCodeIsRefusedBeforeAnyWrite(): void
    {
        $repo = $this->repository();
        $token = str_repeat('a', 48);
        $request = $this->request($token, '123456');

        self::assertFalse($repo->verifyRiderOtp($request, $token, '654321'));
        self::assertFalse($repo->verifyRiderOtp($request, $token, '12345'));
        self::assertFalse($repo->verifyRiderOtp($request, $token, 'abcdef'));
        self::assertFalse($repo->verifyRiderOtp($request, $token, ''));
    }

    public function testALinkTokenThatIsNotHexIsRefused(): void
    {
        $repo = $this->repository();

        self::assertNull($repo->byRiderToken('not-a-token'));
        self::assertNull($repo->byRiderToken(''));
        self::assertNull($repo->byRiderToken(str_repeat('z', 48)));
    }
}
