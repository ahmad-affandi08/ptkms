<?php

namespace App\Admin;

use Closure;
use Illuminate\Contracts\Database\Eloquent\Builder as BuilderContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use JsonSerializable;

/**
 * Daftar sisi-server untuk layar admin: pencarian, urutan, filter, dan paginasi dari query string.
 * Bentuk keluaran dibaca komponen DataTable di frontend (lihat docs/ARCHITECTURE.md bagian 4.2).
 */
final class Table implements JsonSerializable
{
    /** @var list<string> */
    private array $search = [];

    /** @var list<string> */
    private array $sortable = [];

    /** @var array<string, Closure> */
    private array $filters = [];

    private string $sort = 'id';

    private string $dir = 'desc';

    private int $perPage = 25;

    private ?Closure $map = null;

    /** @param  Builder<Model>  $query */
    private function __construct(private Builder $query, private Request $request) {}

    /** @param  Builder<Model>|BuilderContract  $query */
    public static function make(BuilderContract $query, Request $request): self
    {
        /** @var Builder<Model> $query */
        return new self($query, $request);
    }

    /**
     * Kolom yang dicari (boleh `relasi.kolom`). Tiap kata harus cocok di salah satu kolom.
     *
     * @param  list<string>  $columns
     * @return $this
     */
    public function search(array $columns): self
    {
        $this->search = $columns;

        return $this;
    }

    /**
     * Kolom tabel ini yang boleh diurutkan (daftar putih; kolom relasi tidak didukung).
     *
     * @param  list<string>  $columns
     * @return $this
     */
    public function sortable(array $columns): self
    {
        $this->sortable = $columns;

        return $this;
    }

    /** @return $this */
    public function defaultSort(string $column, string $dir = 'asc'): self
    {
        $this->sort = $column;
        $this->dir = $dir === 'desc' ? 'desc' : 'asc';

        return $this;
    }

    /**
     * Filter bernama; dijalankan hanya bila `filters[nama]` terisi.
     *
     * @param  Closure  $apply  fn (Builder $query, mixed $value)
     * @return $this
     */
    public function filter(string $name, Closure $apply): self
    {
        $this->filters[$name] = $apply;

        return $this;
    }

    /** @return $this */
    public function perPage(int $perPage): self
    {
        $this->perPage = max(1, min($perPage, 100));

        return $this;
    }

    /**
     * Pemetaan baris model ke array yang dikirim ke frontend.
     *
     * @param  Closure  $map  fn (Model $row): array
     * @return $this
     */
    public function map(Closure $map): self
    {
        $this->map = $map;

        return $this;
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->get();
    }

    /** @return array{data: list<array<string, mixed>>, meta: array{page: int, last_page: int, per_page: int, total: int}, query: array{search: string, sort: string, dir: string, filters: array<string, mixed>, page: int}} */
    public function get(): array
    {
        $term = trim((string) $this->request->query('search', ''));
        $sort = in_array($this->request->query('sort'), $this->sortable, true) ? (string) $this->request->query('sort') : $this->sort;
        $dir = $this->request->query('sort') && in_array($this->request->query('sort'), $this->sortable, true)
            ? ($this->request->query('dir') === 'asc' ? 'asc' : 'desc') : ($this->dir === 'asc' ? 'asc' : 'desc');

        $query = clone $this->query;
        $term !== '' && $this->applySearch($query, $term);

        $active = [];
        foreach ($this->filters as $name => $apply) {
            $value = $this->request->query('filters')[$name] ?? null;
            if ($value !== null && $value !== '' && $value !== []) {
                $apply($query, $value);
                $active[$name] = $value;
            }
        }

        $query->orderBy($sort, $dir);
        $sort !== 'id' && $query->orderBy($query->getModel()->getQualifiedKeyName(), 'desc');

        $page = max(1, (int) $this->request->query('page', 1));
        $paginator = $query->paginate($this->perPage, ['*'], 'page', $page);
        $map = $this->map ?? fn (Model $model) => $model->toArray();

        return [
            'data' => array_values(array_map($map, $paginator->items())),
            'meta' => ['page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage(), 'per_page' => $paginator->perPage(), 'total' => $paginator->total()],
            'query' => ['search' => $term, 'sort' => $sort, 'dir' => $dir, 'filters' => $active, 'page' => $paginator->currentPage()],
        ];
    }

    /** @param  Builder<Model>  $query */
    private function applySearch(Builder $query, string $term): void
    {
        self::like($query, $this->search, $term);
    }

    /**
     * Setiap kata harus cocok di salah satu kolom (`relasi.kolom` untuk relasi). Dipakai pencarian tabel dan palet Ctrl+K.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $columns
     * @return Builder<TModel>
     */
    public static function like(Builder $query, array $columns, string $term): Builder
    {
        foreach (preg_split('/\s+/', $term) ?: [] as $word) {
            $like = '%'.addcslashes($word, '\\%_').'%';
            $query->where(function (Builder $group) use ($like, $columns) {
                foreach ($columns as $column) {
                    if (str_contains($column, '.')) {
                        [$relation, $field] = explode('.', $column, 2);
                        $group->orWhereHas($relation, fn (Builder $q) => $q->where($field, 'like', $like));
                    } else {
                        $group->orWhere($column, 'like', $like);
                    }
                }
            });
        }

        return $query;
    }
}
