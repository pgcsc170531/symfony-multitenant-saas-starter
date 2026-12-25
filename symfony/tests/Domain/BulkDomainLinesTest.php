<?php

declare(strict_types=1);

namespace App\Tests\Domain;

use App\Domains\BulkDomainLines;
use PHPUnit\Framework\TestCase;

/**
 * 08 §7 (D3) — what an operator pasted, read as rows.
 *
 * The list arrives from a spreadsheet, a support ticket or a mailbox, so the
 * reader is generous about *shape* — either order, any separator, a pasted URL —
 * and strict about *meaning*: a line with no business key is reported back, not
 * attached to whoever the hostname resembles.
 */
final class BulkDomainLinesTest extends TestCase
{
    /** @return list<array{host:string,tenant_key:string,error:?string}> */
    private function parse(string $text): array
    {
        return array_map(
            static fn (array $row): array => [
                'host' => $row['host'],
                'tenant_key' => $row['tenant_key'],
                'error' => $row['error'],
            ],
            BulkDomainLines::parse($text)
        );
    }

    public function testHostThenKeyOnOneLine(): void
    {
        self::assertSame(
            [['host' => 'shopx.com', 'tenant_key' => 'shopx', 'error' => null]],
            $this->parse('shopx.com shopx')
        );
    }

    public function testKeyThenHostIsTheSameInstruction(): void
    {
        self::assertSame(
            $this->parse('shopx.com  shopx'),
            $this->parse('shopx  shopx.com')
        );
    }

    public function testTabCommaAndSemicolonAreAllSeparators(): void
    {
        $rows = $this->parse("a.com\tshopa\nb.com, shopb\nc.com;shopc");

        self::assertSame(['a.com', 'b.com', 'c.com'], array_column($rows, 'host'));
        self::assertSame(['shopa', 'shopb', 'shopc'], array_column($rows, 'tenant_key'));
        self::assertSame([null, null, null], array_column($rows, 'error'));
    }

    public function testAPastedLinkIsUnderstood(): void
    {
        $rows = $this->parse('https://shopx.com/landing?x=1  shopx');

        self::assertSame('shopx.com', $rows[0]['host']);
        self::assertNull($rows[0]['error']);
    }

    public function testBlanksAndCommentsAreNotRows(): void
    {
        $rows = $this->parse("\n# a header the operator left in\n\nshopx.com shopx\n// another\n");

        self::assertCount(1, $rows);
        self::assertSame('shopx.com', $rows[0]['host']);
    }

    public function testAHostWithNoBusinessIsReportedNotGuessed(): void
    {
        $rows = $this->parse("shopx.com\n\nshopx.com  shopx");

        self::assertSame('no_key', $rows[0]['error']);
        self::assertSame('shopx.com', $rows[1]['host']);

        // The reported line keeps its place in the textarea, so the operator can
        // find it: line 1 is the bad one, the good one is line 3.
        self::assertSame([1, 3], array_column(BulkDomainLines::parse("shopx.com\n\nshopx.com  shopx"), 'line'));
    }

    public function testSomethingThatIsNotAHostnameIsReportedAsSuch(): void
    {
        $rows = $this->parse("not_a_host  shopx\nlocalhost  shopx");

        self::assertSame('bad_host', $rows[0]['error']);
        self::assertSame('bad_host', $rows[1]['error'], 'a single label is not a domain a customer owns');
    }

    public function testAKeyThatIsNotAKeyIsReported(): void
    {
        $rows = $this->parse("shopx.com  Shop_1!");

        self::assertSame('shopx.com', $rows[0]['host']);
        self::assertSame('bad_key', $rows[0]['error']);
    }

    public function testAThirdColumnIsRefusedRatherThanGuessed(): void
    {
        // "shopx.com  not a key" is three words: attaching to `not` because it
        // came second would be a silent, wrong attach.
        $rows = $this->parse("shopx.com  not a key");

        self::assertSame('bad_line', $rows[0]['error']);
    }

    public function testAnEmptyPasteIsNoRows(): void
    {
        self::assertSame([], BulkDomainLines::parse("   \n\n# nothing here\n"));
    }
}
