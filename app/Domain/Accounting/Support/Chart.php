<?php

namespace App\Domain\Accounting\Support;

use App\Domain\Accounting\Models\Account;

/** Bagan akun bawaan untuk perusahaan perdagangan alat kesehatan. Hanya dipasang bila tabel akun masih kosong; setelah itu diubah di Akuntansi › Bagan Akun. */
final class Chart
{
    /** @var list<array{0: string, 1: string, 2: string, 3?: bool}> kode, nama, jenis, kas/bank */
    public const DEFAULT = [
        ['1000', 'Kas', 'asset', true],
        ['1100', 'Bank', 'asset', true],
        ['1200', 'Piutang Usaha', 'asset'],
        ['1210', 'Piutang Karyawan', 'asset'],
        ['1300', 'Persediaan Barang Dagang', 'asset'],
        ['1400', 'PPN Masukan', 'asset'],
        ['1410', 'Pajak Dibayar Dimuka', 'asset'],
        ['1420', 'Uang Muka Pembelian', 'asset'],
        ['1500', 'Peralatan dan Kendaraan', 'asset'],
        ['1590', 'Akumulasi Penyusutan', 'asset'],
        ['2000', 'Utang Usaha', 'liability'],
        ['2100', 'Barang Diterima Belum Ditagih', 'liability'],
        ['2200', 'PPN Keluaran', 'liability'],
        ['2210', 'Utang PPh', 'liability'],
        ['2300', 'Utang Gaji dan BPJS', 'liability'],
        ['2400', 'Uang Muka Pelanggan', 'liability'],
        ['2900', 'Utang Lain-lain', 'liability'],
        ['3000', 'Modal Disetor', 'equity'],
        ['3100', 'Laba Ditahan', 'equity'],
        ['3900', 'Saldo Awal', 'equity'],
        ['4000', 'Penjualan', 'revenue'],
        ['4900', 'Pendapatan Lain-lain', 'revenue'],
        ['4910', 'Laba Selisih Kurs Terealisasi', 'revenue'],
        ['4920', 'Laba Selisih Kurs Belum Terealisasi', 'revenue'],
        ['5000', 'Harga Pokok Penjualan', 'cogs'],
        ['5100', 'Selisih Harga Pembelian', 'cogs'],
        ['5200', 'Selisih Persediaan', 'cogs'],
        ['6000', 'Beban Gaji dan Tunjangan', 'expense'],
        ['6100', 'Beban Sewa', 'expense'],
        ['6200', 'Beban Listrik, Air, dan Telekomunikasi', 'expense'],
        ['6300', 'Beban Perjalanan dan Transportasi', 'expense'],
        ['6400', 'Beban Pemasaran', 'expense'],
        ['6500', 'Beban Umum dan Administrasi', 'expense'],
        ['6600', 'Beban Penyusutan', 'expense'],
        ['6700', 'Beban Bank', 'expense'],
        ['6900', 'Beban Lain-lain', 'expense'],
        ['6910', 'Rugi Selisih Kurs Terealisasi', 'expense'],
        ['6920', 'Rugi Selisih Kurs Belum Terealisasi', 'expense'],
    ];

    public static function ensure(): void
    {
        if (Account::query()->exists()) {
            return;
        }
        foreach (self::DEFAULT as $row) {
            Account::create(['code' => $row[0], 'name' => $row[1], 'type' => $row[2], 'is_bank' => $row[3] ?? false]);
        }
    }
}
