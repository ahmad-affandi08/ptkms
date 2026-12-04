<?php

namespace App\Domain\Sales\Support;

use App\Models\Setting;

/** Aturan penjualan yang boleh diatur perusahaan (Penjualan › Aturan Penjualan). */
final class SalesSettings
{
    public const DEFAULTS = [
        'ppn_rate' => 11,              // PPN efektif barang/jasa kena pajak umum (tarif 12% x DPP nilai lain 11/12); atur sesuai ketentuan terbaru
        'discount_sales_max' => 5,     // diskon tertinggi (%) yang boleh dijanjikan sales tanpa persetujuan
        'discount_manager_max' => 10,  // di atas ini butuh Direktur
        'quote_valid_days' => 30,
        'expiry_alert_days' => 90,     // peringatan barang atau izin edar yang kedaluwarsa dalam sekian hari
        'terms' => "1. Harga dalam Rupiah dan belum termasuk biaya pengiriman kecuali dinyatakan lain.\n2. Pembayaran sesuai termin yang disepakati.\n3. Garansi sesuai ketentuan pabrikan.\n4. Penawaran berlaku sampai tanggal yang tertera.",
        'payment_info' => '',          // rekening bank untuk pembayaran, tampil di faktur
    ];

    public static function get(string $key): mixed
    {
        return Setting::get('sales')[$key] ?? self::DEFAULTS[$key];
    }
}
