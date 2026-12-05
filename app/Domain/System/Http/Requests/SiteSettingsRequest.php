<?php

namespace App\Domain\System\Http\Requests;

use App\Domain\System\Http\Controllers\SiteSettingsController;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SiteSettingsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $url = ['nullable', 'url:http,https', 'max:500'];
        $rules = [
            'company_name' => ['required', 'string', 'max:255'],
            'short_name' => ['nullable', 'string', 'max:255'],
            // NPWP pemotong untuk bukti potong PPh 21: 15 digit (boleh bertitik) atau 16 digit.
            'company_npwp' => ['nullable', 'regex:/^(\d{15,16}|\d{2}\.\d{3}\.\d{3}\.\d-\d{3}\.\d{3})$/'],
            'pdf_template' => ['nullable', Rule::in(array_keys(SiteSettingsController::PDF_TEMPLATES))],
            'logo' => ['nullable', 'image', 'max:2048'],
            'og_image' => ['nullable', 'image', 'max:4096'],
            'hero_image' => ['nullable', 'image', 'max:6144'],
            'remove_logo' => ['nullable', 'boolean'],
            'remove_og_image' => ['nullable', 'boolean'],
            'remove_hero_image' => ['nullable', 'boolean'],
            'founded_year' => ['nullable', 'integer', 'between:1950,2100'],
            'hero_title.id' => ['required', 'string', 'max:120'],
            'hero_title.en' => ['nullable', 'string', 'max:120'],
            'hero_subtitle.id' => ['nullable', 'string', 'max:300'],
            'hero_subtitle.en' => ['nullable', 'string', 'max:300'],
            'about_short.id' => ['nullable', 'string', 'max:2000'],
            'about_short.en' => ['nullable', 'string', 'max:2000'],
            'about.id' => ['nullable', 'string', 'max:20000'],
            'about.en' => ['nullable', 'string', 'max:20000'],
            'stats' => ['nullable', 'array', 'max:4'],
            'stats.*.value' => ['required', 'string', 'max:30'],
            'stats.*.label.id' => ['required', 'string', 'max:120'],
            'stats.*.label.en' => ['nullable', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'whatsapp' => ['nullable', 'regex:/^62\d{8,13}$/'],
            'office_hours' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:1000'],
            'maps_query' => ['nullable', 'string', 'max:255'],
            'maps_url' => $url,
            'extra_offices' => ['nullable', 'array'],
            'extra_offices.*.name' => ['required', 'string', 'max:120'],
            'extra_offices.*.hours' => ['nullable', 'string', 'max:255'],
            'extra_offices.*.address' => ['nullable', 'string', 'max:1000'],
            'extra_offices.*.maps_query' => ['nullable', 'string', 'max:255'],
            'extra_offices.*.maps_url' => $url,
            'social' => ['nullable', 'array'],
        ];
        foreach (array_keys(SiteSettingsController::SOCIAL) as $key) {
            $rules["social.{$key}"] = $url;
        }
        foreach (array_keys(SiteSettingsController::SEO_PAGES) as $page) {
            foreach (['id', 'en'] as $locale) {
                $rules["seo.{$page}.{$locale}.title"] = ['nullable', 'string', 'max:70'];
                $rules["seo.{$page}.{$locale}.description"] = ['nullable', 'string', 'max:160'];
            }
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'company_name' => 'nama perusahaan', 'company_npwp' => 'NPWP perusahaan', 'pdf_template' => 'tata letak kop dokumen', 'hero_title.id' => 'judul hero (Indonesia)', 'email' => 'email', 'whatsapp' => 'WhatsApp',
            'stats.*.value' => 'angka', 'stats.*.label.id' => 'keterangan angka', 'extra_offices.*.name' => 'nama kantor',
            'maps_url' => 'link Google Maps', 'extra_offices.*.maps_url' => 'link Google Maps', 'founded_year' => 'tahun berdiri',
            'logo' => 'logo', 'og_image' => 'gambar share', 'hero_image' => 'foto hero',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['company_npwp.regex' => 'NPWP harus 15 atau 16 angka (boleh dengan titik dan strip: 01.234.567.8-901.000).', 'whatsapp.regex' => 'Format WhatsApp harus diawali 62 diikuti 8-13 angka, tanpa spasi atau tanda +.'];
    }
}
