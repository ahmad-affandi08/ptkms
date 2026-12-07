<?php

namespace App\Domain\Site\Http\Controllers;

use App\Admin\Table;
use App\Domain\Site\Http\Requests\ProjectRequest;
use App\Domain\Site\Models\Project;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ProjectController extends ContentController
{
    protected string $model = Project::class;

    protected string $slug = 'projects';

    protected string $label = 'Proyek';

    protected int $imageMax = 20;

    protected function table(Request $request): Table
    {
        return Table::make(Project::query()->with('media'), $request)->search(['title', 'client', 'location'])->sortable(['year'])->defaultSort('sort')
            ->map(fn (Project $p) => [
                ...$this->links($p), 'thumb' => $p->cover()['thumb'] ?? null, 'title' => $p->tr('title'), 'client' => $p->client, 'year' => $p->year, 'is_published' => $p->is_published,
            ]);
    }

    protected function record(Model $model): array
    {
        /** @var Project $model */
        return [
            'title' => $this->loc($model, 'title'), 'excerpt' => $this->loc($model, 'excerpt'), 'body' => $this->loc($model, 'body'),
            'client' => $model->client ?? '', 'customer_id' => (string) ($model->customer_id ?? ''), 'location' => $model->location ?? '', 'year' => $model->year ?? '',
            'is_published' => $model->is_published, 'public_url' => $this->publicUrl($model, '/proyek'),
        ];
    }

    protected function options(): array
    {
        return ['customers' => $this->customerOptions()];
    }

    public function store(ProjectRequest $request): RedirectResponse
    {
        return $this->save(new Project, $request->validated(), $request);
    }

    public function update(ProjectRequest $request, string $id): RedirectResponse
    {
        return $this->save($this->find($id), $request->validated(), $request);
    }
}
