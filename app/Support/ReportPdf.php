<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\File;

/**
 * Laporan tabel (keuangan, piutang, servis, ...) dalam PDF A4 berkop perusahaan, hitam putih seperti dokumen lain.
 * Bentuk datanya sama dengan ReportXlsx, jadi satu susunan laporan menghasilkan Excel dan PDF yang kembar.
 *
 * @phpstan-import-type ReportData from ReportXlsx
 */
final class ReportPdf
{
    /** @param ReportData $report */
    public static function html(array $report): string
    {
        return view('pdf.report', [
            'r' => $report, 'title' => mb_strtoupper($report['title']), 'meta' => $report['meta'] ?? [], 'company' => Setting::get(),
            'logo' => 'data:image/png;base64,'.base64_encode(File::get(resource_path('report/logo.png'))),
            'printed' => Biz::now()->translatedFormat('d F Y H:i'),
        ])->render();
    }

    /** @param ReportData $report */
    public static function render(array $report): string
    {
        return ChromePdf::render(self::html($report));
    }
}
