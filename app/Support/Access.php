<?php

namespace App\Support;

use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Katalog hak akses. Izin ditulis di sini (kode yang memeriksanya ada di kode juga), sedangkan peran dan
 * isinya disimpan di database sehingga bisa diubah dari dashboard (Sistem → Peran).
 *
 * `access:sync` menambah izin baru dan membuat peran bawaan yang belum ada; peran yang sudah ada TIDAK ditimpa.
 */
final class Access
{
    public const DIREKTUR = 'Direktur';

    public const ADMIN_SISTEM = 'Admin Sistem';

    public const MANAJER = 'Manajer';

    public const SALES = 'Sales';

    public const ADMIN_OPERASIONAL = 'Admin Operasional';

    public const TEKNISI = 'Teknisi';

    public const GUDANG = 'Gudang & Pembelian';

    public const KEUANGAN = 'Keuangan';

    public const SDM = 'SDM';

    public const KARYAWAN = 'Karyawan';

    /** Peran bawaan: tidak bisa dihapus atau diganti namanya. Direktur selalu memegang semua izin. Layanan mandiri karyawan (absen, cuti, lembur sendiri) tidak butuh izin: cukup punya data karyawan aktif. */
    public const SYSTEM_ROLES = [
        self::DIREKTUR, self::ADMIN_SISTEM, self::MANAJER, self::SALES, self::ADMIN_OPERASIONAL,
        self::TEKNISI, self::GUDANG, self::KEUANGAN, self::SDM, self::KARYAWAN,
    ];

