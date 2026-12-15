<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Unduhan laporan: `?format=xlsx` (Excel) atau `?format=pdf` (dibuka di tab baru). Satu susunan data menghasilkan keduanya.
 *
 * @phpstan-import-type ReportData from ReportXlsx
 */
final class ReportDownload
{
    public static function wants(Request $request): ?string
    {
        $format = $request->query('format');

        return in_array($format, ['xlsx', 'pdf'], true) ? $format : null;
    }

    /** @param ReportData $report */
    public static function send(array $report, string $format, string $basename): Response
    {
        $name = Str::slug($basename).'.'.$format;
        $xlsx = $format === 'xlsx';

        return response($xlsx ? ReportXlsx::render($report) : ReportPdf::render($report), 200, [
            'Content-Type' => $xlsx ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'application/pdf',
            'Content-Disposition' => ($xlsx ? 'attachment' : 'inline').'; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
