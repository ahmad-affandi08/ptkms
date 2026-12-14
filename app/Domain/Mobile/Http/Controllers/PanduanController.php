<?php

namespace App\Domain\Mobile\Http\Controllers;

use App\Domain\Help\Models\HelpArticle;
use App\Domain\Help\Support\HelpLibrary;
use App\Domain\Hr\Models\Attendance;
use App\Domain\Hr\Support\HrSettings;
use App\Domain\Hr\Support\Staff;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Panduan di aplikasi HP: daftar menurut peran, satu artikel, dan layar "Cek HP" (pemeriksaannya berjalan di ponsel). */
class PanduanController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $staff = Staff::of($user);
        $canClock = $staff !== null && $staff->attendance_mode !== 'exempt';

        return Inertia::render('admin/m/panduan/index', [
            'articles' => HelpLibrary::for($user, 'mobile')->map(fn (HelpArticle $a) => [...HelpLibrary::card($a), 'url' => route('admin.mobile.panduan.show', $a->slug)])->all(),
            'role' => $user->getRoleNames()->first(),
            // null = tidak wajib absen, jadi langkah "absen pertama" tidak ditampilkan.
            'has_clocked' => $canClock ? Attendance::query()->where('employee_id', $staff->id)->whereNotNull('clock_in_at')->exists() : null,
            'contact' => $this->contact($user),
            'urls' => ['check' => route('admin.mobile.panduan.cek'), 'absen' => $canClock ? route('admin.mobile.absen') : null],
        ]);
    }

    public function show(Request $request, string $slug): Response
    {
        $user = $this->user($request);
        $visible = HelpLibrary::for($user);
        $article = $visible->firstWhere('slug', $slug) ?? abort(404);

        return Inertia::render('admin/m/panduan/show', [
            'article' => HelpLibrary::full($article, $user),
            'related' => $visible->filter(fn (HelpArticle $a) => $a->category === $article->category && $a->id !== $article->id && $a->platform !== 'desktop')->take(3)
                ->map(fn (HelpArticle $a) => ['title' => $a->title, 'url' => route('admin.mobile.panduan.show', $a->slug)])->values()->all(),
            'contact' => $this->contact($user),
            'urls' => ['index' => route('admin.mobile.panduan.index'), 'feedback' => route('admin.help.feedback', $article->slug)],
        ]);
    }

    public function check(Request $request): Response
    {
        return Inertia::render('admin/m/panduan/cek', [
            'contact' => $this->contact($this->user($request)),
            // Batas akurasi yang sama dengan yang dipakai server saat absen.
            'max_accuracy' => (int) HrSettings::get('max_accuracy_m'),
            'urls' => ['index' => route('admin.mobile.panduan.index')],
        ]);
    }

    /** @return array{whatsapp: string|null, name: string, role: string|null} */
    private function contact(User $user): array
    {
        return ['whatsapp' => HelpLibrary::whatsapp(), 'name' => $user->name, 'role' => $user->getRoleNames()->first()];
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
