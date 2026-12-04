<?php

namespace App\Domain\Site\Http\Controllers;

use App\Admin\Table;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Dasar layar konten situs (daftar, form, hapus, tampil/sembunyi, urutan, foto). Izin `konten.kelola` ditegakkan middleware rute.
 * Setiap resource menulis sendiri `store`/`update` (FormRequest-nya berbeda) dan memanggil `save()`.
 */
abstract class ContentController extends Controller
{
    /** Kolom di permintaan yang bukan atribut model (unggahan). */
    private const UPLOAD_KEYS = ['images', 'keep_images', 'file', 'remove_file'];

    /** @var class-string<Model> */
    protected string $model;

    /** Slug rute dan folder halaman: `faqs` → `admin.site.faqs.*`, `admin/site/faqs/*`. */
    protected string $slug;

    protected string $label;

    /** Punya kolom `sort` (naik/turun di daftar). */
    protected bool $ordered = true;

    /** @var list<string> Kolom boolean yang boleh dibalik dari daftar. */
    protected array $toggles = ['is_published'];

    /** Jumlah foto maksimum di koleksi `images` (0 = tanpa foto). Bila 1, foto baru menggantikan yang lama. */
    protected int $imageMax = 0;

    /** Punya satu berkas (PDF/gambar) di koleksi `file`. */
    protected bool $hasFile = false;

    abstract protected function table(Request $request): Table;

    /**
     * Nilai awal form saat mengubah.
     *
     * @return array<string, mixed>
     */
    abstract protected function record(Model $model): array;

    /**
     * Opsi tambahan untuk form (pilihan kategori, dst.).
     *
     * @return array<string, mixed>
     */
    protected function options(): array
    {
        return [];
    }

    /**
     * Opsi filter daftar.
     *
     * @return array<string, mixed>
     */
    protected function filterOptions(): array
    {
        return [];
    }

