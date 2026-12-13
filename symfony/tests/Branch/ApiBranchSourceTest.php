<?php

namespace App\Tests\Branch;

use App\Branch\ApiBranchSource;
use App\Branch\Branch;
use App\Branch\BranchTransport;
use PHPUnit\Framework\TestCase;

/**
 * The report contract between the caller and a branch.
 *
 * These cases pin what "available" means: a branch is only usable when it
 * answers 200, with our envelope, contract 1, and its own tenant key. Everything
 * else is `unavailable` with a reason — never a silent zero
 * (docs/online/BRANCH_NETWORK.md §6.4).
 */
final class ApiBranchSourceTest extends TestCase
{
    private object $transport;

    /** @param array<string,array{status:int,body:string,error:?string}> $responses */
    private function source(array $responses): ApiBranchSource
    {
        $this->transport = new class($responses) implements BranchTransport {
            public array $sent = [];

            /** @param array<string,array{status:int,body:string,error:?string}> $responses */
            public function __construct(private readonly array $responses)
            {
            }

            public function send(array $requests, int $timeoutMs = 4000): array
            {
                $this->sent = $requests;
                $out = [];

                foreach ($requests as $request) {
                    $out[$request['id']] = $this->responses[$request['id']]
                        ?? ['status' => 0, 'body' => '', 'error' => 'Could not resolve host'];
                }

                return $out;
            }
        };

        return new ApiBranchSource($this->transport);
    }

    private function body(string $key = 'goruba'): string
    {
        return json_encode([
            'ok' => true,
            'message' => '',
            'data' => [
                'contract' => 1,
                'tenant' => ['key' => $key, 'name' => 'Goruba Branch'],
                'period' => ['from' => '2026-12-01', 'to' => '2026-12-13'],
                'timezone' => 'Africa/Lagos',
                'currency' => 'NGN',
                'generated_at' => '2026-12-13T11:31:02+01:00',
                'lines' => [[
                    'product_code' => 'DEMO001',
                    'product_name' => 'Demo Product',
                    'opening_qty' => 100,
                    'closing_qty' => 96,
                    'qty_sold' => 5,
                    'price' => '1500.00',
                    'amount' => '7500.00',
                ]],
                'totals' => [
                    'qty_sold' => 5,
                    'sales' => '7500.00',
                    'opening_qty' => 100,
                    'closing_qty' => 96,
                ],
            ],
        ], JSON_THROW_ON_ERROR);
    }

    public function testAValidAnswerIsParsed(): void
    {
        $branch = new Branch('goruba', 'Goruba Branch', 'https://goruba.example', 'tok');
        $result = $this->source(['goruba' => ['status' => 200, 'body' => $this->body(), 'error' => null]])
            ->reports([$branch], '2026-12-01', '2026-12-13')['goruba'];

        self::assertTrue($result['available']);
        self::assertSame('NGN', $result['currency']);
        self::assertSame(5.0, $result['totals']['qty_sold']);
        self::assertSame(7500.0, $result['totals']['sales']);
        self::assertSame(100.0, $result['totals']['opening_qty']);
        self::assertCount(1, $result['lines']);
        self::assertSame(1500.0, $result['lines'][0]['price']);
        self::assertSame(7500.0, $result['lines'][0]['amount']);
    }

    public function testATokenRejectionIsUnavailable(): void
    {
        $branch = new Branch('goruba', 'Goruba Branch', 'https://goruba.example', 'tok');
        $result = $this->source(['goruba' => ['status' => 401, 'body' => '', 'error' => null]])
            ->reports([$branch], '2026-12-01', '2026-12-13')['goruba'];

        self::assertFalse($result['available']);
        self::assertSame('token rejected', $result['reason']);
    }

    public function testATimeoutIsUnavailable(): void
    {
        $branch = new Branch('goruba', 'Goruba Branch', 'https://goruba.example', 'tok');
        $result = $this->source(['goruba' => ['status' => 0, 'body' => '', 'error' => 'Operation timed out after 4000 ms']])
            ->reports([$branch], '2026-12-01', '2026-12-13')['goruba'];

        self::assertFalse($result['available']);
        self::assertSame('timeout', $result['reason']);
    }

    public function testAnotherContractVersionIsUnavailable(): void
    {
        $branch = new Branch('goruba', 'Goruba Branch', 'https://goruba.example', 'tok');
        $body = json_decode($this->body(), true);
        $body['data']['contract'] = 2;

        $result = $this->source(['goruba' => ['status' => 200, 'body' => json_encode($body), 'error' => null]])
            ->reports([$branch], '2026-12-01', '2026-12-13')['goruba'];

        self::assertFalse($result['available']);
        self::assertSame('contract mismatch', $result['reason']);
    }

    public function testAnAnswerForAnotherTenantIsRefused(): void
    {
        $branch = new Branch('goruba', 'Goruba Branch', 'https://goruba.example', 'tok');
        $result = $this->source(['goruba' => ['status' => 200, 'body' => $this->body('jibia'), 'error' => null]])
            ->reports([$branch], '2026-12-01', '2026-12-13')['goruba'];

        self::assertFalse($result['available']);
        self::assertSame('wrong tenant', $result['reason']);
    }

    public function testABranchWithoutAnEndpointIsUnavailableWithoutACall(): void
    {
        $branch = new Branch('goruba', 'Goruba Branch');
        $result = $this->source([])->reports([$branch], '2026-12-01', '2026-12-13')['goruba'];

        self::assertFalse($result['available']);
        self::assertSame('no endpoint', $result['reason']);
    }

    public function testEveryBranchIsAskedInOneBatch(): void
    {
        $branches = [
            new Branch('goruba', 'Goruba Branch', 'https://goruba.example', 'a'),
            new Branch('jibia', 'Jibia Branch', 'https://jibia.example', 'b'),
        ];

        $source = $this->source([
            'goruba' => ['status' => 200, 'body' => $this->body('goruba'), 'error' => null],
            'jibia' => ['status' => 200, 'body' => $this->body('jibia'), 'error' => null],
        ]);

        $results = $source->reports($branches, '2026-12-01', '2026-12-13');

        self::assertTrue($results['goruba']['available']);
        self::assertTrue($results['jibia']['available']);
        self::assertCount(2, $this->transport->sent);
    }
}
