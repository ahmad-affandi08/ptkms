<?php

namespace App\Domain\Mobile\Support;

use App\Domain\Hr\Support\Staff;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/** Kerangka aplikasi mobile bagi satu pengguna: tab navigasi bawah yang boleh dipakainya dan tautan umum. */
final class Shell
{
    /**
     * Tab menurut hak pengguna: Servis untuk pemegang izin servis, Absen dan Pengajuan untuk karyawan aktif (Absen tidak untuk yang dibebaskan absen).
     *
     * @return list<array{key: string, label: string, url: string}>
     */
    public static function tabs(User $user): array
    {
        $staff = Staff::of($user);
        $wanted = [
            ['home', 'Beranda', true],
            ['servis', 'Servis', $user->canAny(['servis.kelola', 'servis.kerjakan'])],
            ['absen', 'Absen', $staff !== null && $staff->attendance_mode !== 'exempt'],
            ['ajuan', 'Pengajuan', $staff !== null],
            ['saya', 'Saya', true],
        ];
        $routes = ['home' => 'admin.mobile.home', 'servis' => 'admin.mobile.servis.index', 'absen' => 'admin.mobile.absen', 'ajuan' => 'admin.mobile.ajuan.index', 'saya' => 'admin.mobile.saya'];

        $tabs = [];
        foreach ($wanted as [$key, $label, $allowed]) {
            $allowed && Route::has($routes[$key]) && $tabs[] = ['key' => $key, 'label' => $label, 'url' => route($routes[$key])];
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
                'notifications' => route('admin.mobile.notifikasi'), 'notifications_read' => route('admin.notifications.read'),
                'desktop' => route('admin.dashboard'), 'logout' => route('admin.logout'), 'profile' => route('admin.profile.edit'),
            ],
        ];
    }
}
