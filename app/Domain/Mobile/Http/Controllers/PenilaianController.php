<?php

namespace App\Domain\Mobile\Http\Controllers;

use App\Domain\Hr\Models\PerformanceReview;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Penilaian kinerja di ponsel: atasan menilai bawahan, karyawan membaca hasilnya dan boleh menanggapi. */
class PenilaianController extends Controller
{
    /**
     * Lembar yang menunggu penilaian pengguna ini (siklus masih terbuka).
     *
     * @return Builder<PerformanceReview>
     */
    public static function toReview(User $user): Builder
    {
        return PerformanceReview::where('status', 'pending')->whereHas('cycle', fn ($c) => $c->where('status', 'open'))
            ->where(fn (Builder $q) => $q->where('reviewer_id', $user->id)->when($user->can('kinerja.kelola'), fn ($w) => $w->orWhereNull('reviewer_id')))
            ->whereHas('employee', fn ($e) => $e->where(fn ($x) => $x->whereNull('user_id')->orWhere('user_id', '!=', $user->id)));
    }

    /**
     * Hasil milik pengguna yang belum ia tandai sudah dibaca.
     *
     * @return Builder<PerformanceReview>
     */
    public static function unread(User $user): Builder
    {
        return PerformanceReview::where('status', 'submitted')->whereHas('employee', fn ($e) => $e->where('user_id', $user->id));
    }

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $row = fn (PerformanceReview $r) => [
            'id' => $r->id, 'employee' => $r->employee->full_name, 'cycle' => $r->cycle->name, 'status' => $r->status, 'average' => $r->average,
            'url' => route('admin.mobile.penilaian.show', $r),
        ];

        return Inertia::render('admin/m/penilaian/index', [
            'todo' => self::toReview($user)->with(['employee', 'cycle'])->orderBy('id')->get()->map($row)->all(),
            'mine' => PerformanceReview::whereIn('status', ['submitted', 'acknowledged'])->whereHas('employee', fn ($e) => $e->where('user_id', $user->id))
                ->with(['employee', 'cycle'])->latest('submitted_at')->limit(20)->get()->map($row)->all(),
            'given' => PerformanceReview::where('reviewer_id', $user->id)->whereIn('status', ['submitted', 'acknowledged'])
                ->with(['employee', 'cycle'])->latest('submitted_at')->limit(20)->get()->map($row)->all(),
            'home' => route('admin.mobile.saya'),
        ]);
    }

    public function show(Request $request, int $review): Response
    {
        $user = $this->user($request);
        $r = PerformanceReview::visibleTo($user)->with(['employee', 'cycle', 'reviewer'])->findOrFail($review);
        $scores = $r->scores ?? [];

        return Inertia::render('admin/m/penilaian/show', [
            'review' => [
                'id' => $r->id, 'employee' => $r->employee->full_name, 'job_title' => $r->employee->job_title, 'cycle' => $r->cycle->name,
                'period' => $r->cycle->period_start->translatedFormat('j M Y').' – '.$r->cycle->period_end->translatedFormat('j M Y'),
                'status' => $r->status, 'average' => $r->average, 'reviewer' => $r->reviewer?->name, 'strengths' => $r->strengths, 'improvements' => $r->improvements, 'reply' => $r->reply,
                'scores' => collect(PerformanceReview::CRITERIA)->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label, 'value' => $scores[$key] ?? null])->values()->all(),
            ],
            'scale' => PerformanceReview::SCALE,
            'can_submit' => $r->canReviewBy($user),
            'can_ack' => $r->canAcknowledgeBy($user),
            'urls' => ['submit' => route('admin.mobile.penilaian.submit', $r), 'ack' => route('admin.mobile.penilaian.ack', $r), 'back' => route('admin.mobile.penilaian.index')],
        ]);
    }

    public function submit(Request $request, int $review): RedirectResponse
    {
        $user = $this->user($request);
        $data = $request->validate([
            'scores' => ['required', 'array'], ...collect(PerformanceReview::CRITERIA)->mapWithKeys(fn (string $label, string $key) => ["scores.$key" => ['required', 'integer', 'between:1,5']])->all(), 'strengths' => ['nullable', 'string', 'max:2000'], 'improvements' => ['nullable', 'string', 'max:2000'],
        ], [], collect(PerformanceReview::CRITERIA)->mapWithKeys(fn (string $label, string $key) => ["scores.$key" => strtolower($label)])->all());
        PerformanceReview::visibleTo($user)->findOrFail($review)->submit($user, $data['scores'], $data['strengths'] ?? null, $data['improvements'] ?? null);

        return redirect()->route('admin.mobile.penilaian.index')->with('success', 'Penilaian terkirim dan karyawan diberi tahu.');
    }

    public function acknowledge(Request $request, int $review): RedirectResponse
    {
        $user = $this->user($request);
        $data = $request->validate(['reply' => ['nullable', 'string', 'max:2000']]);
        PerformanceReview::visibleTo($user)->findOrFail($review)->acknowledge($user, $data['reply'] ?? null);

        return back()->with('success', 'Terima kasih, penilaian ditandai sudah dibaca.');
    }

    private function user(Request $request): User
    {
        return $request->user() ?? abort(403);
    }
}
