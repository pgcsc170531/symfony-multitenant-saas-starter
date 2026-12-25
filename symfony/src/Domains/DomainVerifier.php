<?php

declare(strict_types=1);

namespace App\Domains;

use App\Repository\TenantDomainRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * 08 — does this hostname really point at us?
 *
 * The check is a comparison, not a guess: a CNAME must resolve to the business's
 * platform host (`<key>.<base>`), or an A record must resolve to an address the
 * platform host itself answers on. Anything else is reported in plain words the
 * owner reads on the screen (`CNAME points to …, not …`), never as "failed".
 */
final class DomainVerifier
{
    public function __construct(
        private readonly DnsResolver $dns,
        private readonly TenantDomainRepository $domains,
        private readonly TlsProbe $tls,
        #[Autowire('%env(SP_BASE_DOMAIN)%')] private readonly string $baseDomain,
        #[Autowire('%env(default:sp_tls_probe:SP_TLS_PROBE)%')] private readonly string $tlsProbe = '0',
    ) {
    }

    /** The hostname a business always has, and the point of comparison. */
    public function platformHost(string $tenantKey): string
    {
        return strtolower($tenantKey . '.' . trim($this->baseDomain, '.'));
    }

    /**
     * Look the domain up once.
     *
     * @param array<string,mixed> $domain a `tenant_domains` row
     *
     * @return array{ok:bool,error:?string,matched:?string,cname:list<string>,a:list<string>}
     */
    public function check(array $domain, string $tenantKey): array
    {
        $host = (string) $domain['host'];
        $expected = $this->platformHost($tenantKey);

        $seen = $this->dns->records($host);
        $cname = $seen['cname'] ?? [];
        $a = $seen['a'] ?? [];

        if (\in_array($expected, $cname, true)) {
            return ['ok' => true, 'error' => null, 'matched' => 'cname', 'cname' => $cname, 'a' => $a];
        }

        $platformIps = $this->dns->records($expected)['a'] ?? [];

        if ($platformIps !== [] && array_intersect($a, $platformIps) !== []) {
            return ['ok' => true, 'error' => null, 'matched' => 'a', 'cname' => $cname, 'a' => $a];
        }

        $error = match (true) {
            $cname !== [] => 'points_to:' . $cname[0],
            $a !== [] => 'other_ip:' . $a[0],
            default => 'not_found',
        };

        return ['ok' => false, 'error' => $error, 'matched' => null, 'cname' => $cname, 'a' => $a];
    }

    /**
     * Check one domain and record what was seen — the name first, then the
     * certificate (08 §6).
     *
     * The certificate is only looked at once the name answers, and only when
     * TLS probing is switched on (`SP_TLS_PROBE=1`): on a box that terminates
     * nothing, opening sockets on every run would be noise, not evidence.
     *
     * @param array<string,mixed> $domain
     *
     * @return array{ok:bool,error:?string,status:string,matched:?string,ssl:?string}
     */
    public function verify(array $domain, string $tenantKey, bool $dryRun = false): array
    {
        $result = $this->check($domain, $tenantKey);
        $status = (string) ($domain['status'] ?? 'pending');

        if (!$dryRun) {
            $status = $this->domains->markCheck((int) $domain['id'], $result['ok'], $result['error']);
        }

        $ssl = null;

        if (!$dryRun && $result['ok'] && $this->probesTls()) {
            // Caddy issues the certificate *because* the handshake arrived, so
            // a "no" here is normal on the first look and never a failure on
            // its own (see `markSsl`).
            $ssl = $this->domains->markSsl((int) $domain['id'], $this->tls->certificate((string) $domain['host'])['ok']);
        }

        return [
            'ok' => $result['ok'],
            'error' => $result['error'],
            'status' => $status,
            'matched' => $result['matched'],
            'ssl' => $ssl,
        ];
    }

    /** 08 §6 — is there a TLS terminator in front of this platform to look at? */
    public function probesTls(): bool
    {
        return \in_array(strtolower(trim($this->tlsProbe)), ['1', 'true', 'yes', 'on'], true);
    }

    /**
     * The cron entry: check everything that is due.
     *
     * @return array{checked:int,active:int,pending:int,failed:int,issued:int,lines:list<string>}
     */
    public function run(bool $dryRun = false, string $onlyHost = ''): array
    {
        $rows = $this->domains->dueForCheck();
        $onlyHost = strtolower(trim($onlyHost));
        $out = ['checked' => 0, 'active' => 0, 'pending' => 0, 'failed' => 0, 'issued' => 0, 'lines' => []];

        foreach ($rows as $row) {
            if ($onlyHost !== '' && (string) $row['host'] !== $onlyHost) {
                continue;
            }

            // The platform's own address (`<key>.<base>`) needs no check: it is
            // the point of comparison, covered by the wildcard certificate, and
            // marking it "failed" because its A record is not what a customer's
            // is would be a lie on the console.
            if ((string) $row['host'] === $this->platformHost((string) ($row['tenant_key'] ?? ''))) {
                continue;
            }

            $result = $this->verify($row, (string) $row['tenant_key'], $dryRun);
            $out['checked']++;

            if ($result['ssl'] === 'issued') {
                $out['issued']++;
            }

            if ($result['ok']) {
                $out['active']++;
            } elseif ($result['status'] === 'failed') {
                $out['failed']++;
            } else {
                $out['pending']++;
            }

            $out['lines'][] = sprintf(
                '%-34s %-12s %-8s %s',
                (string) $row['host'],
                $result['status'],
                (string) ($result['ssl'] ?? $row['ssl_status'] ?? ''),
                $result['ok'] ? 'ok (' . $result['matched'] . ')' : (string) $result['error']
            );
        }

        return $out;
    }
}
