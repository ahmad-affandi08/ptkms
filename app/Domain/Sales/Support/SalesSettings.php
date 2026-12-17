<?php

namespace App\Domain\Sales\Support;

use App\Domain\Sales\Models\Invoice;
use App\Models\Setting;
use DomainException;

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
        'tax_serial_prefix' => null,   // NSFP dari DJP, mis. "010.000-26."; kosong = nomor faktur pajak diisi manual
        'tax_serial_start' => null,
        'tax_serial_end' => null,
        'tax_serial_next' => null,     // penunjuk otomatis; hanya bergeser saat nomor diambil atau rentang diganti
    ];

    /** @return array{prefix: string, next: ?int, end: int, remaining: int}|null null bila rentang belum diatur */
    public static function taxSerial(): ?array
    {
        $s = Setting::get('sales');
        if (blank($s['tax_serial_prefix'] ?? null) || blank($s['tax_serial_start'] ?? null) || blank($s['tax_serial_end'] ?? null)) {
            return null;
        }
        $next = (int) ($s['tax_serial_next'] ?? $s['tax_serial_start']);

        return ['prefix' => $s['tax_serial_prefix'], 'next' => $next <= (int) $s['tax_serial_end'] ? $next : null, 'end' => (int) $s['tax_serial_end'], 'remaining' => max(0, (int) $s['tax_serial_end'] - $next + 1)];
    }

    /**
     * Ambil nomor seri berikutnya dan majukan penunjuk. Dipanggil di dalam transaksi pemanggil; baris pengaturan dikunci agar tidak ada nomor kembar.
     * Penunjuk hanya maju: nomor faktur yang dibatalkan TIDAK dipakai ulang (DJP tidak mengizinkan nomor seri dipakai dua kali).
     */
    public static function takeTaxSerial(): string
    {
        $row = Setting::lockForUpdate()->firstOrNew(['key' => 'sales']);
        $v = $row->value ?? [];
        filled($v['tax_serial_prefix'] ?? null) && filled($v['tax_serial_start'] ?? null) && filled($v['tax_serial_end'] ?? null) || throw new DomainException('Nomor seri faktur pajak belum diatur di Aturan Penjualan.');

        $next = (int) ($v['tax_serial_next'] ?? $v['tax_serial_start']);
        // Lewati nomor yang sudah terpakai karena diketik manual dari e-Faktur.
        while ($next <= (int) $v['tax_serial_end'] && Invoice::where('tax_invoice_no', $v['tax_serial_prefix'].str_pad((string) $next, 8, '0', STR_PAD_LEFT))->exists()) {
            $next++;
        }
        $next <= (int) $v['tax_serial_end'] || throw new DomainException('Nomor seri faktur pajak habis. Minta rentang baru ke KPP lalu isi di Aturan Penjualan.');

        $row->update(['value' => [...$v, 'tax_serial_next' => $next + 1]]);

        return $v['tax_serial_prefix'].str_pad((string) $next, 8, '0', STR_PAD_LEFT);
    }

    public static function get(string $key): mixed
    {
        return Setting::get('sales')[$key] ?? self::DEFAULTS[$key];
    }
}
