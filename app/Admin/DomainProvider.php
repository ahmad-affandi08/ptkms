<?php

namespace App\Admin;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Inertia\Middleware\EncryptHistory;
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

    /**
     * Isi dasbor bagi pengguna ini (kontrak lengkap di docs/ARCHITECTURE.md bagian 4.9). Semua kunci opsional; kembalikan hanya yang
     * boleh dilihat pengguna ini (cek izin dulu, dan pakai `visibleTo` untuk data berbaris-batas).
     *
     * - 'kpis'   : list<['label', 'value' (teks siap tampil), 'hint'?, 'url'?, 'tone'? (good|warn|bad), 'priority' (kecil = lebih penting)]>
     * - 'tasks'  : list<['label', 'count' (int > 0), 'url', 'tone'? (warn|bad|info), 'detail'?]>   // "Perlu tindakan Anda"
     * - 'charts' : list<['key', 'title', 'type' (line|bar|stacked|funnel), 'x' (kunci sumbu), 'series' (list<['name','label','color'?]>), 'data' (list<array>), 'money'? bool, 'url'?, 'note'?]>
     * - 'tables' : list<['title', 'url'?, 'columns' (list<['key','label','align'? (right),'money'? bool]>), 'rows' (list<array + 'url'?>)]>
     *
     * @return array{kpis?: list<array<string, mixed>>, tasks?: list<array<string, mixed>>, charts?: list<array<string, mixed>>, tables?: list<array<string, mixed>>}
     */
    public function dashboard(User $user): array
    {
        return [];
    }

    /**
     * Data yang bisa dicari dari palet Ctrl+K: kembalikan hanya yang boleh dibuka pengguna ini (cek izin, dan pakai `visibleTo`
     * untuk data berbaris-batas). Bentuk tiap hasil: ['group', 'icon', 'label', 'description'?, 'url']; pakai `hits()`.
     *
     * @return list<array<string, mixed>>
     */
    public function search(User $user, string $term): array
    {
        return [];
    }

    /**
     * Hasil pencarian satu jenis data: paling banyak 5 baris yang cocok dengan kolom `$columns` (kolom Table::search yang sama dengan daftarnya).
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $columns
     * @param  callable(TModel): array{label: string, description?: ?string, url: string}  $map
     * @return list<array<string, mixed>>
     */
    protected function hits(string $group, string $icon, Builder $query, array $columns, string $term, callable $map): array
    {
        return array_values(Table::like($query, $columns, $term)->limit(5)->get()
            ->map(fn ($m): array => ['group' => $group, 'icon' => $icon, ...$map($m)])->all());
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
        // EncryptHistory: riwayat peramban admin terenkripsi dan tak terbaca lagi setelah logout (data gaji, NIK, rekening).
        return ['web', 'auth', 'admin', EncryptHistory::class];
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
