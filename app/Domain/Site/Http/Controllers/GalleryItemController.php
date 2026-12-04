<?php

namespace App\Domain\Site\Http\Controllers;

use App\Admin\Table;
use App\Domain\Site\Http\Requests\GalleryItemRequest;
use App\Domain\Site\Models\GalleryItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class GalleryItemController extends ContentController
{
    protected string $model = GalleryItem::class;

    protected string $slug = 'gallery-items';

    protected string $label = 'Foto galeri';

    protected int $imageMax = 1;

    protected function table(Request $request): Table
    {
        return Table::make(GalleryItem::query()->with('media'), $request)->search(['caption'])->defaultSort('sort')
            ->map(fn (GalleryItem $g) => [
                ...$this->links($g), 'thumb' => $g->cover()['thumb'] ?? null, 'caption' => $g->tr('caption'), 'is_published' => $g->is_published,
            ]);
    }

    protected function record(Model $model): array
    {
        return ['caption' => $this->loc($model, 'caption'), 'is_published' => $model->getAttribute('is_published')];
    }

    public function store(GalleryItemRequest $request): RedirectResponse
    {
        return $this->save(new GalleryItem, $request->validated(), $request);
    }

    public function update(GalleryItemRequest $request, string $id): RedirectResponse
    {
        return $this->save($this->find($id), $request->validated(), $request);
    }
}
