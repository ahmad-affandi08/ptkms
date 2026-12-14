<?php

namespace App\Domain\Help\Http\Requests;

use App\Domain\Help\Models\HelpArticle;
use App\Support\Access;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Isian artikel di back office: langkah dan halaman diketik satu per baris. */
class HelpArticleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('bantuan.kelola');
    }

    protected function prepareForValidation(): void
    {
        $lines = fn (mixed $v) => array_values(array_filter(array_map('trim', preg_split('/\R/', is_string($v) ? $v : '') ?: []), fn ($l) => $l !== ''));
        $this->merge(['steps' => $lines($this->input('steps')), 'pages' => $lines($this->input('pages'))]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'summary' => ['nullable', 'string', 'max:255'],
            'category' => ['required', Rule::in(array_keys(HelpArticle::CATEGORIES))],
            'platform' => ['required', Rule::in(array_keys(HelpArticle::PLATFORMS))],
            'permissions' => ['array'],
            'permissions.*' => [Rule::in(Access::all())],
            'needs_employee' => ['boolean'],
            'steps' => ['required', 'array', 'min:1', 'max:20'],
            'steps.*' => ['string', 'max:500'],
            'tip' => ['nullable', 'string', 'max:1000'],
            'pages' => ['array', 'max:10'],
            'pages.*' => ['string', 'max:100', 'regex:#^admin/[a-z0-9/_-]+$#'],
            'starter' => ['boolean'],
            'common' => ['boolean'],
            'problem' => ['boolean'],
            'announced_on' => ['nullable', 'date'],
            'is_published' => ['boolean'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:65000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['title' => 'judul', 'summary' => 'ringkasan', 'category' => 'kategori', 'platform' => 'tampil di', 'steps' => 'langkah', 'tip' => 'catatan', 'pages' => 'halaman', 'pages.*' => 'halaman', 'announced_on' => 'tanggal pengumuman', 'sort' => 'urutan'];
    }

    /** @return array<string, mixed> */
    public function articleData(?HelpArticle $article = null): array
    {
        $data = $this->validated();
        $data['permissions'] = array_values($data['permissions'] ?? []);
        $data['pages'] = array_values($data['pages'] ?? []);
        $data['sort'] ??= $article->sort ?? ((int) HelpArticle::query()->max('sort') + 10);

        // Slug dibuat sekali dari judul dan tidak berubah saat judul diubah, supaya tautan lama tetap hidup.
        if (! $article) {
            $base = Str::limit(Str::slug($data['title']) ?: 'artikel', 120, '');
            $slug = $base;
            for ($i = 2; HelpArticle::query()->where('slug', $slug)->exists(); $i++) {
                $slug = "{$base}-{$i}";
            }
            $data['slug'] = $slug;
        }

        return $data;
    }
}
