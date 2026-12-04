<?php

namespace App\Domain\Payroll\Support;

/**
 * Iuran BPJS Ketenagakerjaan (JHT, JP, JKK, JKM) dan BPJS Kesehatan atas upah (gaji pokok + tunjangan tetap).
 * Tarif dan batas upah ada di PayrollSettings supaya bisa diperbarui tanpa mengubah kode (batas upah JP naik tiap Maret).
 */
final class Bpjs
{
    /**
     * @param  array{kes?: bool, jht?: bool, jp?: bool, jkk?: bool, jkm?: bool, jkk_rate?: float|null}  $enrolled
     * @param  array<string, mixed>  $s  pengaturan (PayrollSettings::all())
     * @return array{wage_kes: int, wage_jp: int, kes_employer: int, kes_employee: int, jht_employer: int, jht_employee: int, jp_employer: int, jp_employee: int, jkk: int, jkm: int}
     */
    public static function compute(int $wage, array $enrolled, array $s): array
    {
        $on = fn (string $k): bool => (bool) ($enrolled[$k] ?? false);
        $pct = fn (int $base, float $rate): int => (int) round($base * $rate / 100);
        $wageKes = (int) min($wage, $s['kes_cap']);
        $wageJp = (int) min($wage, $s['jp_cap']);
        $jkkRate = $enrolled['jkk_rate'] ?? $s['jkk_rate'];

        return [
            'wage_kes' => $on('kes') ? $wageKes : 0,
            'wage_jp' => $on('jp') ? $wageJp : 0,
            'kes_employer' => $on('kes') ? $pct($wageKes, $s['kes_employer_pct']) : 0,
            'kes_employee' => $on('kes') ? $pct($wageKes, $s['kes_employee_pct']) : 0,
            'jht_employer' => $on('jht') ? $pct($wage, $s['jht_employer_pct']) : 0,
            'jht_employee' => $on('jht') ? $pct($wage, $s['jht_employee_pct']) : 0,
            'jp_employer' => $on('jp') ? $pct($wageJp, $s['jp_employer_pct']) : 0,
            'jp_employee' => $on('jp') ? $pct($wageJp, $s['jp_employee_pct']) : 0,
            'jkk' => $on('jkk') ? $pct($wage, (float) $jkkRate) : 0,
            'jkm' => $on('jkm') ? $pct($wage, $s['jkm_pct']) : 0,
        ];
    }
}
