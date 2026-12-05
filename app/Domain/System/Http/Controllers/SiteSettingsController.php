<?php

namespace App\Domain\System\Http\Controllers;

use App\Domain\System\Http\Requests\SiteSettingsRequest;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/** Pengaturan Situs: satu dokumen `Setting` ("site") yang dibaca situs publik. */
class SiteSettingsController extends Controller
{
    /** Halaman publik yang punya judul & deskripsi SEO sendiri. */
    public const SEO_PAGES = ['home' => 'Beranda', 'about' => 'Tentang', 'services' => 'Layanan', 'products' => 'Produk', 'projects' => 'Proyek', 'gallery' => 'Galeri', 'posts' => 'Artikel', 'contact' => 'Kontak'];

    public const SOCIAL = ['instagram' => 'Instagram', 'facebook' => 'Facebook', 'youtube' => 'YouTube', 'linkedin' => 'LinkedIn', 'tokopedia' => 'Tokopedia', 'shopee' => 'Shopee'];

    /** Tata letak kop dokumen cetak (PDF); tampilan di resources/views/pdf/partials/letterhead.blade.php. */
    public const PDF_TEMPLATES = [
        'klasik' => 'Klasik: logo dan alamat di kiri, judul dan nomor di kanan',
        'resmi' => 'Surat resmi: kop di tengah dengan garis ganda',
        'berbingkai' => 'Formulir berbingkai: kop dan nomor dalam kotak',
        'minimal' => 'Minimal: satu baris perusahaan, judul besar, tiga kolom data',
    ];

    /** Berkas unggahan: kunci pengaturan => (disimpan di disk publik, folder settings). */
    private const IMAGES = ['logo', 'og_image', 'hero_image'];

    public function index(Request $request): Response
    {
        $s = Setting::get();
        $text = fn (string $key): string => (string) ($s[$key] ?? '');
        // Teks dua bahasa {"id": ..., "en": ...}; data lama berupa teks biasa dianggap bahasa Indonesia.
        $pair = fn (mixed $v): array => ['id' => (string) (is_array($v) ? ($v['id'] ?? '') : ($v ?? '')), 'en' => (string) (is_array($v) ? ($v['en'] ?? '') : '')];
        $list = fn (string $key): array => array_values(array_filter(is_array($s[$key] ?? null) ? $s[$key] : [], 'is_array'));

        return Inertia::render('admin/system/site-settings/form', [
            'settings' => [
                'company_name' => $text('company_name'), 'short_name' => $text('short_name'), 'company_npwp' => $text('company_npwp'),
                'pdf_template' => array_key_exists($s['pdf_template'] ?? '', self::PDF_TEMPLATES) ? $s['pdf_template'] : 'klasik',
                'founded_year' => isset($s['founded_year']) && $s['founded_year'] !== '' ? (int) $s['founded_year'] : '',
                'hero_title' => $pair($s['hero_title'] ?? null), 'hero_subtitle' => $pair($s['hero_subtitle'] ?? null),
                'about_short' => $pair($s['about_short'] ?? null), 'about' => $pair($s['about'] ?? null),
                'stats' => array_map(fn (array $row) => ['value' => (string) ($row['value'] ?? ''), 'label' => $pair($row['label'] ?? null)], $list('stats')),
                'email' => $text('email'), 'phone' => $text('phone'), 'whatsapp' => $text('whatsapp'), 'office_hours' => $text('office_hours'),
                'address' => $text('address'), 'maps_query' => $text('maps_query'), 'maps_url' => $text('maps_url'),
                'extra_offices' => array_map(fn (array $o) => Arr::map(['name' => 1, 'hours' => 1, 'address' => 1, 'maps_query' => 1, 'maps_url' => 1], fn ($_, $k) => (string) ($o[$k] ?? '')), $list('extra_offices')),
                'social' => Arr::map(self::SOCIAL, fn ($_, $k) => (string) ($s['social'][$k] ?? '')),
                'seo' => Arr::map(self::SEO_PAGES, fn ($_, $page) => ['id' => $this->seo($s, $page, 'id'), 'en' => $this->seo($s, $page, 'en')]),
            ],
            'images' => Arr::map(array_flip(self::IMAGES), fn ($_, $key) => ! empty($s[$key]) ? Storage::disk('public')->url($s[$key]) : null),
            'pdfTemplates' => self::PDF_TEMPLATES,
            'seoPages' => self::SEO_PAGES,
            'socialLabels' => self::SOCIAL,
            'urls' => ['update' => route('admin.system.site-settings.update')],
        ]);
    }

    public function update(SiteSettingsRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $current = Setting::get();
        $payload = Arr::except($data, [...self::IMAGES, ...array_map(fn ($k) => "remove_{$k}", self::IMAGES)]);

        // Larik kosong tidak ikut terkirim dalam form multipart: tidak ada kiriman berarti daftar dikosongkan.
        $payload['stats'] = array_values($data['stats'] ?? []);
        $payload['extra_offices'] = array_values($data['extra_offices'] ?? []);
        $payload['social'] = $data['social'] ?? [];
        // Judul/deskripsi SEO kosong dibuang supaya halaman jatuh ke bahasa Indonesia/default, bukan ke larik berisi null.
        $payload['seo'] = array_filter(array_map(fn ($langs) => array_filter(array_map('array_filter', (array) $langs)), $data['seo'] ?? []));

        foreach (self::IMAGES as $key) {
            $file = $request->file($key);
            if ($file || $request->boolean("remove_{$key}")) {
                ! empty($current[$key]) && Storage::disk('public')->delete($current[$key]);
                $file ? $payload[$key] = $file->store('settings', 'public') : $current[$key] = null;
            }
        }

        Setting::put(array_filter([...$current, ...$payload], fn ($v, $k) => ! in_array($k, self::IMAGES, true) || $v, ARRAY_FILTER_USE_BOTH));

        return back()->with('success', 'Pengaturan tersimpan.');
    }

    /**
     * @param  array<string, mixed>  $s
     * @return array{title: string, description: string}
     */
    private function seo(array $s, string $page, string $locale): array
    {
        return ['title' => (string) ($s['seo'][$page][$locale]['title'] ?? ''), 'description' => (string) ($s['seo'][$page][$locale]['description'] ?? '')];
    }
}
