<?php

namespace App\Domain\Site\Http\Controllers;

use App\Admin\Table;
use App\Domain\FieldService\Models\Partner;
use App\Domain\Site\Http\Requests\ProductRequest;
use App\Domain\Site\Models\Product;
use App\Domain\Site\Models\ProductCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ProductController extends ContentController
{
    protected string $model = Product::class;

    protected string $slug = 'products';

    protected string $label = 'Produk';

    protected array $toggles = ['is_published', 'is_featured'];

    protected int $imageMax = 20;

    protected function table(Request $request): Table
    {
        return Table::make(Product::query()->with(['media', 'category', 'brand']), $request)
            ->search(['name', 'model', 'akl_number'])->sortable(['name'])->defaultSort('sort')
            ->filter('type', fn ($q, $v) => $q->where('type', $v))
            ->filter('product_category_id', fn ($q, $v) => $q->where('product_category_id', $v))
            ->filter('brand_id', fn ($q, $v) => $q->where('brand_id', $v))
            ->map(fn (Product $p) => [
                ...$this->links($p), 'thumb' => $p->cover()['thumb'] ?? null, 'name' => $p->name, 'model' => $p->model, 'type' => $p->type,
                'category' => $p->category?->tr('name'), 'brand' => $p->brand?->name, 'is_featured' => $p->is_featured, 'is_published' => $p->is_published,
            ]);
    }

    protected function filterOptions(): array
    {
        return [
            'type' => Product::TYPES,
            'category' => $this->categories(),
            'brand' => Partner::query()->orderBy('name')->pluck('name', 'id')->all(),
        ];
    }

    protected function options(): array
    {
        return [
            'types' => Product::TYPES,
            'categories' => $this->categories(),
            'brands' => Partner::query()->where('type', 'brand')->orderBy('name')->pluck('name', 'id')->all(),
        ];
    }

    /** @return array<int, string> */
    private function categories(): array
    {
        return ProductCategory::query()->orderBy('sort')->get()->mapWithKeys(fn (ProductCategory $c) => [$c->id => (string) $c->tr('name')])->all();
    }

    protected function record(Model $model): array
    {
        /** @var Product $model */
        return [
            'type' => $model->type, 'name' => $model->name, 'model' => $model->model ?? '', 'akl_number' => $model->akl_number ?? '',
            'product_category_id' => (string) ($model->product_category_id ?? ''), 'brand_id' => (string) ($model->brand_id ?? ''),
            'excerpt' => $this->loc($model, 'excerpt'), 'description' => $this->loc($model, 'description'), 'specs' => array_values((array) $model->specs),
            'seo' => $this->seo($model), 'is_published' => $model->is_published, 'is_featured' => $model->is_featured,
            'demo_url' => $model->demo_url ?? '', 'tokopedia_url' => $model->tokopedia_url ?? '', 'shopee_url' => $model->shopee_url ?? '',
            'public_url' => $this->publicUrl($model, '/produk'),
        ];
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        return $this->save(new Product, $request->validated() + ['specs' => []], $request);
    }

    public function update(ProductRequest $request, string $id): RedirectResponse
    {
        return $this->save($this->find($id), $request->validated() + ['specs' => []], $request);
    }
}
