<?php

namespace App\Domain\Site\Http\Controllers;

use App\Admin\Table;
use App\Domain\Site\Http\Requests\PostRequest;
use App\Domain\Site\Models\Post;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PostController extends ContentController
{
    protected string $model = Post::class;

    protected string $slug = 'posts';

    protected string $label = 'Artikel';

    protected bool $ordered = false;

    protected array $toggles = [];

    protected int $imageMax = 1;

    protected function table(Request $request): Table
    {
        return Table::make(Post::query()->with('media'), $request)->search(['title'])->sortable(['published_at'])->defaultSort('published_at', 'desc')
            ->map(fn (Post $p) => [
                ...$this->links($p), 'thumb' => $p->cover()['thumb'] ?? null, 'title' => $p->tr('title'), 'published_at' => $p->published_at?->format('Y-m-d H:i:s'),
                'scheduled' => (bool) $p->published_at?->isFuture(),
            ]);
    }

    protected function record(Model $model): array
    {
        /** @var Post $model */
        return [
            'title' => $this->loc($model, 'title'), 'excerpt' => $this->loc($model, 'excerpt'), 'body' => $this->loc($model, 'body'),
            'seo' => $this->seo($model), 'published_at' => $model->published_at?->format('Y-m-d H:i:s') ?? '', 'public_url' => $this->publicUrl($model, '/artikel'),
        ];
    }

    public function store(PostRequest $request): RedirectResponse
    {
        return $this->save(new Post, $request->validated(), $request);
    }

    public function update(PostRequest $request, string $id): RedirectResponse
    {
        return $this->save($this->find($id), $request->validated(), $request);
    }
}
