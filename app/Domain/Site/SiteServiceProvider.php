<?php

namespace App\Domain\Site;

use App\Admin\DomainProvider;
use App\Domain\Site\Models\Inquiry;
use App\Models\User;

/** Konten situs publik (layanan, produk, artikel, dst.) dan Pesan Masuk. */
class SiteServiceProvider extends DomainProvider
{
    protected function domain(): string
    {
        return 'site';
    }

    /** @return list<array<string, mixed>> */
    public function nav(): array
    {
        $can = ['konten.kelola'];
        $item = fn (string $group, string $label, string $slug, string $icon, int $sort) => [
            'group' => $group, 'label' => $label, 'route' => "admin.site.{$slug}.index", 'icon' => $icon, 'can' => $can, 'sort' => $sort,
        ];

        return [
            $item('Konten', 'Layanan', 'services', 'tool', 1),
            $item('Konten', 'Produk', 'products', 'cube', 2),
            $item('Konten', 'Kategori Produk', 'product-categories', 'tag', 3),
            $item('Konten', 'Proyek', 'projects', 'briefcase', 4),
            $item('Konten', 'Galeri', 'gallery-items', 'photo', 5),
            $item('Konten', 'Artikel', 'posts', 'news', 6),
            $item('Perusahaan', 'Legalitas & Sertifikat', 'certificates', 'shield-check', 1),
            $item('Perusahaan', 'FAQ', 'faqs', 'help', 2),
            $item('Perusahaan', 'Testimoni', 'testimonials', 'message', 3),
            [...$item('Konten', 'Pesan Masuk', 'inquiries', 'inbox', 0), 'badge' => fn () => Inquiry::where('status', 'new')->count() ?: null],
        ];
    }

    /** @return array<string, list<array<string, mixed>>> */
    public function stats(User $user): array
    {
        $new = $user->can('konten.kelola') ? Inquiry::where('status', 'new')->count() : 0;

        return $new ? ['Inbox' => [[
            'label' => 'Pesan masuk baru', 'value' => $new, 'description' => 'Belum ditangani', 'color' => 'danger',
            'url' => route('admin.site.inquiries.index', ['filters' => ['status' => 'new']]),
        ]]] : [];
    }

    public function dashboard(User $user): array
    {
        $new = $user->can('konten.kelola') ? Inquiry::where('status', 'new')->count() : 0;

        return $new ? ['tasks' => [[
            'label' => 'Pesan masuk belum diproses', 'count' => $new, 'tone' => 'warn', 'detail' => 'Status Baru, belum dibalas',
            'url' => route('admin.site.inquiries.index', ['filters' => ['status' => 'new']]),
        ]]] : [];
    }
}
