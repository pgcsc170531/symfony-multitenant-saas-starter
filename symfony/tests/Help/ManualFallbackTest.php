<?php

namespace App\Tests\Help;

use App\Help\Manual;
use PHPUnit\Framework\TestCase;

/**
 * The English fallback in the in-app manual.
 *
 * Every business guide now exists in `en`, `fr` and `ar`, so the fallback can no
 * longer be reached through the UI. It must still work: a page added in English
 * and not yet translated has to open in English, flagged, rather than show an
 * empty screen. These tests pin that with a temporary pack.
 */
final class ManualFallbackTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/salepoint-manual-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/docs/manual/en/screens', 0777, true);
        mkdir($this->root . '/docs/manual/fr/screens', 0777, true);

        file_put_contents($this->root . '/docs/manual/en/screens/translated.md', <<<'MD'
            ---
            title: Translated Guide
            route: settings
            summary: An English page that also has a French one.
            ---

            # Translated Guide

            English body.
            MD);

        file_put_contents($this->root . '/docs/manual/fr/screens/translated.md', <<<'MD'
            ---
            title: Guide traduit
            route: settings
            summary: Une page qui existe aussi en anglais.
            ---

            # Guide traduit

            Corps français.
            MD);

        file_put_contents($this->root . '/docs/manual/en/screens/only-english.md', <<<'MD'
            ---
            title: Only English
            route: reports/sales_report
            summary: A page with no French translation yet.
            ---

            # Only English

            English body only.
            MD);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->root)) {
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST,
            );
            foreach ($files as $file) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
            rmdir($this->root);
        }
    }

    private function manual(): Manual
    {
        return new Manual($this->root, '');
    }

    public function test_a_page_with_a_translation_is_read_from_the_pack(): void
    {
        $pages = $this->manual()->index('french');

        self::assertArrayHasKey('translated', $pages);
        self::assertSame('Guide traduit', $pages['translated']['title']);
        self::assertArrayNotHasKey('fallback', $pages['translated']);
    }

    public function test_a_page_without_a_translation_falls_back_and_is_flagged(): void
    {
        $pages = $this->manual()->index('french');

        self::assertArrayHasKey('only-english', $pages);
        self::assertSame('Only English', $pages['only-english']['title']);
        self::assertSame(1, $pages['only-english']['fallback']);
    }

    public function test_english_is_never_a_fallback(): void
    {
        $pages = $this->manual()->index('english');

        self::assertArrayNotHasKey('fallback', $pages['only-english']);
        self::assertArrayNotHasKey('fallback', $pages['translated']);
    }

    public function test_a_pack_that_does_not_exist_is_served_in_english(): void
    {
        // 'arabic' has no folder here: the whole index must come from English, and
        // nothing is flagged as a fallback because the reader is on the source pack.
        $pages = $this->manual()->index('arabic');

        self::assertSame('en', $this->manual()->folder('arabic'));
        self::assertSame('Translated Guide', $pages['translated']['title']);
        self::assertArrayNotHasKey('fallback', $pages['only-english']);
    }

    public function test_the_route_index_finds_a_screen_through_its_route(): void
    {
        $manual = $this->manual();

        self::assertSame('translated', $manual->slugForRoute('settings', 'french'));
        self::assertSame('only-english', $manual->slugForRoute('reports/sales_report', 'french'));
        self::assertSame('index', $manual->slugForRoute('no/such/screen', 'french'));
    }
}
