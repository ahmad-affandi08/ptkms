<?php

namespace App\Domain\Site\Http\Requests;

use App\Support\Html;
use Illuminate\Foundation\Http\FormRequest;

/** Dasar validasi konten situs: izin ditegakkan middleware rute (`can:konten.kelola`). */
abstract class ContentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Kolom dua bahasa berisi HTML dari editor teks kaya; dibersihkan (lihat App\Support\Html) sebelum disimpan.
     *
     * @return list<string>
     */
    protected function richFields(): array
    {
        return [];
    }

    /** @return array<string, mixed> */
    public function validated($key = null, $default = null): mixed
    {
        $data = parent::validated();
        foreach ($this->richFields() as $field) {
            foreach (['id', 'en'] as $locale) {
                if (isset($data[$field][$locale]) && is_string($data[$field][$locale])) {
                    $data[$field][$locale] = Html::clean($data[$field][$locale]);
                }
            }
        }

        return $key === null ? $data : data_get($data, $key, $default);
    }

    /**
     * Kolom dua bahasa {"id": ..., "en": ...}; bahasa Indonesia wajib bila $required, Inggris selalu boleh kosong (otomatis memakai Indonesia).
     *
     * @return array<string, list<string>>
     */
    protected function localized(string $field, bool $required, int $max = 200): array
    {
        $string = ['string', 'max:'.$max];

        return [
            $field => [$required ? 'required' : 'nullable', 'array'],
            "{$field}.id" => [$required ? 'required' : 'nullable', ...$string],
            "{$field}.en" => ['nullable', ...$string],
        ];
    }

    /**
     * Foto (unggahan baru) dan id foto lama yang dipertahankan sesuai urutan.
     *
     * @return array<string, list<mixed>>
     */
    protected function images(int $max = 20, bool $required = false): array
    {
        return [
            'images' => [$required ? 'required_without:keep_images' : 'nullable', 'array', 'max:'.$max],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp,gif', 'max:6144'],
            'keep_images' => ['nullable', 'array'],
            'keep_images.*' => ['integer'],
        ];
    }

    /** @return array<string, list<mixed>> */
    protected function seo(): array
    {
        return [
            'seo' => ['nullable', 'array'],
            'seo.id.title' => ['nullable', 'string', 'max:70'],
            'seo.id.description' => ['nullable', 'string', 'max:160'],
            'seo.en.title' => ['nullable', 'string', 'max:70'],
            'seo.en.description' => ['nullable', 'string', 'max:160'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'title.id' => 'judul (Indonesia)', 'title.en' => 'judul (English)', 'name.id' => 'nama (Indonesia)', 'name.en' => 'nama (English)',
            'body.id' => 'isi (Indonesia)', 'body.en' => 'isi (English)', 'question.id' => 'pertanyaan (Indonesia)', 'question.en' => 'pertanyaan (English)',
            'answer.id' => 'jawaban (Indonesia)', 'answer.en' => 'jawaban (English)', 'quote.id' => 'testimoni (Indonesia)', 'quote.en' => 'testimoni (English)',
            'caption.id' => 'keterangan (Indonesia)', 'caption.en' => 'keterangan (English)', 'images' => 'foto', 'images.*' => 'foto',
            'is_published' => 'tampilkan', 'valid_until' => 'berlaku sampai', 'published_at' => 'tanggal terbit', 'type' => 'jenis',
            'product_category_id' => 'kategori', 'brand_id' => 'brand', 'demo_url' => 'link demo', 'specs.*.label' => 'parameter', 'specs.*.value' => 'nilai',
        ];
    }
}
