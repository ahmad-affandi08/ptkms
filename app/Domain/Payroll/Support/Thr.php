<?php

namespace App\Domain\Payroll\Support;

use Carbon\CarbonInterface;

/**
 * Tunjangan Hari Raya keagamaan (Permenaker 6/2016): masa kerja 12 bulan atau lebih = 1 bulan upah; 1 sampai kurang dari 12 bulan
 * = masa kerja/12 × 1 bulan upah. Upah dasar = gaji pokok + tunjangan tetap. Masa kerja dihitung bulan penuh sampai tanggal acuan
 * (umumnya hari raya); sisa hari sekurang-kurangnya `$roundDays` dibulatkan ke satu bulan (0 = tidak dibulatkan).
 */
final class Thr
{
    public static function months(CarbonInterface $joined, CarbonInterface $reference, int $roundDays = 0): int
    {
        if ($reference->lt($joined)) {
            return 0;
        }
        $months = $joined->diffInMonths($reference, true);
        $full = (int) floor($months);
        $rest = $joined->copy()->addMonths($full)->diffInDays($reference, true);

        return $full + ($roundDays > 0 && $rest >= $roundDays ? 1 : 0);
    }

    public static function amount(int $monthlyWage, CarbonInterface $joined, CarbonInterface $reference, int $roundDays = 0): int
    {
        $n = self::months($joined, $reference, $roundDays);

        return match (true) {
            $n >= 12 => $monthlyWage,
            $n >= 1 => (int) floor($monthlyWage * $n / 12),
            default => 0,
        };
    }
}
