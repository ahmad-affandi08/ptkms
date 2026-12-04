<?php

namespace App\Domain\Site\Http\Controllers;

use App\Admin\Table;
use App\Domain\Site\Http\Requests\ServiceRequest;
use App\Domain\Site\Models\Service;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ServiceController extends ContentController
{
    protected string $model = Service::class;

    protected string $slug = 'services';

    protected string $label = 'Layanan';

    protected int $imageMax = 20;

    protected function table(Request $request): Table
    {
        return Table::make(Service::query()->with('media'), $request)->search(['title'])->defaultSort('sort')
            ->map(fn (Service $s) => [...$this->links($s), 'thumb' => $s->cover()['thumb'] ?? null, 'title' => $s->tr('title'), 'is_published' => $s->is_published]);
    }

    protected function record(Model $model): array
    {
        return [
            'title' => $this->loc($model, 'title'), 'excerpt' => $this->loc($model, 'excerpt'), 'body' => $this->loc($model, 'body'),
            'seo' => $this->seo($model), 'is_published' => $model->getAttribute('is_published'), 'public_url' => $this->publicUrl($model, '/layanan'),
        ];
    }

    public function store(ServiceRequest $request): RedirectResponse
    {
        return $this->save(new Service, $request->validated(), $request);
    }

    public function update(ServiceRequest $request, string $id): RedirectResponse
    {
        return $this->save($this->find($id), $request->validated(), $request);
    }
}
