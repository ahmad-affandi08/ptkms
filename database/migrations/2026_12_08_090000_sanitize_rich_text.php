<?php

use App\Support\Html;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Membersihkan HTML konten situs yang sudah tersimpan (isi artikel, proyek, layanan, deskripsi produk) dengan pembersih yang sama
 * seperti saat menyimpan. Konten lama hanya memakai h2, p, ul, li, strong, dan sub, jadi tidak ada yang berubah selain yang berbahaya.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['posts' => 'body', 'projects' => 'body', 'services' => 'body', 'products' => 'description'] as $table => $column) {
            DB::table($table)->select(['id', $column])->orderBy('id')->chunkById(100, function ($rows) use ($table, $column) {
                foreach ($rows as $row) {
                    $value = json_decode((string) $row->{$column}, true);
                    if (! is_array($value)) {
                        continue;
                    }
                    $clean = array_map(fn ($html) => is_string($html) ? Html::clean($html) : $html, $value);
                    $clean !== $value && DB::table($table)->where('id', $row->id)->update([$column => json_encode($clean, JSON_UNESCAPED_UNICODE)]);
                }
            });
        }
    }

    public function down(): void
    {
        // Pembersihan tidak bisa dibatalkan: isi asli yang berbahaya sengaja tidak dipulihkan.
    }
};
