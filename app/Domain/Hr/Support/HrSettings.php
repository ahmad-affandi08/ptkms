<?php

namespace App\Domain\Hr\Support;

use App\Models\Setting;

/** Aturan SDM yang boleh disesuaikan perusahaan (Sistem › Pengaturan SDM); selain ini aturannya tetap menurut peraturan. */
final class HrSettings
{
    public const DEFAULTS = [
        'annual_days' => 12,           // hak cuti tahunan per tahun masa kerja (UU 13/2003 Pasal 79, paling sedikit 12)
        'leave_expiry_months' => 12,   // 0 = tidak hangus
        'require_selfie' => true,
        'max_accuracy_m' => 200,       // lokasi GPS dengan akurasi lebih buruk ditolak
        'correction_window_days' => 14,
        'attendance_start' => null,    // tanggal mulai wajib absen; hari sebelumnya tidak dihitung alfa. Kosong = tanggal absensi pertama
        'overtime_back_days' => 7,     // lembur boleh diajukan paling lama sekian hari setelah kejadian
    ];

    public static function get(string $key): mixed
    {
        return Setting::get('hr')[$key] ?? self::DEFAULTS[$key];
    }
}
