<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Markdown_lite — the smallest Markdown renderer that is still pleasant to read.
 *
 * Purpose: turn `docs/manual/**\/*.md` into HTML for the in-app manual. This is
 * our OWN documentation, written in a known subset, so a full CommonMark engine
 * (and a Composer dependency on a host that has none) would be overkill.
 *
 * Supported: front matter, h1-h4, paragraphs, unordered/ordered lists,
 * blockquote callouts, fenced code, pipe tables, horizontal rules, and the
 * inline forms **bold**, *italic*, `code`, [link](url).
 *
 * Output carries Tailwind classes directly, so the view stays utility-only and
 * no new stylesheet is needed.
 */
class Markdown_lite
{
    /**
     * Split a file into YAML-ish front matter and the body.
     * Front matter is the block between the first two `---` lines and is flat
     * `key: value` only — no nesting, no lists on purpose.
     *
     * @return array(array $meta, string $body)
     */
    public static function split_front_matter($raw)
    {
        $raw = str_replace(array("\r\n", "\r"), "\n", (string) $raw);
        $meta = array();
        $body = $raw;

        if (substr($raw, 0, 4) === "---\n") {
            $end = strpos($raw, "\n---", 4);
            if ($end !== false) {
                $head = substr($raw, 4, $end - 4);
                $body = ltrim(substr($raw, $end + 4), "\n");
                foreach (explode("\n", $head) as $line) {
                    if (strpos($line, ':') === false) {
                        continue;
                    }
                    list($key, $value) = explode(':', $line, 2);
                    $meta[trim($key)] = trim($value);
                }
            }
        }

        return array($meta, $body);
    }

