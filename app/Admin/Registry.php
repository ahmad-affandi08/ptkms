<?php

namespace App\Admin;

use App\Models\User;
use Illuminate\Http\Request;

/** Daftar domain admin yang aktif: dari sini navigasi, kartu dasbor, dan atribut rute dibangun. */
final class Registry
{
    /** Urutan grup menu (grup lain ikut di bawahnya). */
    public const GROUPS = ['Servis', 'Penjualan', 'Stok & Pengiriman', 'Pembelian', 'Keuangan & Akuntansi', 'SDM', 'Penggajian', 'Konten', 'Pengaturan SDM', 'Perusahaan', 'Sistem'];

    /** @var array<string, DomainProvider> */
    private static array $providers = [];

    public static function register(DomainProvider $provider): void
    {
        self::$providers[get_class($provider)] = $provider;
    }

    public static function flush(): void
    {
        self::$providers = [];
    }

    /**
     * Atribut kelompok rute admin: di subdomain admin berada di akar domain; selain itu di awalan /admin.
     *
     * @return array<string, string>
     */
    public static function routeAttributes(string $domain = ''): array
    {
        $adminDomain = config('app.admin_domain');

        return array_filter([
            'domain' => $adminDomain ?: null,
            'prefix' => $adminDomain ? '' : 'admin',
            'as' => 'admin.'.($domain !== '' ? $domain.'.' : ''),
        ], fn ($v) => $v !== null);
    }

    /**
     * Data dari semua domain yang cocok dengan `$term` dan boleh dilihat pengguna ini (palet Ctrl+K).
     *
     * @return list<array<string, mixed>>
     */
    public static function search(User $user, string $term): array
    {
        $hits = [];
        foreach (self::$providers as $provider) {
            array_push($hits, ...$provider->search($user, $term));
        }

        return $hits;
    }

    /**
     * Menu untuk pengguna ini, dikelompokkan dan diurutkan; hanya item yang boleh dilihatnya.
     *
     * @return list<array<string, mixed>>
     */
    public static function nav(User $user, Request $request): array
    {
        $groups = [];
        foreach (self::$providers as $provider) {
            foreach ($provider->nav() as $item) {
                if (($item['can'] ?? []) && ! $user->canAny($item['can'])) {
                    continue;
                }
                $badge = isset($item['badge']) ? ($item['badge'])($user) : null;
                $groups[$item['group']][] = [
                    'sort' => $item['sort'] ?? 100, 'label' => $item['label'], 'url' => route($item['route']), 'icon' => $item['icon'] ?? 'circle',
                    'active' => $request->routeIs(preg_replace('/\.index$/', '.*', $item['route']) ?? $item['route']),
                    'badge' => $badge ? $badge : null,
                ];
            }
        }

        $ordered = [];
        foreach ([...self::GROUPS, ...array_diff(array_keys($groups), self::GROUPS)] as $name) {
            if (! empty($groups[$name])) {
                usort($groups[$name], fn ($a, $b) => [$a['sort'], $a['label']] <=> [$b['sort'], $b['label']]);
                $ordered[] = ['group' => $name, 'items' => array_map(fn ($i) => array_diff_key($i, ['sort' => 1]), $groups[$name])];
            }
        }

        return $ordered;
    }

    /**
     * Kartu dasbor per bagian, digabung dari semua domain.
     *
     * @return list<array{title: string, cards: list<array<string, mixed>>}>
     */
    public static function stats(User $user): array
    {
        $sections = [];
        foreach (self::$providers as $provider) {
            foreach ($provider->stats($user) as $title => $cards) {
                $cards && $sections[$title] = [...($sections[$title] ?? []), ...$cards];
            }
        }

        return array_map(fn ($title, $cards) => ['title' => $title, 'cards' => $cards], array_keys($sections), array_values($sections));
    }

    /**
     * Isi dasbor digabung dari semua domain: KPI diurutkan menurut `priority`, tugas menurut keparahan, grafik dan tabel menurut urutan domain.
     *
     * @return array{kpis: list<array<string, mixed>>, tasks: list<array<string, mixed>>, charts: list<array<string, mixed>>, tables: list<array<string, mixed>>}
     */
    public static function dashboard(User $user): array
    {
        $out = ['kpis' => [], 'tasks' => [], 'charts' => [], 'tables' => []];
        foreach (self::$providers as $provider) {
            $part = $provider->dashboard($user);
            foreach (array_keys($out) as $key) {
                $out[$key] = [...$out[$key], ...($part[$key] ?? [])];
            }
        }
        usort($out['kpis'], fn ($a, $b) => ($a['priority'] ?? 100) <=> ($b['priority'] ?? 100));
        $rank = ['bad' => 0, 'warn' => 1, 'info' => 2];
        usort($out['tasks'], fn ($a, $b) => ($rank[$a['tone'] ?? 'info'] ?? 3) <=> ($rank[$b['tone'] ?? 'info'] ?? 3));

        return $out;
    }

    /** Layar pertama pengguna bila dasbor tidak berarti baginya (mis. teknisi langsung ke laporan servis). */
    public static function home(User $user): ?string
    {
        foreach (self::$providers as $provider) {
            $route = $provider->home($user);
            if ($route) {
                return $route;
            }
        }

        return null;
    }
}
