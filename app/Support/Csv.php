<?php

namespace App\Support;

use App\Models\Setting;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Unduhan CSV yang seragam: BOM UTF-8 (Excel membaca huruf dengan benar), pemisah titik koma (Excel berbahasa Indonesia),
 * dan kop yang sama di semua laporan: perusahaan, judul, periode, tanggal cetak, baris kosong, lalu kolom. `$title` null = tanpa kop
 * (untuk berkas yang diunggah ke sistem lain, mis. transfer bank); berkas itu juga tidak diubah isinya, supaya bank membacanya mentah.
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
                fputcsv($out, $title === null ? $row : array_map(self::text(...), $row), ';');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Excel mengubah angka panjang (rekening, NIK) menjadi notasi ilmiah dan membuang nol di depan. Rumus ="..." menjaganya sebagai teks
     * (Excel dan LibreOffice menampilkannya apa adanya); teks berawalan rumus diberi apostrof. Hanya untuk laporan yang dibaca orang, bukan berkas unggahan.
     */
    private static function text(mixed $cell): mixed
    {
        if (! is_string($cell)) {
            return $cell;
        }
        if (preg_match('/^(0\d{3,}|\d{12,})$/', $cell) === 1) {
            return '="'.$cell.'"';
        }

        // Teks yang diawali = + - @ (atau tab/CR) dijalankan Excel sebagai rumus: nama atau memo buatan pengguna tidak boleh begitu. Angka bertanda bukan rumus.
        return preg_match('/^[=+\-@\t\r]/', $cell) === 1 && preg_match('/^[+-]?[\d.,]+$/', $cell) !== 1 ? "'".$cell : $cell;
    }
}
