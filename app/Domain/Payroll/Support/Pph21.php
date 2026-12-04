<?php

namespace App\Domain\Payroll\Support;

use InvalidArgumentException;

/**
 * PPh Pasal 21 pegawai tetap menurut PP 58/2023 dan PMK 168/2023:
 * Januari sampai bulan sebelum masa pajak terakhir dipotong dengan tarif efektif rata-rata (TER); masa pajak terakhir
 * (Desember, atau bulan pegawai berhenti) dihitung ulang setahun dengan tarif Pasal 17 ayat (1) huruf a UU PPh lalu dikurangi
 * yang sudah dipotong. Semua angka rupiah bulat; fungsi murni, tanpa basis data.
 */
final class Pph21
{
    public const PTKP_SELF = 54_000_000;

    public const PTKP_STEP = 4_500_000; // status kawin dan tiap tanggungan (paling banyak 3)

    public const JOB_COST_RATE = 0.05;

    public const JOB_COST_MONTHLY_CAP = 500_000; // Rp6.000.000 setahun

    /** Pasal 17 ayat (1) huruf a UU PPh: [batas atas lapisan, tarif]. */
    public const BRACKETS = [[60_000_000, 0.05], [250_000_000, 0.15], [500_000_000, 0.25], [5_000_000_000, 0.30], [PHP_INT_MAX, 0.35]];

    public const NO_TAX_ID_SURCHARGE = 1.2; // tanpa NPWP/NIK: tarif 20% lebih tinggi (Pasal 21 ayat (5) UU PPh)

    /**
     * Status PTKP sah: TK/0..3 dan K/0..3.
     *
     * @return array{married: bool, dependents: int}
     */
    public static function parse(string $status): array
    {
        if (! preg_match('#^(TK|K)/([0-3])$#', $status, $m)) {
            throw new InvalidArgumentException("Status PTKP tidak dikenal: {$status}");
        }

        return ['married' => $m[1] === 'K', 'dependents' => (int) $m[2]];
    }

    /** Status PTKP dari data karyawan: kawin/tidak dan jumlah tanggungan (0 sampai 3); K/I diperlakukan sebagai K. */
    public static function statusFor(?string $marital, int $dependents): string
    {
        return (str_starts_with((string) $marital, 'K') ? 'K' : 'TK').'/'.max(0, min(3, $dependents));
    }

    public static function ptkp(string $status): int
    {
        ['married' => $married, 'dependents' => $n] = self::parse($status);

        return self::PTKP_SELF + ($married ? self::PTKP_STEP : 0) + $n * self::PTKP_STEP;
    }

    /** Kategori TER: A (TK/0, TK/1, K/0), B (TK/2, TK/3, K/1, K/2), C (K/3). */
    public static function category(string $status): string
    {
        ['married' => $married, 'dependents' => $n] = self::parse($status);
        $points = ($married ? 1 : 0) + $n; // TK/0=0 K/0=1 TK/1=1 | TK/2=2 TK/3=3 K/1=2 K/2=3 | K/3=4

        return match (true) {
            $points <= 1 => 'A',
            $points <= 3 => 'B',
            default => 'C',
        };
    }

    /** PPh bulanan dengan TER: tarif lapisan dikali penghasilan bruto sebulan, dibulatkan ke bawah ke rupiah. */
    public static function ter(string $status, int|float $gross, bool $noTaxId = false): int
    {
        $rate = TerTables::rate(self::category($status), $gross);

        return self::surcharge((int) floor($gross * $rate / 100), $noTaxId);
    }

    /** Pajak setahun menurut Pasal 17 atas penghasilan kena pajak (dibulatkan ke bawah ke ribuan penuh). */
    public static function progressive(int|float $taxable): int
    {
        $left = (int) (floor($taxable / 1000) * 1000);
        $tax = 0.0;
        $floor = 0;
        foreach (self::BRACKETS as [$limit, $rate]) {
            if ($left <= 0) {
                break;
            }
            $slice = min($left, $limit - $floor);
            $tax += $slice * $rate;
            $left -= $slice;
            $floor = $limit;
        }

        return (int) floor($tax);
    }

    /**
     * Penghitungan ulang di masa pajak terakhir.
     *
     * @param  int  $grossYtd  penghasilan bruto sejak awal tahun (atau sejak mulai bekerja) sampai bulan ini
     * @param  int  $deductionsYtd  pengurang selain biaya jabatan sejak awal tahun: iuran JHT dan JP bagian pegawai, dan zakat wajib bila dibayar lewat pemberi kerja
     * @param  int  $months  jumlah bulan bekerja pada tahun pajak sampai bulan ini (batas biaya jabatan Rp500.000 per bulan)
     * @param  int  $withheld  PPh 21 yang sudah dipotong pada masa pajak sebelumnya
     * @return array{gross: int, job_cost: int, deductions: int, net: int, ptkp: int, taxable: int, annual_tax: int, withheld: int, due: int}
     */
    public static function finalMonth(string $status, int $grossYtd, int $deductionsYtd, int $months, int $withheld, bool $noTaxId = false): array
    {
        $jobCost = (int) min(floor($grossYtd * self::JOB_COST_RATE), self::JOB_COST_MONTHLY_CAP * max(1, $months));
        $net = max(0, $grossYtd - $jobCost - $deductionsYtd);
        $ptkp = self::ptkp($status);
        $taxable = (int) (floor(max(0, $net - $ptkp) / 1000) * 1000);
        $annual = self::surcharge(self::progressive($taxable), $noTaxId);

        return [
            'gross' => $grossYtd, 'job_cost' => $jobCost, 'deductions' => $deductionsYtd, 'net' => $net, 'ptkp' => $ptkp,
            'taxable' => $taxable, 'annual_tax' => $annual, 'withheld' => $withheld, 'due' => $annual - $withheld,
        ];
    }

    /**
     * Tunjangan pajak (gross up): perusahaan menanggung PPh 21, sehingga pajak itu sendiri jadi penghasilan bruto tambahan.
     * Mencari T sehingga T = pajak(bruto + T). `$taxOn` menerima T dan mengembalikan pajak atas bruto yang sudah memuat T.
     *
     * @param  callable(int): int  $taxOn
     */
    public static function grossUp(callable $taxOn): int
    {
        $allowance = 0;
        for ($i = 0; $i < 60; $i++) {
            $next = max(0, $taxOn($allowance));
            if ($next === $allowance) {
                return $allowance;
            }
            $allowance = $next;
        }

        return $allowance; // tangga TER bisa berayun satu rupiah; pakai nilai terakhir yang stabil
    }

    private static function surcharge(int $tax, bool $noTaxId): int
    {
        return $noTaxId ? (int) floor($tax * self::NO_TAX_ID_SURCHARGE) : $tax;
    }
}
