<?php

declare(strict_types=1);

namespace App\Branch;

/**
 * How the report reaches a branch. One interface, two implementations:
 * `CurlBranchTransport` speaks HTTP; tests inject a fake.
 *
 * Requests are sent together so four branches answer in roughly one timeout, not
 * four (the legacy connected to them one after another).
 */
interface BranchTransport
{
    /**
     * @param  list<array{id:string,url:string,token:string}> $requests
     * @return array<string,array{status:int,body:string,error:?string}> keyed by id
     */
    public function send(array $requests, int $timeoutMs = 4000): array;
}
