<?php

namespace App\Domain\Purchasing\Support;

use App\Models\Setting;

/** Aturan pembelian yang boleh diatur perusahaan (Pembelian › Aturan Pembelian). */
final class PurchaseSettings
{
    public const DEFAULTS = [
        'po_approval_threshold' => 10000000, // pesanan di atas nilai ini (Rp, termasuk PPN) butuh persetujuan
        'bill_tolerance_pct' => 2,           // selisih harga tagihan terhadap pesanan (%); lebih dari ini tagihan ditahan
        'terms' => "1. Barang harus sesuai spesifikasi dan disertai surat jalan serta faktur asli.\n2. Pembayaran sesuai termin yang disepakati setelah barang dan faktur diterima.\n3. Barang yang tidak sesuai dapat dikembalikan.",
    ];

    public static function get(string $key): mixed
    {
        return Setting::get('purchasing')[$key] ?? self::DEFAULTS[$key];
    }
}
