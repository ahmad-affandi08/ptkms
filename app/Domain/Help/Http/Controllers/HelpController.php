<?php

namespace App\Domain\Help\Http\Controllers;

use App\Domain\Help\Models\HelpArticle;
use App\Domain\Help\Models\HelpFeedback;
use App\Domain\Help\Support\HelpLibrary;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Biz;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Pusat Bantuan back office: daftar, satu artikel, penilaian, dan artikel untuk halaman yang sedang dibuka (tombol "?"). */
class HelpController extends Controller
{
    /** Pengumuman lebih lama dari ini tidak lagi ditampilkan sebagai "Yang baru". */
    private const NEW_DAYS = 90;

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $articles = HelpLibrary::for($user, 'desktop');

        return Inertia::render('admin/help/index', [
            'articles' => $articles->map(fn (HelpArticle $a) => [...HelpLibrary::card($a), 'url' => route('admin.help.show', $a->slug)])->all(),
            'news' => HelpLibrary::for($user)->filter(fn (HelpArticle $a) => $a->announced_on !== null && $a->announced_on->gte(Biz::today()->subDays(self::NEW_DAYS)))
                ->sortByDesc(fn (HelpArticle $a) => $a->announced_on)->take(5)
                ->map(fn (HelpArticle $a) => ['title' => $a->title, 'summary' => $a->summary, 'date' => $a->announced_on?->toDateString(), 'url' => route('admin.help.show', $a->slug)])->values()->all(),
            'categories' => array_intersect_key(HelpArticle::CATEGORIES, $articles->pluck('category', 'category')->all()),
            'whatsapp' => HelpLibrary::whatsapp(),
            'manage_url' => $user->can('bantuan.kelola') ? route('admin.help.manage.index') : null,
        ]);
    }

    public function show(Request $request, string $slug): Response
    {
        $user = $this->user($request);
        $visible = HelpLibrary::for($user);
        $article = $visible->firstWhere('slug', $slug) ?? abort(404);

        return Inertia::render('admin/help/show', [
            'article' => HelpLibrary::full($article, $user),
            'related' => $visible->filter(fn (HelpArticle $a) => $a->category === $article->category && $a->id !== $article->id)->take(4)
                ->map(fn (HelpArticle $a) => ['title' => $a->title, 'url' => route('admin.help.show', $a->slug)])->values()->all(),
            'whatsapp' => HelpLibrary::whatsapp(),
            'urls' => ['index' => route('admin.help.index'), 'feedback' => route('admin.help.feedback', $article->slug)],
        ]);
    }

    /** Artikel yang menyebut halaman ini pada `pages` (awalan nama komponen Inertia). Dipanggil saat tombol "?" dibuka. */
    public function context(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $page = (string) $request->query('page', '');

        $matches = HelpLibrary::for($user, 'desktop')->filter(function (HelpArticle $a) use ($page) {
            foreach ($a->pages ?? [] as $prefix) {
                if ($prefix !== '' && ($page === $prefix || str_starts_with($page, rtrim($prefix, '/').'/'))) {
                    return true;
                }
            }

            return false;
        })->take(3);

        return response()->json([
            'articles' => $matches->map(fn (HelpArticle $a) => [...HelpLibrary::full($a, $user), 'url' => route('admin.help.show', $a->slug), 'feedback_url' => route('admin.help.feedback', $a->slug)])->values()->all(),
            'index_url' => route('admin.help.index'),
        ]);
    }

    public function feedback(Request $request, string $slug): RedirectResponse|JsonResponse
    {
        $user = $this->user($request);
        $article = HelpLibrary::for($user)->firstWhere('slug', $slug) ?? abort(404);
        $data = $request->validate(['helpful' => ['required', 'boolean']]);

        HelpFeedback::query()->updateOrCreate(['help_article_id' => $article->id, 'user_id' => $user->id], ['helpful' => (bool) $data['helpful']]);

        return $request->expectsJson() && ! $request->inertia() ? response()->json(['ok' => true]) : back();
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
