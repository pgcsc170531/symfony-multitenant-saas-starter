<?php

declare(strict_types=1);

namespace App\Export;

use Mpdf\Mpdf;
use Mpdf\Output\Destination;
use Mpdf\WatermarkImage;
use Symfony\Component\HttpFoundation\Response;

/**
 * F0.4 — the one place a PDF is written.
 *
 * Every document the server produces goes through here, so they share one paper
 * size (A4), one font stack and one failure mode. mPDF is used rather than
 * Dompdf because this product is trilingual: mPDF shapes Arabic (joined letters,
 * right-to-left runs) and switches script automatically via `autoScriptToLang`,
 * where Dompdf would print disconnected, reversed Arabic.
 *
 * What is fixed here and must not be overridden per document:
 *
 *  - **Paper**: A4 portrait (210 x 297 mm). Landscape only on request.
 *  - **Font**: DejaVu Sans — bundled with mPDF, so a server with no network
 *    access still embeds every glyph.
 *  - **UTF-8** everywhere: the naira sign, French accents and Arabic all survive.
 *
 * The template that feeds it stays deliberately dumb: tables and inline CSS,
 * never Tailwind classes with flex/grid — mPDF laid out like a browser would
 * collapse the page.
 */
final class PdfWriter
{
    /** A4 with room for a running header and a footer carrying the page number. */
    private const BASE = [
        'mode' => 'utf-8',
        'format' => 'A4',
        'margin_left' => 12,
        'margin_right' => 12,
        'margin_top' => 16,
        'margin_bottom' => 22,
        'margin_header' => 6,
        'margin_footer' => 5,
        'default_font' => 'dejavusans',
        'default_font_size' => 9,
        'autoScriptToLang' => true,
        'autoLangToFont' => true,
        'useSubstitutions' => true,
        'showWatermarkImage' => true,
    ];

    public function __construct(private readonly ?string $tempDir = null)
    {
    }

    /**
     * The document as bytes — a caller (or a test) can have it with no kernel.
     *
     * @param array{
     *     landscape?: bool,
     *     decor?: array{path: string, width?: float, height?: float, x?: float, y?: float}|null,
     *     title?: string,
     *     creator?: string
     * } $options
     *     `decor` is the one-sided edge decoration: an image, its box in
     *     millimetres and where that box sits from the top-left corner of the
     *     paper. It is drawn BEHIND the text — mPDF draws watermarks in front by
     *     default, which would paint an opaque image over every figure.
     */
    public function bytes(string $html, array $options = []): string
    {
        $mpdf = new Mpdf(self::BASE + [
            'orientation' => ($options['landscape'] ?? false) ? 'L' : 'P',
            'tempDir' => $this->tempDir(),
        ]);

        $mpdf->SetCreator($options['creator'] ?? 'Salepoint.ng');

        if (isset($options['title']) && $options['title'] !== '') {
            $mpdf->SetTitle($options['title']);
        }

        $decor = $options['decor'] ?? null;

        if (\is_array($decor) && !empty($decor['path']) && is_file((string) $decor['path'])) {
            $mpdf->SetWatermarkImage(new WatermarkImage(
                (string) $decor['path'],
                [(float) ($decor['width'] ?? 10), (float) ($decor['height'] ?? 297)],
                [(float) ($decor['x'] ?? 0), (float) ($decor['y'] ?? 0)],
                1,
                true
            ));
        }

        $mpdf->WriteHTML($html);

        return $mpdf->Output('document.pdf', Destination::STRING_RETURN);
    }

    /**
     * The PNG of a QR code as a data URI: the document stays self-contained —
     * forwarded, archived or printed, the mark is still there.
     */
    public function qr(string $data, int $size = 400): string
    {
        return (new QrCode())->dataUri($data, $size);
    }

    /**
     * @param array{landscape?: bool, decor?: array<string,mixed>|null, title?: string} $options
     */
    public function inline(string $filename, string $html, array $options = []): Response
    {
        $bytes = $this->bytes($html, $options);

        return new Response($bytes, Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => self::disposition('inline', $filename),
            'Content-Length' => (string) \strlen($bytes),
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * @param array{landscape?: bool, decor?: array<string,mixed>|null, title?: string} $options
     */
    public function download(string $filename, string $html, array $options = []): Response
    {
        $bytes = $this->bytes($html, $options);

        return new Response($bytes, Response::HTTP_OK, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => self::disposition('attachment', $filename),
            'Content-Length' => (string) \strlen($bytes),
            'Cache-Control' => 'no-store, private',
        ]);
    }

    /**
     * `filename*=UTF-8''…` beside the ASCII name, so "Rapport — Aïcha.pdf" is not
     * mangled (the same rule the Excel writer follows).
     */
    private static function disposition(string $type, string $filename): string
    {
        $ascii = preg_replace('/[^\x20-\x7E]/', '_', $filename) ?: 'document.pdf';
        $ascii = str_replace(['"', '\\'], '', $ascii);

        return \sprintf(
            '%s; filename="%s"; filename*=UTF-8\'\'%s',
            $type,
            $ascii,
            rawurlencode($filename)
        );
    }

    private function tempDir(): string
    {
        $dir = $this->tempDir ?? (sys_get_temp_dir() . '/salepoint-pdf');

        if (!is_dir($dir)) {
            @mkdir($dir, 0o775, true);
        }

        return $dir;
    }
}