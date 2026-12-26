<?php
/**
 * export_manual.php — render ONE manual page to a standalone HTML file, ready
 * to be printed to PDF by tools/make-handout.ps1 (headless Edge).
 *
 * The in-app manual is behind the login (it needs the session), so a headless
 * browser cannot print it. This tool reuses the exact same Markdown renderer
 * and produces a self-contained document instead: no session, no Tailwind CDN,
 * no assets — one file that prints the same everywhere.
 *
 * Usage:  php tools/export_manual.php <slug> [lang] [outfile.html]
 *         php tools/export_manual.php getting-started en
 *
 * The renderer is the application's own (`App\Help\MarkdownLite`), so a handout
 * and the screen a shop reads can never disagree. The CI3 tree it used to load
 * was deleted in F8.2.
 *
 * Exit codes: 0 ok, 1 bad usage / page not found.
 */

$root = dirname(__DIR__);

require $root . '/symfony/vendor/autoload.php';

$slug = isset($argv[1]) ? preg_replace('/[^a-z0-9\-_]/', '', strtolower($argv[1])) : '';
$lang = isset($argv[2]) && $argv[2] !== '' ? preg_replace('/[^a-z]/', '', strtolower($argv[2])) : 'en';
$out = isset($argv[3]) && $argv[3] !== '' ? $argv[3] : '';

if ($slug === '') {
    fwrite(STDERR, "Usage: php tools\\export_manual.php <slug> [lang] [outfile.html]\n");
    exit(1);
}

// Language folders are named in full; the app stores `english`/`french`/`arabic`.
$folders = array('en' => 'en', 'english' => 'en', 'fr' => 'fr', 'french' => 'fr', 'ar' => 'ar', 'arabic' => 'ar');
$lang  = isset($folders[$lang]) ? $folders[$lang] : 'en';
$langDir = $root . '/docs/manual/' . $lang;

// Playbooks first (they are the documents people share), then screen guides.
$file = '';
$kind = '';
foreach (array('playbooks' => 'Playbook', 'screens' => 'Screen guide') as $dir => $label) {
    $candidate = $langDir . '/' . $dir . '/' . $slug . '.md';
    if (is_file($candidate)) {
        $file = $candidate;
        $kind = $label;
        break;
    }
}

if ($file === '') {
    fwrite(STDERR, "No page named '$slug' in docs/manual/$lang/\n");
    exit(1);
}

list($meta, $body) = \App\Help\MarkdownLite::splitFrontMatter(file_get_contents($file));

$renderer = new \App\Help\MarkdownLite();
$html = $renderer->toHtml($body);

// Internal manual links (help/other-page) point at the running app, which a
// reader of the PDF does not have. Keep the words, drop the target.
$html = preg_replace('#<a\b[^>]*href="(?:https?://[^"]*)?help/[^"]*"[^>]*>(.*?)</a>#is', '$1', $html);
// Absolute links back to this install are equally useless in print.
$html = preg_replace('#<a\b[^>]*href="https?://localhost[^"]*"[^>]*>(.*?)</a>#is', '$1', $html);

$title   = isset($meta['title']) ? $meta['title'] : ucwords(str_replace('-', ' ', $slug));
$summary = isset($meta['summary']) ? $meta['summary'] : '';
$brand   = getenv('SP_BRAND') ?: 'Salepoint';

$safeTitle   = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
$safeSummary = htmlspecialchars($summary, ENT_QUOTES, 'UTF-8');
$safeKind    = htmlspecialchars($kind, ENT_QUOTES, 'UTF-8');
$safeBrand   = htmlspecialchars($brand, ENT_QUOTES, 'UTF-8');
$printed     = date('j F Y');
$rtl         = ($lang === 'ar') ? ' dir="rtl" lang="ar"' : ' lang="en"';

$doc = <<<HTML
<!DOCTYPE html>
<html{$rtl}>
<head>
<meta charset="utf-8">
<title>{$safeTitle}</title>
<style>
  /* Paper margins come from the printer (tools\print-pdf.ps1), which needs the
     bottom band free for the page footer. Setting them here as well would
     double them up. */
  @page { size: A4; }
  * { box-sizing: border-box; }
  body {
    margin: 0;
    font-family: -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
    font-size: 10.5pt;
    line-height: 1.55;
    color: #1f2937;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
  }
  /* --- running head ------------------------------------------------------ */
  .band {
    display: flex; align-items: baseline; justify-content: space-between;
    border-bottom: 2px solid #0f766e; padding-bottom: 6px; margin-bottom: 18px;
  }
  .band .mark { font-size: 11pt; font-weight: 700; letter-spacing: .06em; color: #0f766e; text-transform: uppercase; }
  .band .kind { font-size: 8.5pt; color: #6b7280; letter-spacing: .08em; text-transform: uppercase; }
  /* --- headings ---------------------------------------------------------- */
  h1 { font-size: 19pt; line-height: 1.25; margin: 0 0 4px; color: #111827; letter-spacing: -.01em; }
  h2 { font-size: 12.5pt; margin: 20px 0 6px; padding-top: 10px; border-top: 1px solid #e5e7eb; color: #111827; page-break-after: avoid; }
  h3 { font-size: 11pt; margin: 14px 0 4px; color: #111827; page-break-after: avoid; }
  h4 { font-size: 10.5pt; margin: 12px 0 4px; color: #374151; page-break-after: avoid; }
  p { margin: 7px 0; }
  /* --- lists ------------------------------------------------------------- */
  ul, ol { margin: 7px 0; padding-inline-start: 18px; }
  ul { list-style: disc; }
  ol { list-style: decimal; }
  li { margin: 3px 0; }
  /* --- tables ------------------------------------------------------------ */
  /* The table itself may flow across a page break (a long one otherwise jumps
     whole to the next page and leaves half a page blank); individual rows stay
     together. */
  table { border-collapse: collapse; width: 100%; margin: 9px 0; font-size: 9.5pt; page-break-inside: auto; }
  tr, thead { page-break-inside: avoid; }
  th, td { border: 1px solid #e5e7eb; padding: 4px 7px; text-align: start; vertical-align: top; }
  th { background: #f9fafb; font-weight: 600; color: #111827; }
  /* --- callouts and code ------------------------------------------------- */
  blockquote {
    margin: 10px 0; padding: 8px 12px; border-inline-start: 3px solid #0f766e;
    background: #f0fdfa; color: #134e4a; page-break-inside: avoid;
  }
  blockquote p { margin: 3px 0; }
  code { font-family: "Consolas", "Courier New", monospace; font-size: 9pt; background: #f3f4f6; padding: 1px 4px; border-radius: 3px; }
  pre { background: #f3f4f6; padding: 8px 10px; overflow: auto; page-break-inside: avoid; }
  hr { border: 0; border-top: 1px solid #e5e7eb; margin: 16px 0; }
  strong { font-weight: 600; color: #111827; }
  /* Last block: never leave a heading stranded at the foot of a page. */
  h2:last-of-type { page-break-before: auto; }
</style>
</head>
<body>
  <div class="band">
    <span class="mark">{$safeBrand}</span>
    <span class="kind">{$safeKind} &nbsp;·&nbsp; printed {$printed}</span>
  </div>
{$html}
</body>
</html>
HTML;

if ($out === '') {
    $out = sys_get_temp_dir() . '/salepoint-' . $slug . '-' . $lang . '.html';
}

$dir = dirname($out);
if (!is_dir($dir)) {
    mkdir($dir, 0777, true);
}

file_put_contents($out, $doc);
echo $out . PHP_EOL;
exit(0);
