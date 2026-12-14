<?php

namespace App\Domain\Mobile\Support;

use App\Domain\Hr\Support\Staff;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/** Kerangka aplikasi mobile bagi satu pengguna: tab navigasi bawah yang boleh dipakainya dan tautan umum. */
final class Shell
{
    /** Izin yang membuka kotak Persetujuan: atasan tim, penyetuju dinas/penawaran/pembelian/hutang, pemeriksa voucher, dan pengelola SDM. */
    public const APPROVER_PERMISSIONS = ['cuti.setujui-tim', 'lembur.setujui-tim', 'perjalanan.setujui', 'penjualan.setujui-diskon', 'pembelian.setujui', 'hutang.setujui', 'voucher.periksa', 'cuti.kelola', 'lembur.kelola', 'absensi.kelola'];

    public const WAREHOUSE_PERMISSIONS = ['stok.lihat', 'stok.kelola', 'pengiriman.kelola'];

    /** Tab bawah paling banyak ini (lebih dari itu tidak muat di ibu jari); sisanya dijangkau dari jalan pintas Beranda. */
    private const MAX_TABS = 5;

    /**
     * Tab menurut hak pengguna. Beranda, Absen (karyawan yang wajib absen), dan Saya selalu ada bila berhak; sisa tempat diisi menurut urutan
     * prioritas: Servis, Persetujuan (atasan), Gudang, lalu Pengajuan.
     *
     * @return list<array{key: string, label: string, url: string}>
     */
    public static function tabs(User $user): array
    {
        $staff = Staff::of($user);
        $routes = [
            'home' => 'admin.mobile.home', 'servis' => 'admin.mobile.servis.index', 'persetujuan' => 'admin.mobile.persetujuan.index', 'gudang' => 'admin.mobile.gudang.index',
            'absen' => 'admin.mobile.absen', 'ajuan' => 'admin.mobile.ajuan.index', 'saya' => 'admin.mobile.saya',
        ];
        $labels = ['home' => 'Beranda', 'servis' => 'Servis', 'persetujuan' => 'Persetujuan', 'gudang' => 'Gudang', 'absen' => 'Absen', 'ajuan' => 'Pengajuan', 'saya' => 'Saya'];
        $allowed = [
            'home' => true,
            'servis' => $user->canAny(['servis.kelola', 'servis.kerjakan']),
            'persetujuan' => $user->canAny(self::APPROVER_PERMISSIONS),
            'gudang' => $user->canAny(self::WAREHOUSE_PERMISSIONS),
            'absen' => $staff !== null && $staff->attendance_mode !== 'exempt',
            'ajuan' => $staff !== null,
            'saya' => true,
        ];
        $has = fn (string $key) => $allowed[$key] && Route::has($routes[$key]);

        $keep = array_values(array_filter(['home', 'absen', 'saya'], $has));
        $optional = array_values(array_filter(['servis', 'persetujuan', 'gudang', 'ajuan'], $has));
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
            'urls' => [
                'notifications' => route('admin.mobile.notifikasi'), 'help' => route('admin.mobile.panduan.index'), 'notifications_read' => route('admin.notifications.read'),
                'desktop' => route('admin.dashboard'), 'logout' => route('admin.logout'), 'profile' => route('admin.profile.edit'),
            ],
        ];
    }
}
