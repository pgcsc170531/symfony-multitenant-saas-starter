<?php

declare(strict_types=1);

namespace App\Branch;

/**
 * Pure parsers/validators for the GET document contract
 * (docs/online/BRANCH_NETWORK.md §6.2), kept free of I/O so they can be tested
 * without a database or a network.
 */
final class BranchDocument
{
    public const CONTRACT = 1;

    /**
     * @param  array{status:int,body:string,error:?string} $response
     * @return array{error:?string,documents:list<array<string,mixed>>,next_since:string}
     */
    public static function pullResponse(array $response): array
    {
        $transport = self::transportError($response);

        if ($transport['error'] !== null) {
            return ['error' => $transport['error'], 'documents' => [], 'next_since' => ''];
        }

        if ($transport['status'] === 401 || $transport['status'] === 403) {
            return ['error' => 'token rejected', 'documents' => [], 'next_since' => ''];
        }

        if ($transport['status'] === 404) {
            return ['error' => 'endpoint not found', 'documents' => [], 'next_since' => ''];
        }

        if ($transport['status'] >= 500) {
            return ['error' => 'branch error', 'documents' => [], 'next_since' => ''];
        }

        if ($transport['status'] !== 200) {
            return ['error' => 'HTTP ' . $transport['status'], 'documents' => [], 'next_since' => ''];
        }

        $payload = json_decode((string) $response['body'], true);

        if (!\is_array($payload) || ($payload['ok'] ?? false) !== true || !\is_array($payload['data'] ?? null)) {
            return ['error' => 'invalid answer', 'documents' => [], 'next_since' => ''];
        }

        $data = $payload['data'];

        if ((int) ($data['contract'] ?? 0) !== self::CONTRACT) {
            return ['error' => 'contract mismatch', 'documents' => [], 'next_since' => ''];
        }

        $documents = [];

        foreach ((array) ($data['documents'] ?? []) as $doc) {
            if (\is_array($doc)) {
                $documents[] = $doc;
            }
        }

        return [
            'error' => null,
            'documents' => $documents,
            'next_since' => (string) ($data['next_since'] ?? ''),
        ];
    }

    /**
     * @param  array{status:int,body:string,error:?string} $response
     * @return array{error:?string,status:?string,at:?string}
     */
    public static function statusResponse(array $response, string $ref): array
    {
        $transport = self::transportError($response);

        if ($transport['error'] !== null) {
            return ['error' => $transport['error'], 'status' => null, 'at' => null];
        }

        if ($transport['status'] === 401 || $transport['status'] === 403) {
            return ['error' => 'token rejected', 'status' => null, 'at' => null];
        }

        if ($transport['status'] === 404) {
            return ['error' => null, 'status' => null, 'at' => null];
        }

        if ($transport['status'] !== 200) {
            return ['error' => 'HTTP ' . $transport['status'], 'status' => null, 'at' => null];
        }

        $payload = json_decode((string) $response['body'], true);

        if (!\is_array($payload) || ($payload['ok'] ?? false) !== true || !\is_array($payload['data'] ?? null)) {
            return ['error' => 'invalid answer', 'status' => null, 'at' => null];
        }

        $data = $payload['data'];

        if ((string) ($data['ref'] ?? '') !== $ref) {
            return ['error' => 'wrong document', 'status' => null, 'at' => null];
        }

        return [
            'error' => null,
            'status' => isset($data['status']) ? (string) $data['status'] : null,
            'at' => isset($data['at']) ? (string) $data['at'] : null,
        ];
    }

    /**
     * A transfer document is only acceptable when it is for us and names its
     * sender. Returns the normalised facts; throws otherwise.
     *
     * @param  array<string,mixed> $doc
     * @return array{ref:string,from_key:string,from_name:string,status:string,issued_at:string,lines:list<array{product_code:string,product_name:string,qty_sent:float,unit_cost:float}>}
     */
    public static function normaliseTransfer(array $doc, string $myKey): array
    {
        $ref = trim((string) ($doc['ref'] ?? ''));
        $kind = (string) ($doc['kind'] ?? '');
        $from = \is_array($doc['from'] ?? null) ? $doc['from'] : [];
        $to = \is_array($doc['to'] ?? null) ? $doc['to'] : [];
        $fromKey = trim((string) ($from['key'] ?? ''));
        $toKey = trim((string) ($to['key'] ?? ''));

        if ($ref === '' || $kind !== 'transfer') {
            throw new \InvalidArgumentException('The document is not a transfer.');
        }

        if ($toKey !== $myKey) {
            throw new \InvalidArgumentException('The document is addressed to another business.');
        }

        if ($fromKey === '') {
            throw new \InvalidArgumentException('The document has no sender.');
        }

        $status = (string) ($doc['status'] ?? 'dispatched');
        $lines = [];

        foreach ((array) ($doc['lines'] ?? []) as $line) {
            if (!\is_array($line)) {
                continue;
            }

            $code = trim((string) ($line['product_code'] ?? ''));
            $qty = (float) ($line['qty_sent'] ?? 0);

            if ($code === '' || $qty <= 0) {
                continue;
            }

            $lines[] = [
                'product_code' => $code,
                'product_name' => (string) ($line['product_name'] ?? $code),
                'qty_sent' => $qty,
                'unit_cost' => (float) ($line['unit_cost'] ?? 0),
            ];
        }

        return [
            'ref' => $ref,
            'from_key' => $fromKey,
            'from_name' => trim((string) ($from['name'] ?? '')) ?: $fromKey,
            'status' => $status,
            'issued_at' => (string) ($doc['issued_at'] ?? ''),
            'lines' => $lines,
        ];
    }

    /**
     * @param  array{status:int,body:string,error:?string} $response
     * @return array{status:int,error:?string}
     */
    private static function transportError(array $response): array
    {
        $status = (int) ($response['status'] ?? 0);

        if (($response['error'] ?? null) !== null && $status === 0) {
            $error = strtolower((string) $response['error']);

            return [
                'status' => $status,
                'error' => str_contains($error, 'timed out') || str_contains($error, 'timeout')
                    ? 'timeout'
                    : 'unreachable',
            ];
        }

        return ['status' => $status, 'error' => null];
    }
}
