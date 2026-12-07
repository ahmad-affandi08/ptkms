<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/** Nomor dokumen gaya Indonesia: 001/QT/KMS/XII/2026 (urutan per jenis dan tahun, bulan Romawi). */
final class DocumentNumber
{
    private const ROMAN = ['', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    public static function next(string $prefix, ?CarbonInterface $date = null): string
    {
        $date ??= Biz::today();

        $sequence = DB::transaction(function () use ($prefix, $date) {
            $row = DB::table('document_sequences')->where('prefix', $prefix)->where('year', $date->year)->lockForUpdate()->first();
            if (! $row) {
                DB::table('document_sequences')->insert(['prefix' => $prefix, 'year' => $date->year, 'last' => 1]);

                return 1;
            }
            DB::table('document_sequences')->where('id', $row->id)->increment('last');

            return $row->last + 1;
        });

        return sprintf('%03d/%s/KMS/%s/%d', $sequence, $prefix, self::ROMAN[$date->month], $date->year);
    }
}
