<?php

namespace App\Tests\Domain;

use App\Domains\DnsResolver;
use App\Domains\DomainVerifier;
use App\Domains\TlsProbe;
use App\Repository\TenantDomainRepository;
use App\Tenancy\Registry;
use PHPUnit\Framework\TestCase;

/**
 * 08 — proving a custom domain points at us, without a real zone.
 *
 * Four verdicts, and each one is a way the verification goes wrong:
 *
 *   • the CNAME names the business's platform host → it answers;
 *   • an A record at the platform's address → it answers (the apex case);
 *   • a CNAME to somebody else → refused, WITH what it points at (the sentence
 *     the owner reads);
 *   • no record at all → "not yet", never "failed".
 */
final class DomainVerifierTest extends TestCase
{
    /** @param array<string,array{cname?:list<string>,a?:list<string>}> $map */
    private function verifier(array $map): DomainVerifier
    {
        $dns = new class($map) implements DnsResolver {
            /** @param array<string,array{cname?:list<string>,a?:list<string>}> $map */
            public function __construct(private array $map)
            {
            }

            public function records(string $host): array
            {
                return $this->map[$host] ?? ['cname' => [], 'a' => []];
            }
        };

        $registry = new Registry('localhost', 'db', '3306', 'user', 'pass', 'sp_landlord');
        $domains = new TenantDomainRepository($registry, 'localhost', 'app.localhost');

        // No TLS here: these tests are about the NAME answering (08 §5). The
        // certificate step has its own probe (08 §6) and its own test.
        $tls = new class implements TlsProbe {
            public function certificate(string $host): array
            {
                return ['ok' => false, 'error' => 'not probed in this test', 'expires_at' => null, 'issuer' => null];
            }
        };

        return new DomainVerifier($dns, $domains, $tls, 'localhost', '0');
    }

    /** @return array<string,mixed> */
    private function domain(string $host): array
    {
        return ['id' => 1, 'host' => $host, 'status' => 'pending', 'verify_method' => 'cname'];
    }

    public function testACnameToThePlatformHostAnswers(): void
    {
        $v = $this->verifier([
            'shop.example.com' => ['cname' => ['acme.localhost']],
        ]);

        $result = $v->check($this->domain('shop.example.com'), 'acme');

        self::assertTrue($result['ok']);
        self::assertSame('cname', $result['matched']);
    }

    public function testAnARecordAtThePlatformAddressAnswers(): void
    {
        $v = $this->verifier([
            'example.com' => ['a' => ['127.0.0.1']],
            'acme.localhost' => ['a' => ['127.0.0.1']],
        ]);

        $result = $v->check($this->domain('example.com'), 'acme');

        self::assertTrue($result['ok']);
        self::assertSame('a', $result['matched']);
    }

    public function testACnameToSomebodyElseIsRefusedWithWhatItPointsAt(): void
    {
        $v = $this->verifier([
            'shop.example.com' => ['cname' => ['parking.provider.net']],
        ]);

        $result = $v->check($this->domain('shop.example.com'), 'acme');

        self::assertFalse($result['ok']);
        self::assertSame('points_to:parking.provider.net', $result['error']);
    }

    public function testAnAddressThatIsNotThisServerIsRefused(): void
    {
        $v = $this->verifier([
            'shop.example.com' => ['a' => ['203.0.113.9']],
            'acme.localhost' => ['a' => ['127.0.0.1']],
        ]);

        $result = $v->check($this->domain('shop.example.com'), 'acme');

        self::assertFalse($result['ok']);
        self::assertSame('other_ip:203.0.113.9', $result['error']);
    }

    public function testNoRecordIsNotYet(): void
    {
        $v = $this->verifier([]);

        $result = $v->check($this->domain('shop.example.com'), 'acme');

        self::assertFalse($result['ok']);
        self::assertSame('not_found', $result['error']);
    }

    public function testThePlatformHostIsTheBusinessKeyUnderTheBaseDomain(): void
    {
        self::assertSame('acme.localhost', $this->verifier([])->platformHost('acme'));
    }
}
