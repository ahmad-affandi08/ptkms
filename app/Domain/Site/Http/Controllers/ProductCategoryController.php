<?php

namespace App\Domain\Site\Http\Controllers;

use App\Admin\Table;
use App\Domain\Site\Http\Requests\ProductCategoryRequest;
use App\Domain\Site\Models\ProductCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ProductCategoryController extends ContentController
{
    protected string $model = ProductCategory::class;

    protected string $slug = 'product-categories';

    protected string $label = 'Kategori';

    protected array $toggles = [];

    protected function table(Request $request): Table
    {
        return Table::make(ProductCategory::query()->withCount('products'), $request)->search(['name'])->defaultSort('sort')
            ->map(fn (ProductCategory $c) => [...$this->links($c), 'name' => $c->tr('name'), 'products_count' => $c->products_count]);
    }

    protected function record(Model $model): array
    {
        return ['name' => $this->loc($model, 'name')];
    }

    public function store(ProductCategoryRequest $request): RedirectResponse
    {
        return $this->save(new ProductCategory, $request->validated(), $request);
    }

    public function update(ProductCategoryRequest $request, string $id): RedirectResponse
    {
        return $this->save($this->find($id), $request->validated(), $request);
    }
}
