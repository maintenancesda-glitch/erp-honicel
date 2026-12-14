<?php

namespace App\Services;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\SvgWriter;

/**
 * QR code dalam bentuk SVG inline, supaya bisa langsung ditempel di Blade
 * tanpa file gambar dan tetap tajam saat dicetak pada label.
 */
class QrCodeService
{
    public function svg(string $data, int $size = 180, int $margin = 1): string
    {
        $builder = new Builder(
            writer: new SvgWriter,
            writerOptions: [SvgWriter::WRITER_OPTION_EXCLUDE_XML_DECLARATION => true],
            data: $data,
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: $size,
            margin: $margin,
        );

        return $builder->build()->getString();
    }

    /** QR sebagai data URI PNG, dipakai label cetak/PDF agar tajam di printer label. */
    public function pngDataUri(string $data, int $size = 600, int $margin = 2): string
    {
        $builder = new Builder(
            writer: new PngWriter,
            data: $data,
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: $size,
            margin: $margin,
        );

        return $builder->build()->getDataUri();
    }
}