    /** Render a Markdown body (front matter already removed) to HTML. */
    public function toHtml($markdown)
    {
        $markdown = str_replace(array("\r\n", "\r"), "\n", trim((string) $markdown));
        if ($markdown === '') {
            return '';
        }

        $lines = explode("\n", $markdown);
        $count = count($lines);
        $html = '';
        $i = 0;

        while ($i < $count) {
            $line = $lines[$i];

            if (trim($line) === '') {
                $i++;
                continue;
            }

            // Fenced code block.
            if (strncmp(ltrim($line), '```', 3) === 0) {
                $code = array();
                $i++;
                while ($i < $count && strncmp(ltrim($lines[$i]), '```', 3) !== 0) {
                    $code[] = $lines[$i];
                    $i++;
                }
                $i++;
                $html .= '<pre class="mt-3 overflow-x-auto rounded-lg bg-gray-900 p-3 text-xs leading-relaxed text-gray-100">'
                       . '<code>' . $this->esc(implode("\n", $code)) . '</code></pre>';
                continue;
            }

            // Headings.
            if (preg_match('/^(#{1,4})\s+(.*)$/', $line, $m)) {
                $level = strlen($m[1]);
                $class = array(
                    1 => 'mt-0 text-xl font-semibold tracking-tight text-gray-900',
                    2 => 'mt-7 border-b border-gray-100 pb-1 text-base font-semibold text-gray-900',
                    3 => 'mt-5 text-sm font-semibold text-gray-900',
                    4 => 'mt-4 text-sm font-medium text-gray-700',
                );
                $html .= '<h' . $level . ' class="' . $class[$level] . '">' . $this->inline($m[2]) . '</h' . $level . '>';
                $i++;
                continue;
            }

            // Horizontal rule.
            if (preg_match('/^(-{3,}|\*{3,})$/', trim($line))) {
                $html .= '<hr class="my-6 border-gray-200" />';
                $i++;
                continue;
            }

            // Blockquote → callout. Used for warnings and "common mistake" notes.
            if (strncmp(ltrim($line), '>', 1) === 0) {
                $buf = array();
                while ($i < $count && strncmp(ltrim($lines[$i]), '>', 1) === 0) {
                    $buf[] = trim(ltrim(trim($lines[$i]), '>'));
                    $i++;
                }
                $html .= '<div class="mt-4 rounded-lg border-s-4 border-amber-400 bg-amber-50 px-3 py-2 text-sm leading-relaxed text-amber-900">'
                       . $this->inline(implode(' ', $buf)) . '</div>';
                continue;
            }

            // Pipe table (header row + `---|---` separator + body rows).
            if (strpos($line, '|') !== false && $i + 1 < $count && preg_match('/^\s*\|?[\s:\-|]+\|[\s:\-|]*$/', $lines[$i + 1])) {
                $head = $this->cells($line);
                $i += 2;
                $rows = array();
                while ($i < $count && strpos($lines[$i], '|') !== false && trim($lines[$i]) !== '') {
                    $rows[] = $this->cells($lines[$i]);
                    $i++;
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
            if (preg_match('/^\s*[-*]\s+/', $line)) {
                $html .= '<ul class="mt-3 list-disc space-y-1.5 ps-5 text-sm leading-relaxed text-gray-700">';
                while ($i < $count && preg_match('/^\s*[-*]\s+/', $lines[$i])) {
                    $item = preg_replace('/^\s*[-*]\s+/', '', $lines[$i]);
                    $i++;
                    // Indented continuation lines belong to the same item.
                    while ($i < $count && trim($lines[$i]) !== '' && preg_match('/^\s{2,}\S/', $lines[$i])
                           && !preg_match('/^\s*[-*]\s+/', $lines[$i]) && !preg_match('/^\s*\d+\.\s+/', $lines[$i])) {
                        $item .= ' ' . trim($lines[$i]);
                        $i++;
                    }
                    $html .= '<li>' . $this->listItem($item) . '</li>';
                }
                $html .= '</ul>';
                continue;
            }

            // Ordered list.
            if (preg_match('/^\s*\d+\.\s+/', $line)) {
                $html .= '<ol class="mt-3 list-decimal space-y-1.5 ps-5 text-sm leading-relaxed text-gray-700">';
                while ($i < $count && preg_match('/^\s*\d+\.\s+/', $lines[$i])) {
                    $item = preg_replace('/^\s*\d+\.\s+/', '', $lines[$i]);
                    $i++;
                    while ($i < $count && trim($lines[$i]) !== '' && preg_match('/^\s{2,}\S/', $lines[$i])
                           && !preg_match('/^\s*[-*]\s+/', $lines[$i]) && !preg_match('/^\s*\d+\.\s+/', $lines[$i])) {
                        $item .= ' ' . trim($lines[$i]);
                        $i++;
                    }
                    $html .= '<li>' . $this->listItem($item) . '</li>';
                }
                $html .= '</ol>';
                continue;
            }

            // Paragraph: gather until a blank line or the start of another block.
            $buf = array();
            while ($i < $count && trim($lines[$i]) !== '' && !$this->starts_block($lines[$i])) {
                $buf[] = trim($lines[$i]);
                $i++;
            }
            if ($buf) {
                $html .= '<p class="mt-3 text-sm leading-relaxed text-gray-700">' . $this->inline(implode(' ', $buf)) . '</p>';
            } else {
                // Defensive: never loop forever on an odd line.
                $i++;
            }
        }

        return $html;
    }

    /** Does this line open a block other than a paragraph? */
    private function starts_block($line)
    {
        $trim = ltrim($line);

        return preg_match('/^(#{1,4})\s+/', $trim)
            || strncmp($trim, '```', 3) === 0
            || strncmp($trim, '>', 1) === 0
            || preg_match('/^\s*[-*]\s+/', $line)
            || preg_match('/^\s*\d+\.\s+/', $line)
            || preg_match('/^(-{3,}|\*{3,})$/', trim($line));
    }

    private function cells($line)
    {
        $line = trim($line);
        $line = trim($line, '|');
        $parts = explode('|', $line);
        $out = array();
        foreach ($parts as $p) {
            $out[] = trim($p);
        }

        return $out;
    }

    /** Escape for HTML output. */
    private function esc($text)
    {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }

    /**
     * One list item. Supports GitHub-style task lists: `- [ ]` / `- [x]`.
     * The box is text, not an <input>, so it prints and copies out of the manual.
     */
    private function listItem($item)
    {
        if (preg_match('/^\[([ xX])\]\s+(.*)$/', $item, $m)) {
            $box = ($m[1] === ' ') ? '&#9744;' : '&#9745;';
            return '<span class="me-1.5 text-gray-500">' . $box . '</span>' . $this->inline($m[2]);
        }

        return $this->inline($item);
    }

    /** Inline formatting. Input is already escaped, so only our own tags are added. */
    private function inline($text)
    {
        $text = $this->esc($text);

        $text = preg_replace(
            '/`([^`]+)`/',
            '<code class="rounded bg-gray-100 px-1 py-0.5 text-[12px] text-gray-800">$1</code>',
            $text
        );

        $text = preg_replace('/\*\*([^*]+)\*\*/', '<strong class="font-semibold text-gray-900">$1</strong>', $text);
        $text = preg_replace('/(?<!\*)\*([^*]+)\*(?!\*)/', '<em>$1</em>', $text);

        return preg_replace_callback('/\[([^\]]+)\]\(([^)]+)\)/', array($this, 'link'), $text);
    }

    private function link($m)
    {
        $label = $m[1];
        $href = trim($m[2]);

        // Only same-site and http(s)/mailto links are allowed in the manual.
        if (!preg_match('#^(https?://|mailto:|/|\#|help/)#i', $href)) {
            $href = '#' . ltrim($href, '#');
        }

        return '<a href="' . $href . '" class="font-medium text-teal-700 underline decoration-teal-300 underline-offset-2 hover:text-teal-900">'
             . $label . '</a>';
    }
}
