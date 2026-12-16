<?php

namespace App\Domain\Hr\Support;

/**
 * Lembur menurut PP 35/2021 dan Kepmenakertrans 102/2004: di hari kerja paling banyak 4 jam sehari dan 18 jam seminggu;
 * batas itu tidak termasuk lembur pada libur mingguan/hari libur resmi (PP 35/2021 Pasal 26 ayat 2).
 * Pengali upah per jam (1/173 upah sebulan) naik per jam.
 */
final class Overtime
{
    public const MAX_DAILY_HOURS = 4;

    public const MAX_WEEKLY_HOURS = 18;

    /** Libur mingguan/resmi: Kepmenakertrans 102/2004 Pasal 11 menghitung pengali sampai jam ke-11. */
    public const MAX_REST_DAY_HOURS = 11;

    public const DAY_TYPES = ['workday' => 'Hari kerja', 'rest_day' => 'Libur mingguan', 'holiday' => 'Hari libur'];

    /**
     * Jam setara upah: hasil kali jam lembur dengan pengalinya.
     * Hari kerja: jam pertama 1,5x, berikutnya 2x. Libur mingguan/resmi: 2x sampai jam ke-7 (6 hari kerja) atau ke-8 (5 hari kerja),
     * 3x satu jam berikutnya, lalu 4x.
     */
    public static function weighted(float $hours, string $dayType, int $workDaysPerWeek): float
    {
        if ($dayType === 'workday') {
            return round(min($hours, 1) * 1.5 + max($hours - 1, 0) * 2, 2);
        }

        $tier = $workDaysPerWeek >= 6 ? 7 : 8;

        return round(min($hours, $tier) * 2 + min(max($hours - $tier, 0), 1) * 3 + max($hours - $tier - 1, 0) * 4, 2);
    }
}
