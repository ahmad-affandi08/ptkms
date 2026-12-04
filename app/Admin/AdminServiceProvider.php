<?php

namespace App\Admin;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Inertia\Inertia;

/** Domain inti admin: masuk, keluar, profil, dasbor, dan notifikasi. Rute di routes.php (guest dan auth diatur di sana). */
class AdminServiceProvider extends DomainProvider
{
    protected function domain(): string
    {
        return '';
    }

    /** @return list<string> */
    protected function middleware(): array
    {
        return ['web'];
    }

    public function boot(): void
    {
        parent::boot();

        // Halaman admin hanya dirender di klien (tidak ada manfaat SEO, dan tanpa muatan SSR).
        Inertia::disableSsr(fn () => request()->routeIs('admin.*'));

        // Tautan di email pengaturan ulang kata sandi menunjuk ke layar admin.
        ResetPassword::createUrlUsing(fn (User $user, string $token) => route('admin.password.reset', ['token' => $token, 'email' => $user->email]));
    }
}
