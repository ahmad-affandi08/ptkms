<?php

namespace App\Domain\Payroll\Support;

use App\Models\Setting;

/**
 * Aturan penggajian yang bisa diperbarui perusahaan (Penggajian › Aturan Penggajian). Tarif BPJS, batas upah, dan pembagi lembur
 * ada di sini karena berubah oleh peraturan; angka pajak (TER, Pasal 17, PTKP) ada di kode karena berasal dari peraturan pemerintah.
 */
final class PayrollSettings
{
    public const DEFAULTS = [
        // BPJS Kesehatan (Perpres 82/2018 jo. 64/2020 Pasal 30 dan 32): 5% dari upah, 4% pemberi kerja + 1% pekerja, batas upah Rp12.000.000.
        'kes_employer_pct' => 4.0, 'kes_employee_pct' => 1.0, 'kes_cap' => 12_000_000,
        // BPJS Ketenagakerjaan: JHT 3,7% + 2% (PP 46/2015); JP 2% + 1% (PP 45/2015) dengan batas upah Rp11.086.300 sejak Maret 2026
        // (naik tiap Maret: perbarui dari surat BPJS Ketenagakerjaan); JKK 0,24% (kelompok risiko sangat rendah; kantor dagang; rentang
        // 0,24–1,74%), JKM 0,30% (PP 44/2015).
        'jht_employer_pct' => 3.7, 'jht_employee_pct' => 2.0,
        'jp_employer_pct' => 2.0, 'jp_employee_pct' => 1.0, 'jp_cap' => 11_086_300,
        'jkk_rate' => 0.24, 'jkm_pct' => 0.30,
        // Lembur: upah sejam = 1/173 upah sebulan (PP 35/2021, Kepmenakertrans 102/2004).
        'overtime_divisor' => 173,
        // Potongan alfa: upah tetap dibagi hari kerja pada bulan itu, dikali hari alfa. false = tidak dipotong otomatis.
        'absence_deduction' => true,
        // THR: bulan penuh; sisa hari sekurang-kurangnya sekian dibulatkan ke satu bulan (0 = tidak dibulatkan).
        'thr_round_days' => 0,
        // Tanggal pembayaran gaji (hari dalam bulan) dan pembulatan gaji bersih ke bawah ke kelipatan rupiah (1 = tidak dibulatkan).
        'pay_day' => 25, 'net_round' => 1,
    ];

    public static function get(string $key): mixed
    {
        return Setting::get('payroll')[$key] ?? self::DEFAULTS[$key];
    }

    /** @return array<string, mixed> */
    public static function all(): array
    {
        return [...self::DEFAULTS, ...array_intersect_key(Setting::get('payroll'), self::DEFAULTS)];
    }
}
