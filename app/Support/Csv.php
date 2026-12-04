<?php

namespace App\Support;

use App\Models\Setting;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Unduhan CSV yang seragam: BOM UTF-8 (Excel membaca huruf dengan benar), pemisah titik koma (Excel berbahasa Indonesia),
 * dan kop yang sama di semua laporan: perusahaan, judul, periode, tanggal cetak, baris kosong, lalu kolom. `$title` null = tanpa kop
 * (untuk berkas yang diunggah ke sistem lain, mis. transfer bank).
 */
final class Csv
{
    /**
     * @param  list<string|int|float|null>  $header
     * @param  iterable<array<int, mixed>>  $rows
     */
    public static function download(string $filename, ?string $title, ?string $period, array $header, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($title, $period, $header, $rows) {
            $out = fopen('php://output', 'w') ?: throw new RuntimeException('Tidak bisa menulis unduhan.');
            fwrite($out, "\xEF\xBB\xBF");
            if ($title !== null) {
                fputcsv($out, [(string) (Setting::get()['company_name'] ?? 'PT Kanda Medical Solutions Indonesia')], ';');
                fputcsv($out, [mb_strtoupper($title)], ';');
                $period !== null && fputcsv($out, [$period], ';');
                fputcsv($out, ['Dicetak '.now()->translatedFormat('d F Y H:i')], ';');
                fputcsv($out, [], ';');
            }
            fputcsv($out, $header, ';');
            foreach ($rows as $row) {
                fputcsv($out, $row, ';');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
