<?php

declare(strict_types=1);

namespace App\Domains;

/**
 * The DNS side of domain verification, behind one method so it can be stubbed.
 *
 * `SystemDnsResolver` is the only production implementation (`dns_get_record`),
 * and tests replace it with a fake: proving "the record points at us" must not
 * depend on a real zone somewhere on the internet.
 */
interface DnsResolver
{
    /**
     * @return array{cname:list<string>,a:list<string>} host names / addresses the resolver sees
     */
    public function records(string $host): array;
}
