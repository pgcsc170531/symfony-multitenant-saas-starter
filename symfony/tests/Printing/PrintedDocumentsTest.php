<?php

declare(strict_types=1);

namespace App\Tests\Printing;

use App\Export\PdfWriter;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * F8.1 — every printed document renders, and renders the same as yesterday.
 *
 * `Printing/DailyReportPdfTest` and `SalesSlipPdfTest` check what the two sheets
 * *say*; this one is the sweep the retirement gate asks for (00-PLAN.md §7): no
 * print view may start throwing, lose its placeholders or silently change.
 *
 * How it works without a kernel or a database:
 *   • every `templates/**` file whose name says it prints (`print*`, `receipt`,
 *     `*slip*`) is discovered — a NEW print view is covered by being added, no
 *     list to remember;
 *   • a fixture is built from the template itself: the `t.*` keys it asks for,
 *     the collections it loops over, and a value per path it prints. The point
 *     is not realistic data, it is the same data every run;
 *   • the HTML is normalised (whitespace collapsed, numbers kept) and the PDF
 *     is normalised the same way (mPDF stamps a creation date into the file, so
 *     only the date is replaced) — both hashed against a snapshot in
 *     `tests/Printing/snapshots/`.
 *
 * Refresh the snapshots after an intended change with `PRINT_SNAPSHOTS=1`, and
 * read the diff — a changed hash is a changed piece of paper a customer holds.
 */
final class PrintedDocumentsTest extends TestCase
{
    /** Twig identifiers that are language, not variables. */
    private const KEYWORDS = [
        'loop', 'true', 'false', 'null', 'none', 'and', 'or', 'not', 'if', 'else', 'elseif',
        'in', 'is', 'defined', 'empty', 'even', 'odd', 'sameas', 'iterable', 'matches', 'starts',
        'with', 'ends', 'divisible', 'by', 'number_format', 'raw', 'e', 'escape', 'default',
        'length', 'upper', 'lower', 'trim', 'abs', 'round', 'join', 'slice', 'date', 'nl2br',
        'replace', 'split', 'first', 'last', 'reverse', 'sort', 'keys', 'values', 'merge',
        'json_encode', 'striptags', 'format', 'number_format', 'int', 'float',
    ];

    /** The two documents the application itself writes as a PDF. */
    private const PDF_TEMPLATES = [
        'dailyreport/pdf.html.twig',
        'dailyreport/sales_slip_pdf.html.twig',
    ];

    private Environment $twig;

    protected function setUp(): void
    {
        $this->twig = new Environment(new FilesystemLoader(__DIR__ . '/../../templates'), [
            'autoescape' => 'html',
            'strict_variables' => false,
        ]);
    }

    /** @return list<string> every print template, relative to `templates/` */
    private function templates(): array
    {
        $out = [];

        foreach ((array) glob(__DIR__ . '/../../templates/*/*.twig') as $file) {
            $name = basename($file);

            if (preg_match('/print|receipt|slip/i', $name) === 1) {
                $out[] = basename(\dirname($file)) . '/' . $name;
            }
        }

        sort($out);

        return $out;
    }

    public function testEveryPrintViewIsDiscoveredAndThereAreSeveral(): void
    {
        $found = $this->templates();

        // A sweep that finds nothing passes for the wrong reason.
        self::assertGreaterThanOrEqual(10, \count($found), 'print views went missing from templates/');
        self::assertContains('pos/receipt.html.twig', $found);
    }

    public function testEveryPrintViewRendersAndMatchesItsSnapshot(): void
    {
        foreach ($this->templates() as $template) {
            $fixture = $this->fixtureFor($template);
            $html = $this->twig->render($template, $fixture);

            // A rendered document has no Twig left in it, and is not a blank
            // page: mPDF happily prints an empty sheet, and nobody would notice
            // until a customer got one.
            self::assertStringNotContainsString('{{', $html, $template . ' kept a placeholder');
            self::assertStringNotContainsString('{%', $html, $template . ' kept a tag');
            self::assertGreaterThan(200, \strlen(trim(strip_tags($html))), $template . ' printed nearly nothing');

            $hashes = ['html' => hash('sha256', $this->normaliseHtml($html)), 'pdf' => ''];

            // Only two sheets are written by the app itself (DailyReportController
            // → PdfWriter). Every other print view is a window the browser
            // prints, and mPDF is right to refuse one that declares its own
            // `@page { size: 90mm auto }` — so those carry the HTML hash and no
            // PDF claim.
            if (\in_array($template, self::PDF_TEMPLATES, true)) {
                try {
                    $pdf = (new PdfWriter())->bytes($html);
                } catch (\Throwable $e) {
                    self::fail($template . ': the PDF could not be written — ' . $e->getMessage());
                }

                $hashes['pdf'] = hash('sha256', $this->normalisePdf($pdf));
            }

            $this->assertSnapshot($template, $hashes);
        }
    }

