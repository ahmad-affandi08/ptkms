<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;

/**
 * Tanggal bisnis perusahaan (WIB). Stempel waktu di database tetap UTC (zona aplikasi), tetapi tanggal dokumen, nomor dokumen, jatuh tempo, dan
 * batas pengajuan mengikuti kalender Jakarta: faktur yang dibuat pukul 03.00 WIB tanggal 1 Januari bertanggal 1 Januari, bukan 31 Desember.
 */
final class Biz
{
    public static function timezone(): string
    {
        return (string) config('app.business_timezone', 'Asia/Jakarta');
    }

    /** Waktu sekarang di zona bisnis. */
    public static function now(): CarbonInterface
    {
        // Date (bukan Carbon::now): kelas tanggal bawaan aplikasi, sama seperti today()/now(), supaya waktu uji (travelTo) ikut berlaku.
        return Date::now(self::timezone());
    }

    /** Tanggal kalender bisnis hari ini pukul 00:00, berbentuk sama seperti `today()` sehingga bisa dibandingkan dan disimpan seperti biasa. */
    public static function today(): CarbonInterface
    {
        return Date::parse(self::now()->toDateString());
    }
}
