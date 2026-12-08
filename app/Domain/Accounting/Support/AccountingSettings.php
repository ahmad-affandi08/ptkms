<?php

namespace App\Domain\Accounting\Support;

use App\Domain\Accounting\Models\Account;
use App\Models\Setting;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;

/** Pengaturan akuntansi: akun mana yang dipakai tiap jurnal otomatis, tanggal mulai pencatatan, dan tanggal tutup buku. */
final class AccountingSettings
{
    /** @var array<string, array{0: string, 1: string}> kunci => [kode bawaan, keterangan] */
    public const ACCOUNTS = [
        'receivable' => ['1200', 'Piutang usaha (faktur penjualan)'],
        'payable' => ['2000', 'Utang usaha (tagihan pemasok)'],
        'inventory' => ['1300', 'Persediaan barang dagang'],
        'grni' => ['2100', 'Barang diterima belum ditagih'],
        'revenue' => ['4000', 'Penjualan'],
        'cogs' => ['5000', 'Harga pokok penjualan'],
        'vat_out' => ['2200', 'PPN keluaran'],
        'vat_in' => ['1400', 'PPN masukan'],
        'ppv' => ['5100', 'Selisih harga pembelian'],
        'stock_diff' => ['5200', 'Selisih persediaan (penyesuaian stok)'],
        'cash' => ['1000', 'Kas bawaan (pembayaran tunai)'],
        'bank' => ['1100', 'Bank bawaan (transfer, giro, voucher)'],
        'expense' => ['6500', 'Beban bawaan (tagihan langsung dan voucher tanpa akun)'],
        'payroll_expense' => ['6000', 'Beban gaji dan tunjangan'],
        'payroll_payable' => ['2300', 'Utang gaji dan BPJS'],
        'payroll_tax' => ['2210', 'Utang PPh 21'],
        'employee_receivable' => ['1210', 'Piutang karyawan (kasbon)'],
        'customer_deposit' => ['2400', 'Saldo kredit pelanggan (retur melebihi tagihan)'],
        'supplier_deposit' => ['1420', 'Piutang ke pemasok (retur melebihi tagihan)'],
        'fx_gain' => ['4910', 'Laba selisih kurs terealisasi'],
        'fx_loss' => ['6910', 'Rugi selisih kurs terealisasi'],
        'fx_unrealized_gain' => ['4920', 'Laba selisih kurs belum terealisasi (revaluasi)'],
        'fx_unrealized_loss' => ['6920', 'Rugi selisih kurs belum terealisasi (revaluasi)'],
        'fixed_asset' => ['1500', 'Aset tetap bawaan (harga perolehan)'],
        'accum_depreciation' => ['1590', 'Akumulasi penyusutan bawaan'],
        'depreciation_expense' => ['6600', 'Beban penyusutan bawaan'],
        'asset_gain' => ['4900', 'Laba pelepasan aset tetap'],
        'asset_loss' => ['6900', 'Rugi pelepasan aset tetap'],
    ];

    /** Akun untuk satu kunci; bagan akun bawaan dipasang otomatis bila belum ada. */
    public static function account(string $key): Account
    {
        Chart::ensure();
        $code = Setting::get('accounting')[$key] ?? self::ACCOUNTS[$key][0];

        return Account::where('code', $code)->first() ?? throw new DomainException('Akun '.self::ACCOUNTS[$key][1]." (kode $code) tidak ada; atur di Akuntansi › Aturan Akuntansi.");
    }

    /** Dokumen bertanggal sebelum ini tidak dijurnalkan (saldonya masuk lewat saldo awal). */
    public static function startDate(): ?CarbonInterface
    {
        $date = Setting::get('accounting')['start_date'] ?? null;

        return $date ? CarbonImmutable::parse($date) : null;
    }

    /** Jurnal bertanggal sampai tanggal ini ditolak (buku sudah ditutup). */
    public static function lockedUntil(): ?CarbonInterface
    {
        $date = Setting::get('accounting')['locked_until'] ?? null;

        return $date ? CarbonImmutable::parse($date) : null;
    }
}
