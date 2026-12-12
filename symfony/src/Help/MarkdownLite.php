<?php

declare(strict_types=1);

namespace App\Help;

/**
 * Markdown_lite — the smallest Markdown renderer that is still pleasant to read.
 *
 * Port of `application/libraries/Markdown_lite.php`, unchanged in what it
 * supports and in the Tailwind classes it emits. The manual is our own
 * documentation in a known subset, so a full CommonMark engine (and a Composer
 * dependency on a host that has none) would be overkill.
 *
 * Supported: h1-h4, paragraphs, unordered/ordered lists, blockquote callouts,
 * fenced code, pipe tables, horizontal rules, and the inline forms **bold**,
 * *italic*, `code`, [link](url).
 */
final class MarkdownLite
{
    /**
     * Split a file into YAML-ish front matter and the body.
     * Flat `key: value` only — no nesting, no lists on purpose.
     *
     * @return array{0: array<string,string>, 1: string}
     */
    public static function splitFrontMatter(string $raw): array
    {
        $raw = str_replace(["\r\n", "\r"], "\n", $raw);
        $meta = [];
        $body = $raw;

        if (substr($raw, 0, 4) === "---\n") {
            $end = strpos($raw, "\n---", 4);

            if ($end !== false) {
                $head = substr($raw, 4, $end - 4);
                $body = ltrim(substr($raw, $end + 4), "\n");

                foreach (explode("\n", $head) as $line) {
                    if (!str_contains($line, ':')) {
                        continue;
                    }

                    [$key, $value] = explode(':', $line, 2);
                    $meta[trim($key)] = trim($value);
                }
            }
        }

        return [$meta, $body];
    }

    /** Render a Markdown body (front matter already removed) to HTML. */
    public function toHtml(string $markdown): string
    {
        $markdown = str_replace(["\r\n", "\r"], "\n", trim($markdown));

        if ($markdown === '') {
            return '';
        }

        $lines = explode("\n", $markdown);
        $count = \count($lines);
        $html = '';
        $i = 0;

        while ($i < $count) {
            $line = $lines[$i];

            if (trim($line) === '') {
                ++$i;
                continue;
            }

            // Fenced code block.
            if (str_starts_with(ltrim($line), '```')) {
                $code = [];
                ++$i;

                while ($i < $count && !str_starts_with(ltrim($lines[$i]), '```')) {
                    $code[] = $lines[$i];
                    ++$i;
                }

                ++$i;

                $html .= '<pre class="mt-3 overflow-x-auto rounded-lg bg-gray-900 p-3 text-xs leading-relaxed text-gray-100">'
                    . '<code>' . $this->esc(implode("\n", $code)) . '</code></pre>';
                continue;
            }

            // Headings.
            if (preg_match('/^(#{1,4})\s+(.*)$/', $line, $m) === 1) {
                $level = \strlen($m[1]);
                $class = [
                    1 => 'mt-0 text-xl font-semibold tracking-tight text-gray-900',
                    2 => 'mt-7 border-b border-gray-100 pb-1 text-base font-semibold text-gray-900',
                    3 => 'mt-5 text-sm font-semibold text-gray-900',
                    4 => 'mt-4 text-sm font-medium text-gray-700',
                ];

                $html .= '<h' . $level . ' class="' . $class[$level] . '">' . $this->inline($m[2]) . '</h' . $level . '>';
                ++$i;
                continue;
            }

            // Horizontal rule.
            if (preg_match('/^(-{3,}|\*{3,})$/', trim($line)) === 1) {
                $html .= '<hr class="my-6 border-gray-200" />';
                ++$i;
                continue;
            }

            // Blockquote → callout. Used for warnings and "common mistake" notes.
            if (str_starts_with(ltrim($line), '>')) {
                $buf = [];

                while ($i < $count && str_starts_with(ltrim($lines[$i]), '>')) {
                    $buf[] = trim(ltrim(trim($lines[$i]), '>'));
                    ++$i;
                }

                $html .= '<div class="mt-4 rounded-lg border-s-4 border-amber-400 bg-amber-50 px-3 py-2 text-sm leading-relaxed text-amber-900">'
                    . $this->inline(implode(' ', $buf)) . '</div>';
                continue;
            }

            // Pipe table (header row + `---|---` separator + body rows).
            if (str_contains($line, '|')
                && $i + 1 < $count
                && preg_match('/^\s*\|?[\s:\-|]+\|[\s:\-|]*$/', $lines[$i + 1]) === 1) {
                $head = $this->cells($line);
                $i += 2;
                $rows = [];

                while ($i < $count && str_contains($lines[$i], '|') && trim($lines[$i]) !== '') {
                    $rows[] = $this->cells($lines[$i]);
                    ++$i;
                }

                $html .= '<div class="mt-4 overflow-x-auto rounded-lg border border-gray-200"><table class="min-w-full divide-y divide-gray-200 text-sm">';
                $html .= '<thead class="bg-gray-50 text-left"><tr>';

                foreach ($head as $cell) {
                    $html .= '<th class="px-3 py-2 font-medium text-gray-600">' . $this->inline($cell) . '</th>';
                }

                $html .= '</tr></thead><tbody class="divide-y divide-gray-100">';

                foreach ($rows as $row) {
                    $html .= '<tr>';

                    foreach ($row as $cell) {
                        $html .= '<td class="px-3 py-2 align-top text-gray-700">' . $this->inline($cell) . '</td>';
                    }

                    $html .= '</tr>';
                }

                $html .= '</tbody></table></div>';
                continue;
            }

            // Unordered list.
            if (preg_match('/^\s*[-*]\s+/', $line) === 1) {
                $html .= '<ul class="mt-3 list-disc space-y-1.5 ps-5 text-sm leading-relaxed text-gray-700">';

                while ($i < $count && preg_match('/^\s*[-*]\s+/', $lines[$i]) === 1) {
                    $item = (string) preg_replace('/^\s*[-*]\s+/', '', $lines[$i]);
                    ++$i;

                    // Indented continuation lines belong to the same item.
                    while ($i < $count && trim($lines[$i]) !== ''
                        && preg_match('/^\s{2,}\S/', $lines[$i]) === 1
                        && preg_match('/^\s*[-*]\s+/', $lines[$i]) !== 1
                        && preg_match('/^\s*\d+\.\s+/', $lines[$i]) !== 1) {
                        $item .= ' ' . trim($lines[$i]);
                        ++$i;
                    }

                    $html .= '<li>' . $this->listItem($item) . '</li>';
                }

                $html .= '</ul>';
                continue;
            }

            // Ordered list.
            if (preg_match('/^\s*\d+\.\s+/', $line) === 1) {
                $html .= '<ol class="mt-3 list-decimal space-y-1.5 ps-5 text-sm leading-relaxed text-gray-700">';

                while ($i < $count && preg_match('/^\s*\d+\.\s+/', $lines[$i]) === 1) {
                    $item = (string) preg_replace('/^\s*\d+\.\s+/', '', $lines[$i]);
                    ++$i;

                    while ($i < $count && trim($lines[$i]) !== ''
                        && preg_match('/^\s{2,}\S/', $lines[$i]) === 1
                        && preg_match('/^\s*[-*]\s+/', $lines[$i]) !== 1
                        && preg_match('/^\s*\d+\.\s+/', $lines[$i]) !== 1) {
                        $item .= ' ' . trim($lines[$i]);
                        ++$i;
                    }

                    $html .= '<li>' . $this->listItem($item) . '</li>';
                }

                $html .= '</ol>';
                continue;
            }

            // Paragraph: gather until a blank line or the start of another block.
            $buf = [];

            while ($i < $count && trim($lines[$i]) !== '' && !$this->startsBlock($lines[$i])) {
                $buf[] = trim($lines[$i]);
                ++$i;
            }

            if ($buf !== []) {
                $html .= '<p class="mt-3 text-sm leading-relaxed text-gray-700">' . $this->inline(implode(' ', $buf)) . '</p>';
            } else {
                // Defensive: never loop forever on an odd line.
                ++$i;
            }
        }

        return $html;
    }

