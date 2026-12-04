<?php

namespace App\Domain\Payroll\Support;

/**
 * Tarif efektif rata-rata (TER) bulanan PPh Pasal 21, Lampiran huruf A, B, dan C Peraturan Pemerintah 58 Tahun 2023.
 * Disalin dari salinan resmi (jdih.kemenkeu.go.id), jumlah lapisan dan angka diperiksa terhadap contoh di Lampiran PMK 168/2023
 * (tes: tests/Unit/PayrollPph21Test). Format: batas atas penghasilan bruto sebulan (inklusif) per lapisan dan tarifnya dalam persen;
 * lapisan terakhir tanpa batas atas.
 */
final class TerTables
{
    /** batas atas tiap lapisan, berurutan; lapisan terakhir tanpa batas atas */
    public const LIMITS = [
        'A' => [5_400_000, 5_650_000, 5_950_000, 6_300_000, 6_750_000, 7_500_000, 8_550_000, 9_650_000, 10_050_000, 10_350_000, 10_700_000, 11_050_000, 11_600_000, 12_500_000, 13_750_000, 15_100_000, 16_950_000, 19_750_000, 24_150_000, 26_450_000, 28_000_000, 30_050_000, 32_400_000, 35_400_000, 39_100_000, 43_850_000, 47_800_000, 51_400_000, 56_300_000, 62_200_000, 68_600_000, 77_500_000, 89_000_000, 103_000_000, 125_000_000, 157_000_000, 206_000_000, 337_000_000, 454_000_000, 550_000_000, 695_000_000, 910_000_000, 1_400_000_000],
        'B' => [6_200_000, 6_500_000, 6_850_000, 7_300_000, 9_200_000, 10_750_000, 11_250_000, 11_600_000, 12_600_000, 13_600_000, 14_950_000, 16_400_000, 18_450_000, 21_850_000, 26_000_000, 27_700_000, 29_350_000, 31_450_000, 33_950_000, 37_100_000, 41_100_000, 45_800_000, 49_500_000, 53_800_000, 58_500_000, 64_000_000, 71_000_000, 80_000_000, 93_000_000, 109_000_000, 129_000_000, 163_000_000, 211_000_000, 374_000_000, 459_000_000, 555_000_000, 704_000_000, 957_000_000, 1_405_000_000],
        'C' => [6_600_000, 6_950_000, 7_350_000, 7_800_000, 8_850_000, 9_800_000, 10_950_000, 11_200_000, 12_050_000, 12_950_000, 14_150_000, 15_550_000, 17_050_000, 19_500_000, 22_700_000, 26_600_000, 28_100_000, 30_100_000, 32_600_000, 35_400_000, 38_900_000, 43_000_000, 47_400_000, 51_200_000, 55_800_000, 60_400_000, 66_700_000, 74_500_000, 83_200_000, 95_600_000, 110_000_000, 134_000_000, 169_000_000, 221_000_000, 390_000_000, 463_000_000, 561_000_000, 709_000_000, 965_000_000, 1_419_000_000],
    ];

    /** tarif (persen) tiap lapisan: satu lebih banyak daripada batas atasnya */
    public const RATES = [
        'A' => [0, 0.25, 0.5, 0.75, 1, 1.25, 1.5, 1.75, 2, 2.25, 2.5, 3, 3.5, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23, 24, 25, 26, 27, 28, 29, 30, 31, 32, 33, 34],
        'B' => [0, 0.25, 0.5, 0.75, 1, 1.5, 2, 2.5, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23, 24, 25, 26, 27, 28, 29, 30, 31, 32, 33, 34],
        'C' => [0, 0.25, 0.5, 0.75, 1, 1.25, 1.5, 1.75, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 18, 19, 20, 21, 22, 23, 24, 25, 26, 27, 28, 29, 30, 31, 32, 33, 34],
    ];

    /** @return list<int> */
    public static function limits(string $category): array
    {
        return self::LIMITS[$category];
    }

    /** @return list<float|int> */
    public static function rates(string $category): array
    {
        return self::RATES[$category];
    }

    /** Tarif (persen) untuk penghasilan bruto sebulan pada kategori A, B, atau C. */
    public static function rate(string $category, int|float $gross): float
    {
        $rates = self::rates($category);
        foreach (self::limits($category) as $i => $limit) {
            if ($gross <= $limit) {
                return (float) $rates[$i];
            }
        }

        return (float) end($rates);
    }
}
