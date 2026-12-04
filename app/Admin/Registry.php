<?php

namespace App\Admin;

use App\Models\User;
use Illuminate\Http\Request;

/** Daftar domain admin yang aktif: dari sini navigasi, kartu dasbor, dan atribut rute dibangun. */
final class Registry
{
    /** Urutan grup menu (grup lain ikut di bawahnya). */
    public const GROUPS = ['Servis', 'Penjualan', 'Stok & Pengiriman', 'Pembelian', 'Piutang', 'Utang Usaha', 'Akuntansi', 'Keuangan', 'SDM', 'Pengaturan SDM', 'Inbox', 'Konten', 'Perusahaan', 'Sistem'];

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
