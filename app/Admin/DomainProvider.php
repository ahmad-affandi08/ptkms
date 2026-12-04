<?php

namespace App\Admin;

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use ReflectionClass;

/**
 * Dasar penyedia layanan satu domain admin. Turunannya menetapkan nama domain dan (opsional) menu, kartu dasbor, dan layar awal;
 * berkas routes.php di folder yang sama dimuat otomatis dengan middleware, awalan, dan nama rute standar.
 */
abstract class DomainProvider extends ServiceProvider
{
    /** Awalan nama rute: `sales` menghasilkan `admin.sales.*`. Kosong untuk rute inti (`admin.login`). */
    abstract protected function domain(): string;

    /**
     * Item menu: ['group' => 'Penjualan', 'label' => 'Penawaran', 'route' => 'admin.sales.quotations.index', 'icon' => 'file-text',
     * 'can' => ['izin', ...] (salah satu; kosong = semua pengguna masuk), 'badge' => fn (User $u): int|string|null, 'sort' => 10].
     *
     * @return list<array<string, mixed>>
     */
    public function nav(): array
    {
        return [];
    }

    /**
     * Kartu dasbor bagi pengguna ini, per judul bagian: ['Penjualan' => [['label' => ..., 'value' => ..., 'description' => ?, 'color' => ?, 'url' => ?]]].
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function stats(User $user): array
    {
        return [];
    }

    /** Nama rute layar awal untuk pengguna ini (menggantikan dasbor), atau null. */
    public function home(User $user): ?string
    {
        return null;
    }

    /** Middleware kelompok rute; rute inti (login) menimpanya. */
    /** @return list<string> */
    protected function middleware(): array
    {
        return ['web', 'auth', 'admin'];
    }

    public function boot(): void
    {
        Registry::register($this);

        if (! $this->app->routesAreCached()) {
            $file = dirname((string) (new ReflectionClass($this))->getFileName()).'/routes.php';
            is_file($file) && Route::middleware($this->middleware())->group(function () use ($file) {
                Route::group(Registry::routeAttributes($this->domain()), $file);
            });
        }
    }
}