    public function index(Request $request): Response
    {
        return Inertia::render($this->page('index'), [
            'table' => $this->table($request)->get(),
            'filterOptions' => $this->filterOptions(),
            'urls' => ['create' => $this->url('create')],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render($this->page('form'), [
            'record' => null,
            'options' => $this->options(),
            'urls' => ['index' => $this->url('index'), 'store' => $this->url('store')],
        ]);
    }

    public function edit(string $id): Response
    {
        $model = $this->find($id);

        return Inertia::render($this->page('form'), [
            'record' => ['id' => $model->getKey(), ...$this->record($model), ...$this->mediaProps($model)],
            'options' => $this->options(),
            'urls' => ['index' => $this->url('index'), 'update' => $this->url('update', $id), 'destroy' => $this->url('destroy', $id)],
        ]);
    }

    public function destroy(string $id): RedirectResponse
    {
        $this->find($id)->delete();

        return redirect()->to($this->url('index'))->with('success', "{$this->label} dihapus.");
    }

    public function toggle(string $id, string $field): RedirectResponse
    {
        abort_unless(in_array($field, $this->toggles, true), 404);
        $model = $this->find($id);
        $model->update([$field => ! $model->getAttribute($field)]);

        return back()->with('success', 'Diperbarui.');
    }

    /** Geser satu langkah ke atas/bawah; urutan seluruh baris dirapikan ulang (1..n) sekaligus. */
    public function move(Request $request, string $id): RedirectResponse
    {
        abort_unless($this->ordered, 404);
        $direction = $request->validate(['direction' => ['required', 'in:up,down']])['direction'];
        $this->find($id);

        $ids = $this->model::query()->orderBy('sort')->orderBy('id')->pluck('id')->map(fn ($v) => (int) $v)->all();
        $found = array_search((int) $id, $ids, true);
        abort_if($found === false, 404);
        $from = (int) $found; // daftar berindeks angka
        $to = $direction === 'up' ? $from - 1 : $from + 1;
        if (isset($ids[$to])) {
            [$ids[$from], $ids[$to]] = [$ids[$to], $ids[$from]];
        }
        foreach ($ids as $i => $key) {
            // Tanpa event model: urutan bukan perubahan isi yang perlu masuk log audit.
            $this->model::query()->whereKey($key)->update(['sort' => $i + 1]);
        }

        return back();
    }

    /**
     * Simpan data tervalidasi (dan unggahan) lalu kembali ke daftar.
     *
     * @param  array<string, mixed>  $data
     */
    protected function save(Model $model, array $data, Request $request): RedirectResponse
    {
        $model->fill(Arr::except($data, self::UPLOAD_KEYS));
        if ($this->ordered && ! $model->exists) {
            $model->setAttribute('sort', (int) $this->model::query()->max('sort') + 1);
        }
        $model->save();

        if ($model instanceof HasMedia) {
            $this->imageMax > 0 && $this->syncImages($model, $request);
            $this->hasFile && $this->syncFile($model, $request);
        }

        return redirect()->to($this->url('index'))->with('success', "{$this->label} disimpan.");
    }

    /** Hapus foto yang tidak dipertahankan, tambah unggahan baru, lalu urutkan sesuai `keep_images`. */
    private function syncImages(HasMedia $model, Request $request): void
    {
        $own = $model->getMedia('images');
        $new = array_values(array_filter((array) $request->file('images')));
        $replace = $this->imageMax === 1 && $new !== [];
        $new = $replace ? [end($new)] : $new;
        $keep = $replace ? [] : array_values(array_intersect(array_map('intval', (array) $request->input('keep_images', [])), $own->pluck('id')->all()));

        $own->each(fn (Media $m) => in_array($m->id, $keep, true) || $m->delete());
        $added = array_map(fn ($file) => $model->addMedia($file)->toMediaCollection('images')->id, $new);

        Media::setNewOrder([...$keep, ...$added]);
    }

    private function syncFile(HasMedia $model, Request $request): void
    {
        if ($request->file('file') || $request->boolean('remove_file')) {
            $model->clearMediaCollection('file');
        }
        if ($request->file('file')) {
            $model->addMediaFromRequest('file')->toMediaCollection('file');
        }
    }

    /** @return array<string, mixed> */
    private function mediaProps(Model $model): array
    {
        if (! $model instanceof HasMedia) {
            return [];
        }

        return [
            ...$this->imageMax > 0 ? ['images' => $model->getMedia('images')->map(fn (Media $m) => ['id' => $m->id, 'url' => $m->hasGeneratedConversion('thumb') ? $m->getUrl('thumb') : $m->getUrl()])->values()->all()] : [],
            ...$this->hasFile ? ['file_url' => $model->getFirstMediaUrl('file') ?: null] : [],
        ];
    }

    /**
     * Tautan baku tiap baris daftar.
     *
     * @return array<string, mixed>
     */
    protected function links(Model $model): array
    {
        $key = $model->getKey();
        $toggles = [];
        foreach ($this->toggles as $field) {
            $toggles[$field] = $this->url('toggle', [$key, $field]);
        }

        return [
            'id' => $key,
            'url' => $this->url('edit', $key),
            'delete_url' => $this->url('destroy', $key),
            'toggle_urls' => $toggles,
            ...$this->ordered ? ['move_url' => $this->url('move', $key)] : [],
        ];
    }

    /**
     * Kolom dua bahasa dalam bentuk tetap {id, en} untuk form.
     *
     * @return array{id: string, en: string}
     */
    protected function loc(Model $model, string $field): array
    {
        $value = (array) $model->getAttribute($field);

        return ['id' => (string) ($value['id'] ?? ''), 'en' => (string) ($value['en'] ?? '')];
    }

    /** @return array<string, array{title: string, description: string}> */
    protected function seo(Model $model): array
    {
        $value = (array) $model->getAttribute('seo');

        return collect(['id', 'en'])->mapWithKeys(fn ($l) => [$l => [
            'title' => (string) ($value[$l]['title'] ?? ''), 'description' => (string) ($value[$l]['description'] ?? ''),
        ]])->all();
    }

    /** Alamat halaman publik data ini (hanya bila punya slug). */
    protected function publicUrl(Model $model, string $path): ?string
    {
        return $model->getAttribute('slug') ? rtrim((string) config('app.url'), '/')."{$path}/{$model->getAttribute('slug')}" : null;
    }

    protected function find(string $id): Model
    {
        return $this->model::query()->findOrFail($id);
    }

    protected function page(string $name): string
    {
        return "admin/site/{$this->slug}/{$name}";
    }

    protected function url(string $action, mixed $parameters = []): string
    {
        return route("admin.site.{$this->slug}.{$action}", $parameters);
    }
}