    /** @var array<string, array<string, string>> modul => [izin => penjelasan] */
    public const PERMISSIONS = [
        'Konten situs' => [
            'konten.kelola' => 'Mengelola konten situs publik dan pesan masuk',
        ],
        'Servis' => [
            'servis.kerjakan' => 'Membuka dan mengisi laporan servis yang ditugaskan kepadanya',
            'servis.kelola' => 'Membuat, menugaskan, dan melihat semua laporan servis; membuka kembali laporan selesai; mitra rumah sakit',
            'servis.hapus' => 'Menghapus laporan servis',
        ],
        'Keuangan' => [
            'voucher.buat' => 'Membuat dan mengajukan voucher (miliknya sendiri)',
            'voucher.periksa' => 'Memeriksa voucher: menyetujui atau menolak',
            'voucher.tandatangan' => 'Menandatangani voucher yang sudah disetujui',
            'voucher.lihat-semua' => 'Melihat semua voucher tanpa wewenang apa pun atasnya',
        ],
        'Penjualan' => [
            'pelanggan.kelola' => 'Menambah dan mengubah pelanggan dan prospek (miliknya sendiri)',
            'pelanggan.lihat-semua' => 'Melihat semua pelanggan dan prospek, termasuk milik sales lain',
            'penjualan.kelola' => 'Membuat penawaran dan pesanan penjualan (miliknya sendiri)',
            'penjualan.lihat-tim' => 'Melihat prospek, penawaran, dan pesanan milik bawahan',
            'penjualan.lihat-semua' => 'Melihat semua prospek, penawaran, dan pesanan',
            'penjualan.setujui-diskon' => 'Menyetujui penawaran dengan diskon di atas batas sales sampai batas manajer',
            'penjualan.diskon-bebas' => 'Menyetujui diskon di atas batas manajer dan harga di bawah harga pokok',
            'harga-beli.lihat' => 'Melihat harga pokok dan margin barang',
            'penjualan.pengaturan' => 'Mengatur batas diskon, PPN, dan syarat penawaran',
        ],
        'Stok & Pengiriman' => [
            'stok.lihat' => 'Melihat barang, stok, dan pergerakannya',
            'stok.kelola' => 'Mengelola barang, gudang, penerimaan barang, dan penyesuaian stok',
            'pengiriman.kelola' => 'Membuat surat jalan dan mengirim barang pesanan',
        ],
        'Pembelian' => [
            'pembelian.lihat' => 'Melihat pemasok, pesanan pembelian, tagihan pemasok, dan pembayarannya',
            'pemasok.kelola' => 'Menambah dan mengubah pemasok (termasuk rekening bank)',
            'pembelian.kelola' => 'Membuat pesanan pembelian dan menerima barangnya',
            'pembelian.setujui' => 'Menyetujui pesanan pembelian di atas batas persetujuan',
            'pembelian.pengaturan' => 'Mengatur batas persetujuan pembelian dan toleransi selisih harga',
            'hutang.kelola' => 'Mencatat tagihan pemasok dan mengajukan pembayaran',
            'hutang.setujui' => 'Melepas tagihan yang ditahan dan menyetujui pembayaran ke pemasok',
        ],
        'Akuntansi' => [
            'akuntansi.lihat' => 'Melihat jurnal, buku besar, neraca saldo, laba rugi, dan neraca',
            'akuntansi.jurnal' => 'Membuat jurnal manual (saldo awal, penyesuaian) dan membalik jurnal',
            'akuntansi.pengaturan' => 'Mengatur bagan akun, akun jurnal otomatis, tanggal mulai, dan tutup buku',
            'aset.kelola' => 'Mencatat aset tetap, menjurnalkan penyusutan bulanan, dan melepas aset',
            'anggaran.kelola' => 'Menyusun dan mengubah anggaran tahunan per akun',
            'kurs.kelola' => 'Mengelola mata uang dan kurs harian serta menjalankan revaluasi kurs akhir periode',
        ],
        'Piutang' => [
            'faktur.kelola' => 'Membuat faktur penjualan dan mencatat pembayaran pelanggan',
        ],
        'SDM' => [
            'karyawan.lihat' => 'Melihat daftar dan profil karyawan (tanpa data sensitif)',
            'karyawan.kelola' => 'Menambah dan mengubah karyawan, kontrak, dan dokumen; menonaktifkan karyawan',
            'karyawan.data-sensitif' => 'Melihat dan mengubah NIK, NPWP, nomor BPJS, dan rekening bank karyawan',
            'absensi.lihat-tim' => 'Melihat absensi bawahan dan menyetujui koreksi absen mereka',
            'absensi.kelola' => 'Melihat semua absensi, mengoreksi, dan mengunduh rekap',
            'cuti.setujui-tim' => 'Menyetujui cuti dan izin bawahan (tahap atasan)',
            'cuti.kelola' => 'Melihat semua pengajuan cuti, menyetujui (tahap SDM), mengatur saldo dan jenis cuti',
            'lembur.setujui-tim' => 'Menyetujui lembur bawahan',
            'lembur.kelola' => 'Melihat dan menyetujui semua pengajuan lembur',
            'perjalanan.setujui' => 'Menjadi atasan penyetuju perjalanan dinas (muncul sebagai pilihan atasan pada pengajuan)',
            'perjalanan.lihat-semua' => 'Melihat dan mencetak semua pengajuan perjalanan dinas',
            'perjalanan.cairkan' => 'Membuat voucher pencairan uang muka dari perjalanan dinas yang sudah disetujui',
            'klaim.setujui-tim' => 'Menyetujui klaim biaya bawahan',
            'klaim.kelola' => 'Melihat dan menyetujui semua klaim biaya karyawan',
            'klaim.cairkan' => 'Membuat voucher pembayaran dari klaim biaya yang sudah disetujui',
            'pinjaman.setujui-tim' => 'Menyetujui pengajuan pinjaman bawahan',
            'pinjaman.kelola' => 'Melihat dan menyetujui semua pengajuan pinjaman karyawan',
            'pinjaman.cairkan' => 'Membuat voucher pencairan dari pinjaman karyawan yang sudah disetujui',
            'pengumuman.kelola' => 'Menulis, mengubah, dan menghapus pengumuman untuk karyawan',
            'rekrutmen.kelola' => 'Mengelola lowongan, kandidat, penerimaan karyawan baru, dan daftar onboarding',
            'kinerja.kelola' => 'Membuka siklus penilaian kinerja dan melihat semua hasilnya; menilai karyawan yang tidak punya atasan',
            'sdm.pengaturan' => 'Mengatur data induk SDM: departemen, lokasi kerja, jadwal, hari libur, dan aturan cuti',
        ],
        'Penggajian' => [
            'gaji.lihat' => 'Melihat periode gaji, slip semua karyawan, dan laporan penggajian (PPh 21, BPJS)',
            'gaji.kelola' => 'Mengatur gaji dan komponen karyawan; membuat, menghitung, dan menghapus draf periode gaji; mengisi THR dan penyesuaian',
            'gaji.setujui' => 'Menyetujui periode gaji dan menandainya dibayar (tidak bisa menyetujui periode yang dibuatnya sendiri)',
            'gaji.pengaturan' => 'Mengatur tarif BPJS, batas upah, dan aturan penggajian',
        ],
        'Sistem' => [
            'pengguna.kelola' => 'Mengelola semua akun pengguna',
            'pengguna.kelola-teknisi' => 'Mengelola akun yang hanya berperan Teknisi',
            'peran.kelola' => 'Mengatur peran dan hak akses',
            'pengaturan.kelola' => 'Mengubah pengaturan situs',
            'audit.lihat' => 'Melihat log audit: siapa mengubah apa dan kapan',
            'bantuan.kelola' => 'Menulis artikel Pusat Bantuan dan mengatur nomor WhatsApp admin',
        ],
    ];

