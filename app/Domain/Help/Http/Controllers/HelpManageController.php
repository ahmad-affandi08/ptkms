<?php

namespace App\Domain\Help\Http\Controllers;

use App\Admin\Table;
use App\Domain\Help\Http\Requests\HelpArticleRequest;
use App\Domain\Help\Models\HelpArticle;
use App\Domain\Help\Support\HelpLibrary;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Menulis dan mengubah artikel panduan serta nomor WhatsApp admin (izin bantuan.kelola di rute). */
class HelpManageController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('admin/help/manage', [
            'table' => Table::make(HelpArticle::query()->withCount([
                'feedback as yes_count' => fn ($q) => $q->where('helpful', true),
                'feedback as no_count' => fn ($q) => $q->where('helpful', false),
            ]), $request)
                ->search(['title', 'summary'])->sortable(['title', 'sort'])->defaultSort('sort', 'asc')
                ->filter('category', fn ($q, $v) => $q->where('category', $v))
                ->filter('platform', fn ($q, $v) => $q->where('platform', $v))
                ->map(fn (HelpArticle $a) => [
                    'id' => $a->id, 'title' => $a->title, 'category' => HelpArticle::CATEGORIES[$a->category] ?? $a->category, 'platform' => HelpArticle::PLATFORMS[$a->platform] ?? $a->platform,
                    'is_published' => $a->is_published, 'yes' => (int) $a->getAttribute('yes_count'), 'no' => (int) $a->getAttribute('no_count'), 'url' => route('admin.help.manage.edit', $a->id),
                ])->get(),
            'filterOptions' => ['category' => HelpArticle::CATEGORIES, 'platform' => HelpArticle::PLATFORMS],
            'whatsapp' => (string) (Setting::get('help')['whatsapp'] ?? ''),
            'effective_whatsapp' => HelpLibrary::whatsapp(),
            'urls' => ['index' => route('admin.help.index'), 'create' => route('admin.help.manage.create'), 'settings' => route('admin.help.manage.settings')],
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function store(HelpArticleRequest $request): RedirectResponse
    {
        HelpArticle::create($request->articleData());

        return redirect()->route('admin.help.manage.index')->with('success', 'Artikel ditambahkan.');
    }

    public function edit(int $article): Response
    {
        return $this->form(HelpArticle::query()->findOrFail($article));
    }

    public function update(HelpArticleRequest $request, int $article): RedirectResponse
    {
        $model = HelpArticle::query()->findOrFail($article);
        $model->update($request->articleData($model));

        return redirect()->route('admin.help.manage.index')->with('success', 'Artikel disimpan.');
    }

    public function destroy(int $article): RedirectResponse
    {
        HelpArticle::query()->findOrFail($article)->delete();

        return redirect()->route('admin.help.manage.index')->with('success', 'Artikel dihapus.');
    }

    public function settings(Request $request): RedirectResponse
    {
        $data = $request->validate(['whatsapp' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ()-]{8,}$/']], [], ['whatsapp' => 'nomor WhatsApp']);
        Setting::put([...Setting::get('help'), 'whatsapp' => $data['whatsapp'] ?? null], 'help');

        return back()->with('success', 'Nomor WhatsApp disimpan.');
    }

    private function form(?HelpArticle $article): Response
    {
        return Inertia::render('admin/help/form', [
            'article' => [
                'title' => $article->title ?? '', 'summary' => $article->summary ?? '', 'category' => $article->category ?? 'mulai', 'platform' => $article->platform ?? 'both',
                'permissions' => $article->permissions ?? [], 'needs_employee' => $article->needs_employee ?? false, 'steps' => implode("\n", $article->steps ?? []),
                'tip' => $article->tip ?? '', 'pages' => implode("\n", $article->pages ?? []), 'starter' => $article->starter ?? false, 'common' => $article->common ?? false,
                'problem' => $article->problem ?? false, 'announced_on' => $article?->announced_on?->toDateString() ?? '', 'is_published' => $article->is_published ?? true,
                'sort' => $article->sort ?? '',
            ],
            'options' => [
                'categories' => HelpArticle::CATEGORIES, 'platforms' => HelpArticle::PLATFORMS,
                'permissions' => collect(Access::PERMISSIONS)->flatMap(fn (array $group, string $name) => collect($group)->map(fn (string $label, string $key) => ['value' => $key, 'label' => "{$name}: {$label}"])->values())->values()->all(),
            ],
            'urls' => [
                'index' => route('admin.help.manage.index'),
                'save' => $article ? route('admin.help.manage.update', $article->id) : route('admin.help.manage.store'),
                'destroy' => $article ? route('admin.help.manage.destroy', $article->id) : null,
            ],
        ]);
    }
}
