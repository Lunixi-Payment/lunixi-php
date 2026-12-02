<?php

declare(strict_types=1);

namespace Lunixi\Sdk\Sanction;

/**
 * Downloadable bulk screening report formats. `PDF` picks the language from
 * `lang`, then the `Accept-Language` header, then Turkish.
 */
final class BatchReportFormat
{
    public const PDF = 'pdf';
    public const PDF_TR = 'pdf_tr';
    public const PDF_EN = 'pdf_en';
    public const XLSX = 'xlsx';
    public const CSV = 'csv';

    public const ALL = [self::PDF, self::PDF_TR, self::PDF_EN, self::XLSX, self::CSV];

    private function __construct()
    {
    }
}