    /** Does this line open a block other than a paragraph? */
    private function startsBlock(string $line): bool
    {
        $trim = ltrim($line);

        return preg_match('/^(#{1,4})\s+/', $trim) === 1
            || str_starts_with($trim, '```')
            || str_starts_with($trim, '>')
            || preg_match('/^\s*[-*]\s+/', $line) === 1
            || preg_match('/^\s*\d+\.\s+/', $line) === 1
            || preg_match('/^(-{3,}|\*{3,})$/', trim($line)) === 1;
    }

    /** @return array<int,string> */
    private function cells(string $line): array
    {
        $line = trim(trim($line), '|');
        $parts = explode('|', $line);

        return array_map(static fn (string $p): string => trim($p), $parts);
    }

    /** Escape for HTML output. */
    private function esc(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }

    /**
     * One list item. Supports GitHub-style task lists: `- [ ]` / `- [x]`.
     * The box is text, not an <input>, so it prints and copies out of the manual.
     */
    private function listItem(string $item): string
    {
        if (preg_match('/^\[([ xX])\]\s+(.*)$/', $item, $m) === 1) {
            $box = ($m[1] === ' ') ? '&#9744;' : '&#9745;';

            return '<span class="me-1.5 text-gray-500">' . $box . '</span>' . $this->inline($m[2]);
        }

        return $this->inline($item);
    }

    /** Inline formatting. Input is escaped first, so only our own tags are added. */
    private function inline(string $text): string
    {
        $text = $this->esc($text);

        $text = (string) preg_replace(
            '/`([^`]+)`/',
            '<code class="rounded bg-gray-100 px-1 py-0.5 text-[12px] text-gray-800">$1</code>',
            $text
        );

        $text = (string) preg_replace('/\*\*([^*]+)\*\*/', '<strong class="font-semibold text-gray-900">$1</strong>', $text);
        $text = (string) preg_replace('/(?<!\*)\*([^*]+)\*(?!\*)/', '<em>$1</em>', $text);

        return (string) preg_replace_callback('/\[([^\]]+)\]\(([^)]+)\)/', $this->link(...), $text);
    }

    /** @param array<int,string> $m */
    private function link(array $m): string
    {
        $label = $m[1];
        $href = trim($m[2]);

        // Only same-site and http(s)/mailto links are allowed in the manual.
        if (preg_match('#^(https?://|mailto:|/|\#|help/)#i', $href) !== 1) {
            $href = '#' . ltrim($href, '#');
        }

        return '<a href="' . $href . '" class="font-medium text-teal-700 underline decoration-teal-300 underline-offset-2 hover:text-teal-900">'
            . $label . '</a>';
    }
}
