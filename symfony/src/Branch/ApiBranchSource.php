<?php

declare(strict_types=1);

namespace App\Branch;

/**
 * Production transport: `GET /api/branch/v1/report` on each branch tenant.
 *
 * The branch precomputes its own opening/closing stock and sold amounts; this
 * class only validates the contract and parses it. A branch that is offline,
 * rejects the token, answers another contract or names another tenant is
 * **unavailable** — never a silent zero (docs/online/BRANCH_NETWORK.md §6.4).
 */
final class ApiBranchSource
{
    public const CONTRACT = 1;

    public function __construct(private readonly BranchTransport $transport)
    {
    }

    /**
     * @param  list<Branch> $branches
     * @return array<string,array<string,mixed>> keyed by branch key
     */
    public function reports(array $branches, string $from, string $to): array
    {
        $requests = [];
        $out = [];
        $byKey = [];

        foreach ($branches as $branch) {
            $byKey[$branch->key] = $branch;

            if (!$branch->isRemote()) {
                $out[$branch->key] = ['available' => false, 'reason' => 'no endpoint'];

                continue;
            }

            $requests[] = [
                'id' => $branch->key,
                'url' => $this->url($branch, $from, $to),
                'token' => (string) $branch->token,
            ];
        }

        $responses = $this->transport->send($requests);

        foreach ($responses as $key => $response) {
            if (!isset($byKey[$key])) {
                continue;
            }

            $out[$key] = $this->parse($byKey[$key], $response);
        }

        foreach ($branches as $branch) {
            $out[$branch->key] ??= ['available' => false, 'reason' => 'unreachable'];
        }

        return $out;
    }

    /**
     * A cheap identity check used by Settings → Branches.
     *
     * @return array{ok:bool,reason?:string,name?:string,currency?:string}
     */
    public function ping(Branch $branch): array
    {
        if (!$branch->isRemote()) {
            return ['ok' => false, 'reason' => 'no endpoint'];
        }

        $responses = $this->transport->send([[
            'id' => $branch->key,
            'url' => rtrim((string) $branch->baseUrl, '/') . '/api/branch/v1/ping',
            'token' => (string) $branch->token,
        ]]);

        $response = $responses[$branch->key] ?? ['status' => 0, 'body' => '', 'error' => 'unreachable'];

        if (($response['error'] ?? null) !== null && ($response['status'] ?? 0) === 0) {
            $error = strtolower((string) $response['error']);

            return [
                'ok' => false,
                'reason' => str_contains($error, 'timed out') ? 'timeout' : 'unreachable',
            ];
        }

        $status = (int) ($response['status'] ?? 0);

        if ($status === 401 || $status === 403) {
            return ['ok' => false, 'reason' => 'token rejected'];
        }

        if ($status !== 200) {
            return ['ok' => false, 'reason' => 'HTTP ' . $status];
        }

        $payload = json_decode((string) ($response['body'] ?? ''), true);

        if (!\is_array($payload) || ($payload['ok'] ?? false) !== true || !\is_array($payload['data'] ?? null)) {
            return ['ok' => false, 'reason' => 'invalid answer'];
        }

        $data = $payload['data'];

        if ((int) ($data['contract'] ?? 0) !== self::CONTRACT) {
            return ['ok' => false, 'reason' => 'contract mismatch'];
        }

        if ((string) ($data['tenant_key'] ?? '') !== $branch->key) {
            return ['ok' => false, 'reason' => 'wrong tenant'];
        }

        return [
            'ok' => true,
            'name' => (string) ($data['name'] ?? ''),
            'currency' => (string) ($data['currency'] ?? ''),
        ];
    }

    private function url(Branch $branch, string $from, string $to): string
    {
        return rtrim((string) $branch->baseUrl, '/')
            . '/api/branch/v1/report?'
            . http_build_query(['from' => $from, 'to' => $to], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * @param array{status:int,body:string,error:?string} $response
     * @return array<string,mixed>
     */
    private function parse(Branch $branch, array $response): array
    {
        if (($response['error'] ?? null) !== null && ($response['status'] ?? 0) === 0) {
            $error = strtolower((string) $response['error']);

            return [
                'available' => false,
                'reason' => str_contains($error, 'timed out')
                    || str_contains($error, 'timeout')
                    || str_contains($error, 'operation timed out')
                    ? 'timeout'
                    : 'unreachable',
            ];
        }

        $status = (int) ($response['status'] ?? 0);

        if ($status === 401 || $status === 403) {
            return ['available' => false, 'reason' => 'token rejected'];
        }

        if ($status === 404) {
            return ['available' => false, 'reason' => 'endpoint not found'];
        }

        if ($status >= 500) {
            return ['available' => false, 'reason' => 'branch error'];
        }

        if ($status !== 200) {
            return ['available' => false, 'reason' => 'HTTP ' . $status];
        }

        $payload = json_decode((string) ($response['body'] ?? ''), true);

        if (!\is_array($payload) || ($payload['ok'] ?? false) !== true || !\is_array($payload['data'] ?? null)) {
            return ['available' => false, 'reason' => 'invalid answer'];
        }

        $data = $payload['data'];

        if ((int) ($data['contract'] ?? 0) !== self::CONTRACT) {
            return ['available' => false, 'reason' => 'contract mismatch'];
        }

        // The token identifies a link; the answer must name the branch it was
        // asked about. A misrouted answer is worse than an unavailable one.
        if ((string) ($data['tenant']['key'] ?? '') !== $branch->key) {
            return ['available' => false, 'reason' => 'wrong tenant'];
        }

        $lines = [];

        foreach ((array) ($data['lines'] ?? []) as $line) {
            if (!\is_array($line)) {
                continue;
            }

            $qty = (float) ($line['qty_sold'] ?? 0);
            $amount = (float) ($line['amount'] ?? 0);

            $lines[] = [
                'product_code' => (string) ($line['product_code'] ?? ''),
                'product_name' => (string) ($line['product_name'] ?? ''),
                'opening_qty' => (float) ($line['opening_qty'] ?? 0),
                'closing_qty' => (float) ($line['closing_qty'] ?? 0),
                'qty_sold' => $qty,
                'price' => $qty > 0 ? $amount / $qty : 0.0,
                'amount' => $amount,
            ];
        }

        $totals = (array) ($data['totals'] ?? []);

        return [
            'available' => true,
            'currency' => (string) ($data['currency'] ?? ''),
            'timezone' => (string) ($data['timezone'] ?? ''),
            'generated_at' => (string) ($data['generated_at'] ?? ''),
            'lines' => $lines,
            'totals' => [
                'qty_sold' => (float) ($totals['qty_sold'] ?? 0),
                'sales' => (float) ($totals['sales'] ?? 0),
                'opening_qty' => (float) ($totals['opening_qty'] ?? 0),
                'closing_qty' => (float) ($totals['closing_qty'] ?? 0),
            ],
        ];
    }
}
