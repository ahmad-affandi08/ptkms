<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Label tombol konfirmasi gudang di HP memuat nomor dokumen ("Ya, kirim SJ-…"); artikel yang sudah terpasang ikut disesuaikan dengan data/help_articles.php.
return new class extends Migration
{
    private const FIXES = [
        'kirim-barang-di-hp' => ['**Ya, kirim**', '**Ya, kirim [nomor surat jalan]**'],
        'terima-barang-di-hp' => ['**Ya, posting**', '**Ya, posting [nomor penerimaan]**'],
    ];

    public function up(): void
    {
        $this->swap(true);
    }

    public function down(): void
    {
        $this->swap(false);
    }

    /** Mengganti teks di tiap langkah; aman diulang karena teks baru tidak lagi memuat teks lama persis. */
    private function swap(bool $up): void
    {
        foreach (self::FIXES as $slug => $fix) {
            [$from, $to] = $up ? $fix : array_reverse($fix);
            $row = DB::table('help_articles')->where('slug', $slug)->first(['id', 'steps']);
            if (! $row) {
                continue;
            }
            $steps = array_map(fn (string $step) => str_replace($from, $to, $step), (array) json_decode((string) $row->steps, true));
            DB::table('help_articles')->where('id', $row->id)->update(['steps' => json_encode($steps)]);
        }
    }
};
