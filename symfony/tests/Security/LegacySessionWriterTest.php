<?php

namespace App\Tests\Security;

use App\Security\Ci3SessionBridge;
use App\Security\LegacySessionWriter;
use PHPUnit\Framework\TestCase;

/**
 * The contract between the one writer and the read-only bridge.
 *
 * The expected string below is copied from a REAL row in `sp_demo.ci_sessions`,
 * produced by CodeIgniter itself:
 *
 *   __ci_last_regenerate|i:1796807735;sessionid|s:3:"pos";user_id|s:1:"1";
 *   user_email|s:21:"admin@salepoint.local";user_role|s:1:"1";user_outlet|s:1:"1";
 *
 * If this test ever needs the expected value changed, the login has stopped
 * being readable by the legacy app — which is the whole point of F0.1.
 */
final class LegacySessionWriterTest extends TestCase
{
    /** @return array<string,mixed> */
    private function row(): array
    {
        return [
            '__ci_last_regenerate' => 1796807735,
            'sessionid' => 'pos',
            'user_id' => '1',
            'user_email' => 'admin@salepoint.local',
            'user_role' => '1',
            'user_outlet' => '1',
            'site_lang' => 'english',
        ];
    }

    public function testTheEncodingMatchesARealCi3Row(): void
    {
        self::assertSame(
            '__ci_last_regenerate|i:1796807735;'
            . 'sessionid|s:3:"pos";'
            . 'user_id|s:1:"1";'
            . 'user_email|s:21:"admin@salepoint.local";'
            . 'user_role|s:1:"1";'
            . 'user_outlet|s:1:"1";'
            . 'site_lang|s:7:"english";',
            LegacySessionWriter::encode($this->row())
        );
    }

    public function testTheBridgeReadsWhatTheWriterWrites(): void
    {
        $parsed = Ci3SessionBridge::parseCi3(LegacySessionWriter::encode($this->row()));

        self::assertSame(1796807735, $parsed['__ci_last_regenerate']);
        self::assertSame('pos', $parsed['sessionid']);
        self::assertSame('1', $parsed['user_id']);
        self::assertSame('admin@salepoint.local', $parsed['user_email']);
        self::assertSame('1', $parsed['user_role']);
        self::assertSame('1', $parsed['user_outlet']);
        self::assertSame('english', $parsed['site_lang']);
    }

    /**
     * The legacy code stores every session value as a string. A future refactor
     * that writes an int would still parse, but it would change the bytes CI3
     * sees — pin the types rather than rely on CI3 being forgiving.
     */
    public function testValuesAreSerialisedAsStrings(): void
    {
        $encoded = LegacySessionWriter::encode([
            'user_id' => '46',
            'user_role' => '2',
            'user_outlet' => '3',
        ]);

        self::assertSame('user_id|s:2:"46";user_role|s:1:"2";user_outlet|s:1:"3";', $encoded);
    }
}
