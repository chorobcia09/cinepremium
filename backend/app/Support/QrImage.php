<?php

namespace App\Support;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\SvgWriter;

/**
 * Obraz kodu QR dla biletów PDF (FR-TCK-03, kod_QR ≥ 35×35 mm). Grafika wektorowa SVG: ostra w druku
 * i niewymagająca rozszerzenia GD. Rozmiar na wydruku ustala szablon (QR_SIZE_MM).
 */
final class QrImage
{
    /** Minimalny bok kodu QR na wydruku (słownik danych 6.4: kod_QR ≥ 35×35 mm). */
    public const QR_SIZE_MM = 38;

    /** Obraz jako data URI (image/svg+xml, base64), gotowy do użycia w <img src>. */
    public static function svgDataUri(string $content): string
    {
        $result = (new Builder(
            writer: new SvgWriter,
            writerOptions: [SvgWriter::WRITER_OPTION_EXCLUDE_XML_DECLARATION => true],
            data: $content,
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: 300,
            margin: 0,
        ))->build();

        return $result->getDataUri();
    }
}
