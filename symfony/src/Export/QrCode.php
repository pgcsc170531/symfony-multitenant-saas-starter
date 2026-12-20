<?php

declare(strict_types=1);

namespace App\Export;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\PngWriter;

/**
 * The square mark a printed Salepoint document carries.
 *
 * Rendered as a PNG data URI (not a file on disk) for the same reason the
 * letterhead logo is inlined: the PDF must be self-contained. It encodes a
 * public address — the product's own site — never business data, so a scan
 * cannot leak a customer or a figure.
 */
final class QrCode
{
    /** Pixels at the source; printed at ~30 pt, the printer scales it down. */
    private const SIZE = 400;

    public function dataUri(string $data, int $size = self::SIZE): string
    {
        $result = (new Builder(
            writer: new PngWriter(),
            data: $data,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: $size,
            margin: 2,
        ))->build();

        return 'data:image/png;base64,' . base64_encode($result->getString());
    }
}
