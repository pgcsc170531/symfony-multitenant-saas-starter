<?php

declare(strict_types=1);

namespace App\Domains;

/**
 * The real resolver: `dns_get_record()` only — no shell, no `dig` on the path.
 *
 * A resolver failure is "not yet", never "failed": a temporary DNS error must
 * not take a working shop offline (08 §5).
 */
final class SystemDnsResolver implements DnsResolver
{
    /**
     * @return array{cname:list<string>,a:list<string>}
     */
    public function records(string $host): array
    {
        $host = strtolower(trim($host, " \t\n\r."));
        $cnames = [];
        $addresses = [];

        if ($host === '') {
            return ['cname' => $cnames, 'a' => $addresses];
        }

        // DNS_CNAME | DNS_A — the two methods a customer's DNS screen offers.
        $raw = @dns_get_record($host, \DNS_CNAME | \DNS_A);

        if (\is_array($raw)) {
            foreach ($raw as $record) {
                $type = (string) ($record['type'] ?? '');

                if ($type === 'CNAME') {
                    $target = strtolower(rtrim((string) ($record['target'] ?? ''), '.'));

                    if ($target !== '') {
                        $cnames[] = $target;
                    }
                }

                if ($type === 'A') {
                    $ip = (string) ($record['ip'] ?? '');

                    if ($ip !== '') {
                        $addresses[] = $ip;
                    }
                }
            }
        }

        // An A record is often only visible after following the CNAME; ask again
        // for the addresses of this host when the first answer had none.
        if ($cnames === [] && $addresses === []) {
            $resolved = @gethostbynamel($host);

            if (\is_array($resolved)) {
                foreach ($resolved as $ip) {
                    $addresses[] = (string) $ip;
                }
            }
        }

        return ['cname' => array_values(array_unique($cnames)), 'a' => array_values(array_unique($addresses))];
    }
}