    /* ------------------------------------------------------------------ fixtures */

    /**
     * A fixture built out of the template's own expressions: every `t.key` it
     * prints, one row per `{% for %}` collection, and a value per path.
     *
     * @return array<string,mixed>
     */
    private function fixtureFor(string $template): array
    {
        $source = $this->twig->getLoader()->getSourceContext($template)->getCode();
        $t = [];
        $vars = [];
        $lists = [];
        $loopVars = [];

        // The collections: `{% for row in rows %}` — the row, and what it is.
        if (preg_match_all('/\{%-?\s*for\s+([a-zA-Z_]\w*)\s+in\s+([a-zA-Z_][\w.]*)\s*-?%\}/', $source, $loops, \PREG_SET_ORDER) > 0) {
            foreach ($loops as $loop) {
                $lists[] = $loop[2];
                $loopVars[$loop[1]] = true;
            }
        }

        foreach ($this->expressionBlocks($source) as $expr) {
            // `{{ t['key'] }}` as well as `{{ t.key }}` — both spellings are used.
            if (preg_match_all('/\bt\[\s*[\'"]([a-z0-9_]+)[\'"]\s*\]/i', $expr, $subscripts) > 0) {
                foreach ($subscripts[1] as $key) {
                    $t[$key] = $key;
                }
            }

            // Arithmetic in the expression (`open_qty + 0`, `page - 1`,
            // `subtotal * -1`): every value in the block is a number, because a
            // string plus zero is a fatal, not a print.
            $numeric = preg_match('/[a-z0-9_\)\]]\s*[+*\/-]\s*[-0-9(\[a-z_]/i', $expr) === 1;

            foreach ($this->paths($expr) as $path) {
                $parts = explode('.', $path);
                $head = $parts[0];

                if ($head === 't' && isset($parts[1])) {
                    $t[$parts[1]] = $parts[1];

                    continue;
                }

                if (\in_array($head, self::KEYWORDS, true) || isset($loopVars[$head])) {
                    continue;
                }

                if (\in_array($head, $lists, true)) {
                    continue;
                }

                // An image URL or a data URI in a fixture is a picture mPDF
                // cannot decode — the fixture says "no picture", which is what
                // a shop with no logo uploads anyway.
                $value = match (true) {
                    $numeric || $this->isFormatted($expr, $path) => 1234.5,
                    // An image URL in a fixture is a picture mPDF cannot decode;
                    // "no picture" is what a shop with no logo uploads anyway.
                    preg_match('/logo|qr|image|photo|barcode|img/i', $path) === 1 => '',
                    // A colour, not a word: an empty border colour makes mPDF warn.
                    preg_match('/accent|colou?r/i', $path) === 1 => '#0F766E',
                    default => 'example',
                };

                $this->setPath($vars, $parts, $value);
            }
        }

        foreach ($lists as $list) {
            $item = [];

            if (preg_match_all(
                '/\{%-?\s*for\s+([a-zA-Z_]\w*)\s+in\s+' . preg_quote($list, '/') . '\s*-?%\}(.*?)\{%-?\s*endfor\s*-?%\}/s',
                $source,
                $blocks,
                \PREG_SET_ORDER
            ) > 0) {
                foreach ($blocks as $block) {
                    $loopVar = $block[1];

                    foreach ($this->expressionBlocks($block[2]) as $expr) {
                        $numeric = preg_match('/[a-z0-9_\)\]]\s*[+*\/-]\s*[-0-9(\[a-z_]/i', $expr) === 1;

                        foreach ($this->paths($expr) as $path) {
                            $parts = explode('.', $path);

                            if ($parts[0] === $loopVar && isset($parts[1])) {
                                $this->setPath($item, array_slice($parts, 1), $numeric ? 2 : 'a');
                            }
                        }
                    }
                }
            }

            $this->setPath($vars, explode('.', $list), [$item]);
        }

        // Twig sends the language and the direction on every document.
        $vars['t'] = $t + ($vars['t'] ?? []);
        $vars['lang'] = $vars['lang'] ?? 'english';
        $vars['locale'] = $vars['locale'] ?? 'english';

        // A printed report stamps the day it was printed (`{{ date|date('d M Y') }}`).
        // Left to the clock, every one of these snapshots would fail at midnight
        // — the hash is the document, so the day is part of the fixture. Noon,
        // so a machine an hour either side of UTC still prints the same date.
        // (`date` is in KEYWORDS as Twig's own filter name, which is why the
        // path walk never set it.)
        $vars['date'] = $vars['date'] ?? '2026-01-15 12:00:00';

        return $vars;
    }

