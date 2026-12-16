<?php

namespace App\Domain\Mobile\Support;

use App\Domain\Hr\Support\Staff;
use App\Models\User;
use App\Support\Access;
use App\Support\WebPushKeys;
use Illuminate\Support\Facades\Route;

/** Kerangka aplikasi mobile bagi satu pengguna: tab navigasi bawah yang boleh dipakainya dan tautan umum. */
final class Shell
{
    /** Izin yang membuka kotak Persetujuan: atasan tim, penyetuju dinas/penawaran/pembelian/hutang, pemeriksa voucher, dan pengelola SDM. */
    public const APPROVER_PERMISSIONS = ['cuti.setujui-tim', 'lembur.setujui-tim', 'perjalanan.setujui', 'penjualan.setujui-diskon', 'pembelian.setujui', 'hutang.setujui', 'voucher.periksa', 'cuti.kelola', 'lembur.kelola', 'absensi.kelola', 'klaim.setujui-tim', 'klaim.kelola', 'pinjaman.setujui-tim', 'pinjaman.kelola'];

    public const WAREHOUSE_PERMISSIONS = ['stok.lihat', 'stok.kelola', 'pengiriman.kelola'];

    public const PROSPECT_PERMISSIONS = ['penjualan.kelola', 'penjualan.lihat-tim'];

    /**
     * Menu kerja yang relevan di ponsel, bukan sekadar yang diizinkan: Direktur memegang semua izin, tetapi tidak mengerjakan servis
     * dan gudang (kecuali ia juga diberi peran yang mengerjakannya).
     *
     * @return array{servis: bool, persetujuan: bool, gudang: bool, prospek: bool}
     */
    public static function menus(User $user): array
    {
        $direksi = $user->hasRole(Access::DIREKTUR) && ! $user->hasAnyRole([Access::TEKNISI, Access::GUDANG, Access::ADMIN_OPERASIONAL]);

        return [
            'servis' => ! $direksi && $user->canAny(['servis.kelola', 'servis.kerjakan']),
            'persetujuan' => $user->canAny(self::APPROVER_PERMISSIONS),
            'gudang' => ! $direksi && $user->canAny(self::WAREHOUSE_PERMISSIONS),
            'prospek' => $user->canAny(self::PROSPECT_PERMISSIONS),
        ];
    }

    /** Tab bawah paling banyak ini (lebih dari itu tidak muat di ibu jari); sisanya dijangkau dari jalan pintas Beranda. */
    private const MAX_TABS = 5;

    /**
     * Tab menurut hak pengguna. Beranda, Absen (karyawan yang wajib absen), dan Saya selalu ada bila berhak; sisa tempat diisi menurut urutan
     * prioritas: Servis, Persetujuan (atasan), Gudang, Prospek (sales), lalu Pengajuan (sebelum Prospek bagi yang hanya memantau tim).
     *
     * @return list<array{key: string, label: string, url: string}>
     */
    public static function tabs(User $user): array
    {
        $staff = Staff::of($user);
        $routes = [
            'home' => 'admin.mobile.home', 'servis' => 'admin.mobile.servis.index', 'persetujuan' => 'admin.mobile.persetujuan.index', 'gudang' => 'admin.mobile.gudang.index', 'prospek' => 'admin.mobile.prospek.index',
            'absen' => 'admin.mobile.absen', 'ajuan' => 'admin.mobile.ajuan.index', 'saya' => 'admin.mobile.saya',
        ];
        $labels = ['home' => 'Beranda', 'servis' => 'Servis', 'persetujuan' => 'Persetujuan', 'gudang' => 'Gudang', 'prospek' => 'Prospek', 'absen' => 'Absen', 'ajuan' => 'Pengajuan', 'saya' => 'Saya'];
        $allowed = [
            'home' => true,
            ...self::menus($user),
            'absen' => $staff !== null && $staff->attendance_mode !== 'exempt',
            'ajuan' => $staff !== null,
            'saya' => true,
        ];
        $has = fn (string $key) => $allowed[$key] && Route::has($routes[$key]);

        $keep = array_values(array_filter(['home', 'absen', 'saya'], $has));
        // Yang hanya memantau prospek tim (Manajer) mendahulukan Pengajuan miliknya; Prospek tetap ada di jalan pintas Beranda.
        $sales = $user->can('penjualan.kelola') ? ['prospek', 'ajuan'] : ['ajuan', 'prospek'];
        $optional = array_values(array_filter(['servis', 'persetujuan', 'gudang', ...$sales], $has));
        $chosen = [...$keep, ...array_slice($optional, 0, self::MAX_TABS - count($keep))];

        // Absen (tombol bundar) selalu di tengah: tab kerja pertama di kirinya, yang kedua (atau satu-satunya) di kanannya, lalu Saya di ujung.
        $work = array_values(array_filter($chosen, fn (string $key) => ! in_array($key, ['home', 'absen', 'saya'], true)));
        $hasAbsen = in_array('absen', $chosen, true);
        $order = $hasAbsen
            ? ['home', ...(count($work) >= 2 ? [$work[0]] : []), 'absen', ...array_slice($work, count($work) >= 2 ? 1 : 0), 'saya']
            : ['home', ...$work, 'saya'];

        $tabs = [];
        foreach ($order as $key) {
            in_array($key, $chosen, true) && $tabs[] = ['key' => $key, 'label' => $labels[$key], 'url' => route($routes[$key])];
        }

        return $tabs;
    }

    /** @return array<string, mixed> */
    public static function props(User $user): array
    {
        return [
            'tabs' => self::tabs($user),
            'unread' => $user->unreadNotifications()->count(),
            'push' => ['key' => WebPushKeys::publicKey(), 'subscribe' => route('admin.mobile.push.store'), 'unsubscribe' => route('admin.mobile.push.destroy')],
            'urls' => [
                'notifications' => route('admin.mobile.notifikasi'), 'help' => route('admin.mobile.panduan.index'), 'notifications_read' => route('admin.notifications.read'),
                'desktop' => route('admin.dashboard'), 'logout' => route('admin.logout'), 'profile' => route('admin.profile.edit'),
            ],
        ];
    }
}
