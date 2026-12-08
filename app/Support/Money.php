<?php

namespace App\Support;

final class Money
{
    public static function rp(float|int|string|null $value): string
    {
        return 'Rp '.number_format((float) $value, 0, ',', '.');
    }

    /** Angka dalam mata uang dokumen: rupiah `Rp 1.250.000`; valuta asing `USD 1.250,50` (dua desimal). */
    public static function in(float|int|string|null $value, ?string $currency): string
    {
        if ($currency === null || $currency === 'IDR') {
            return self::rp($value);
        }

        return $currency.' '.number_format((float) $value, 2, ',', '.');
    }

    /** Terbilang untuk faktur dan penawaran ("seratus dua puluh ribu rupiah"). */
    public static function words(int $n): string
    {
        if ($n === 0) {
            return 'nol rupiah';
        }

        return trim((string) preg_replace('/\s+/', ' ', self::say($n))).' rupiah';
    }

    private static function say(int $n): string
    {
        $units = ['', 'satu', 'dua', 'tiga', 'empat', 'lima', 'enam', 'tujuh', 'delapan', 'sembilan', 'sepuluh', 'sebelas'];

        return match (true) {
            $n < 12 => $units[$n],
            $n < 20 => self::say($n - 10).' belas',
            $n < 100 => self::say(intdiv($n, 10)).' puluh '.self::say($n % 10),
            $n < 200 => 'seratus '.self::say($n - 100),
            $n < 1000 => self::say(intdiv($n, 100)).' ratus '.self::say($n % 100),
            $n < 2000 => 'seribu '.self::say($n - 1000),
            $n < 1_000_000 => self::say(intdiv($n, 1000)).' ribu '.self::say($n % 1000),
            $n < 1_000_000_000 => self::say(intdiv($n, 1_000_000)).' juta '.self::say($n % 1_000_000),
            $n < 1_000_000_000_000 => self::say(intdiv($n, 1_000_000_000)).' miliar '.self::say($n % 1_000_000_000),
            default => self::say(intdiv($n, 1_000_000_000_000)).' triliun '.self::say($n % 1_000_000_000_000),
        };
    }
}