    /** @return array<string, list<string>> nama peran => izin bawaan */
    public static function defaults(): array
    {
        return [
            self::DIREKTUR => self::all(),
            self::ADMIN_SISTEM => ['pengguna.kelola', 'pengaturan.kelola', 'bantuan.kelola'],
            self::MANAJER => ['voucher.periksa', 'absensi.lihat-tim', 'cuti.setujui-tim', 'lembur.setujui-tim', 'klaim.setujui-tim', 'pinjaman.setujui-tim', 'perjalanan.setujui', 'penjualan.kelola', 'penjualan.lihat-tim', 'penjualan.setujui-diskon', 'harga-beli.lihat', 'pembelian.lihat', 'pembelian.setujui', 'hutang.setujui', 'akuntansi.lihat'],
            self::SALES => ['pelanggan.kelola', 'penjualan.kelola'],
            self::ADMIN_OPERASIONAL => ['konten.kelola', 'servis.kelola', 'pengguna.kelola-teknisi', 'pelanggan.kelola', 'pelanggan.lihat-semua', 'penjualan.kelola', 'penjualan.lihat-semua', 'stok.lihat', 'pengiriman.kelola'],
            self::TEKNISI => ['servis.kerjakan'],
            self::GUDANG => ['stok.lihat', 'stok.kelola', 'pengiriman.kelola', 'pembelian.lihat', 'pemasok.kelola', 'pembelian.kelola'],
            self::KEUANGAN => ['voucher.buat', 'faktur.kelola', 'pelanggan.lihat-semua', 'penjualan.lihat-semua', 'harga-beli.lihat', 'pembelian.lihat', 'hutang.kelola', 'akuntansi.lihat', 'akuntansi.jurnal', 'aset.kelola', 'anggaran.kelola', 'kurs.kelola', 'gaji.lihat', 'gaji.setujui', 'perjalanan.lihat-semua', 'perjalanan.cairkan', 'klaim.cairkan', 'pinjaman.cairkan'],
            self::SDM => ['karyawan.lihat', 'karyawan.kelola', 'karyawan.data-sensitif', 'absensi.kelola', 'cuti.kelola', 'lembur.kelola', 'klaim.kelola', 'pinjaman.kelola', 'pengumuman.kelola', 'kinerja.kelola', 'rekrutmen.kelola', 'perjalanan.lihat-semua', 'sdm.pengaturan', 'gaji.lihat', 'gaji.kelola', 'bantuan.kelola'],
            self::KARYAWAN => [],
        ];
    }

    /** @return list<string> */
    public static function all(): array
    {
        return array_merge(...array_map('array_keys', array_values(self::PERMISSIONS)));
    }

    /** Menyelaraskan tabel dengan katalog; aman dijalankan berulang kali (saat deploy dan di tes). */
    public static function sync(): void
    {
        $permissions = self::all();
        $added = [];
        foreach ($permissions as $name) {
            Permission::findOrCreate($name, 'web')->wasRecentlyCreated && $added[] = $name;
        }
        Permission::whereNotIn('name', $permissions)->get()->each->delete();

        foreach (self::defaults() as $name => $grant) {
            $role = Role::where('name', $name)->where('guard_name', 'web')->first();
            $fresh = ! $role;
            $role ??= Role::create(['name' => $name, 'guard_name' => 'web']);

            if ($name === self::DIREKTUR) {
                $role->givePermissionTo(array_diff($permissions, $role->permissions->pluck('name')->all()));
            } elseif ($fresh) {
                $role->syncPermissions($grant);
            } else {
                // Izin yang baru masuk katalog ikut diberikan ke peran bawaan yang memuatnya; izin lama tidak diutak-atik.
                $role->givePermissionTo(array_intersect($grant, $added));
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
