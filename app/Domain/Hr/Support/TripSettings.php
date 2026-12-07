<?php

namespace App\Domain\Hr\Support;

use App\Models\Setting;

/** Aturan perjalanan dinas yang boleh disesuaikan perusahaan (SDM › Aturan Perjalanan Dinas); tiap pengajuan masih boleh mengubah tarifnya. */
final class TripSettings
{
    public const DEFAULTS = [
        'meal_rate' => 100000,         // uang makan per hari (rupiah)
        'hotel_cap' => 600000,         // batas wajar tarif hotel per malam; di atasnya wajib ada alasan
        'final_approver_id' => null,   // atasan kedua bawaan (mis. Direktur); kosong = persetujuan satu tahap
        'back_days' => 14,             // perjalanan boleh diajukan paling lama sekian hari setelah berangkat
        'max_days' => 31,              // lama perjalanan paling banyak
    ];

    public static function get(string $key): mixed
    {
        return Setting::get('trip')[$key] ?? self::DEFAULTS[$key];
    }
}
