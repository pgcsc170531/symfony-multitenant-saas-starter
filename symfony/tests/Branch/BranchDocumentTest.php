<?php

namespace App\Tests\Branch;

use App\Branch\BranchDocument;
use PHPUnit\Framework\TestCase;

/**
 * B3 — the transfer document contract (docs/online/BRANCH_NETWORK.md §6.2/§12.2).
 *
 * The parser is pure, so these cases pin the failure reasons without a database
 * or a network: wrong contract, wrong tenant, token rejection, timeout, and a
 * repeated/updated status answer.
 */
final class BranchDocumentTest extends TestCase
{
    private function envelope(array $data): string
    {
        return json_encode(['ok' => true, 'message' => '', 'data' => $data], JSON_THROW_ON_ERROR);
    }

    public function testAValidPullResponseIsParsed(): void
    {
        $parsed = BranchDocument::pullResponse([
            'status' => 200,
            'error' => null,
            'body' => $this->envelope([
                'contract' => 1,
                'documents' => [[
                    'contract' => 1,
                    'ref' => 'TRF-demo-0007',
                    'kind' => 'transfer',
                    'from' => ['key' => 'demo', 'name' => 'Demo Store'],
                    'to' => ['key' => 'acme'],
                    'issued_at' => '2026-12-13T10:02:00+01:00',
                    'currency' => 'NGN',
                    'lines' => [[
                        'product_code' => 'DEMO001',
                        'product_name' => 'Demo Product',
                        'qty_sent' => 12,
                        'unit_cost' => '1000.00',
                        'amount' => '12000.00',
                    ]],
                    'totals' => ['amount' => '12000.00'],
                ]],
                'next_since' => '2026-12-13 10:02:00|7',
            ]),
        ]);

        self::assertNull($parsed['error']);
        self::assertCount(1, $parsed['documents']);
        self::assertSame('TRF-demo-0007', $parsed['documents'][0]['ref']);
        self::assertSame('2026-12-13 10:02:00|7', $parsed['next_since']);
    }

    public function testTokenRejectionIsReported(): void
    {
        $parsed = BranchDocument::pullResponse(['status' => 401, 'error' => null, 'body' => '']);

        self::assertSame('token rejected', $parsed['error']);
        self::assertSame([], $parsed['documents']);
    }

    public function testTimeoutIsReportedAsTimeout(): void
    {
        $parsed = BranchDocument::pullResponse([
            'status' => 0,
            'error' => 'Operation timed out after 4000 ms',
            'body' => '',
        ]);

        self::assertSame('timeout', $parsed['error']);
    }

    public function testAnUnknownContractIsRefused(): void
    {
        $parsed = BranchDocument::pullResponse([
            'status' => 200,
            'error' => null,
            'body' => $this->envelope(['contract' => 2, 'documents' => []]),
        ]);

        self::assertSame('contract mismatch', $parsed['error']);
    }

    public function testATransferForAnotherTenantIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        BranchDocument::normaliseTransfer([
            'ref' => 'TRF-demo-0007',
            'kind' => 'transfer',
            'from' => ['key' => 'demo'],
            'to' => ['key' => 'acme'],
            'lines' => [],
        ], 'goruba');
    }

    public function testNormalisationFiltersInvalidLinesAndKeepsValuation(): void
    {
        $doc = BranchDocument::normaliseTransfer([
            'ref' => ' TRF-demo-0007 ',
            'kind' => 'transfer',
            'from' => ['key' => 'demo', 'name' => 'Demo Store'],
            'to' => ['key' => 'acme'],
            'status' => 'dispatched',
            'issued_at' => '2026-12-13T10:02:00+01:00',
            'lines' => [
                ['product_code' => 'DEMO001', 'product_name' => 'Demo Product', 'qty_sent' => 12, 'unit_cost' => '1000.00'],
                ['product_code' => '', 'qty_sent' => 5],
                ['product_code' => 'X', 'qty_sent' => 0],
            ],
        ], 'acme');

        self::assertSame('TRF-demo-0007', $doc['ref']);
        self::assertSame('demo', $doc['from_key']);
        self::assertSame('Demo Store', $doc['from_name']);
        self::assertCount(1, $doc['lines']);
        self::assertSame(12.0, $doc['lines'][0]['qty_sent']);
        self::assertSame(1000.0, $doc['lines'][0]['unit_cost']);
    }

    public function testAStatusAnswerNamesTheDocumentItIsFor(): void
    {
        $ok = BranchDocument::statusResponse([
            'status' => 200,
            'error' => null,
            'body' => $this->envelope(['ref' => 'TRF-demo-0007', 'status' => 'received', 'at' => '2026-12-13 11:00:00']),
        ], 'TRF-demo-0007');

        self::assertNull($ok['error']);
        self::assertSame('received', $ok['status']);

        $wrong = BranchDocument::statusResponse([
            'status' => 200,
            'error' => null,
            'body' => $this->envelope(['ref' => 'TRF-demo-9999', 'status' => 'received']),
        ], 'TRF-demo-0007');

        self::assertSame('wrong document', $wrong['error']);
    }

    public function testA404StatusMeansNotPulledYet(): void
    {
        $parsed = BranchDocument::statusResponse(['status' => 404, 'error' => null, 'body' => ''], 'TRF-demo-0007');

        self::assertNull($parsed['error']);
        self::assertNull($parsed['status']);
    }
}
