<?php

namespace Tests\Feature;

use App\Support\Csv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Laporan CSV menjaga nomor panjang (rekening, NIK) agar Excel tidak mengubahnya; berkas unggahan bank tetap mentah. */
class CsvTextGuardTest extends TestCase
{
    use RefreshDatabase;

    /** @param  list<list<mixed>>  $rows */
    private function body(?string $title, array $rows): string
    {
        ob_start();
        Csv::download('uji.csv', $title, null, ['No. rekening', 'Jumlah'], $rows)->sendContent();

        return (string) ob_get_clean();
    }

    public function test_long_digit_strings_stay_text_in_reports(): void
    {
        $body = $this->body('Laporan Uji', [['3201010101010001', 5_000_000], ['0123456789', 12], ['T-90297', '2026'], ['1234567', '007']]);

        $this->assertStringContainsString('"=""3201010101010001""";5000000', $body);
        $this->assertStringContainsString('"=""0123456789""";12', $body, 'nol di depan tidak hilang');
        $this->assertStringContainsString("T-90297;2026\n", $body, 'teks biasa tidak disentuh');
        $this->assertStringContainsString("1234567;007\n", $body, 'angka pendek dan nol kecil tidak disentuh');
        $this->assertStringContainsString('"No. rekening";Jumlah', $body, 'judul kolom tidak disentuh');
    }

    public function test_the_bank_upload_file_is_left_raw(): void
    {
        $body = $this->body(null, [['3201010101010001', 5_000_000]]);

        $this->assertStringContainsString("3201010101010001;5000000\n", $body);
        $this->assertStringNotContainsString('="', $body);
    }
}