    /**
     * The Twig expressions of a piece of source: what is between `{{` and `}}`.
     *
     * The tags are dropped, not the attributes: a print template writes half its
     * variables inside `style="…"` and `class="…"`.
     *
     * @return list<string>
     */
    private function expressionBlocks(string $source): array
    {
        preg_match_all('/\{\{(.*?)\}\}/s', $source, $prints);
        // `{% set total = a + b %}` is arithmetic too, and its result is printed
        // a line later — refusing to look at it makes `0 + 'a'` a fatal.
        preg_match_all('/\{%-?\s*set\s+\w+\s*=\s*(.*?)\s*-?%\}/s', $source, $sets);

        return array_values(array_merge($prints[1] ?? [], $sets[1] ?? []));
    }

    /**
     * Every `a.b.c` path printed in one expression.
     *
     * @return list<string>
     */
    private function paths(string $expr): array
    {
        // Drop quoted strings first: "a.b" inside a sentence is not a variable.
        $clean = (string) preg_replace('/\'[^\']*\'|"[^"]*"/', ' ', $expr);
        $out = [];

        if (preg_match_all('/([a-zA-Z_][\w]*(?:\.[a-zA-Z_][\w]*)*)/', $clean, $hits) > 0) {
            foreach ($hits[1] as $path) {
                $out[$path] = true;
            }
        }

        return array_keys($out);
    }

    /** Is this path passed through `number_format` in that expression? */
    private function isFormatted(string $expr, string $path): bool
    {
        return preg_match('/' . preg_quote($path, '/') . '\s*\|\s*number_format/', $expr) === 1;
    }

    /** @param array<string,mixed> $into */
    private function setPath(array &$into, array $parts, mixed $value): void
    {
        $ref = &$into;

        foreach ($parts as $index => $part) {
            if ($index === \count($parts) - 1) {
                $ref[$part] = $value;
            } else {
                if (!isset($ref[$part]) || !\is_array($ref[$part])) {
                    $ref[$part] = [];
                }

                $ref = &$ref[$part];
            }
        }

        unset($ref);
    }

    /* ---------------------------------------------------------------- snapshots */

    private function normaliseHtml(string $html): string
    {
        // Collapse runs of whitespace: indentation is not part of the paper.
        return trim((string) preg_replace('/\s+/', ' ', $html));
    }

    private function normalisePdf(string $pdf): string
    {
        // mPDF stamps the moment of printing into the file; the rest is the
        // document.
        $pdf = (string) preg_replace('/\(D:\d{14}[^)]*\)/', '(D:FIXED)', $pdf);
        $pdf = (string) preg_replace('/\/CreationDate\s*\([^)]*\)/', '/CreationDate (D:FIXED)', $pdf);
        $pdf = (string) preg_replace('/\/ModDate\s*\([^)]*\)/', '/ModDate (D:FIXED)', $pdf);

        // The trailer id is a random token per write.
        $pdf = (string) preg_replace('/\/ID\s*\[[^\]]*\]/', '/ID [FIXED]', $pdf);

        return $pdf;
    }

    /**
     * Compare this run's two hashes with the committed snapshot, or write it
     * when the change is intended (`PRINT_SNAPSHOTS=1`).
     *
     * @param array{html:string,pdf:string} $hashes
     */
    private function assertSnapshot(string $template, array $hashes): void
    {
        $slug = str_replace(['/', '.html.twig'], ['-', ''], $template);
        $file = __DIR__ . '/snapshots/' . $slug . '.json';
        $fresh = getenv('PRINT_SNAPSHOTS') === '1';

        if (is_file($file) && !$fresh) {
            $stored = json_decode((string) file_get_contents($file), true);
            $stored = \is_array($stored) ? $stored : [];

            self::assertSame(
                (string) ($stored['html'] ?? ''),
                $hashes['html'],
                $template . ': the printed HTML changed. If that was intended, run with '
                    . 'PRINT_SNAPSHOTS=1 and read tests/Printing/snapshots/' . $slug . '.json'
            );
            self::assertSame(
                (string) ($stored['pdf'] ?? ''),
                $hashes['pdf'],
                $template . ': the printed PDF changed. Same rule — a changed hash is a changed piece of paper.'
            );

            return;
        }

        if (!is_dir(\dirname($file))) {
            mkdir(\dirname($file), 0775, true);
        }

        file_put_contents($file, json_encode($hashes, \JSON_PRETTY_PRINT) . "\n");
        self::assertFileExists($file, 'the snapshot for ' . $template . ' could not be written');
    }
}
