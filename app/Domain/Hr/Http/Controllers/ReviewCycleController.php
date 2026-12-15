<?php

namespace App\Domain\Hr\Http\Controllers;

use App\Admin\Table;
use App\Domain\Hr\Models\PerformanceReview;
use App\Domain\Hr\Models\ReviewCycle;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/** Siklus penilaian kinerja di back office: SDM membuka siklus, memantau siapa yang sudah dinilai, lalu menutupnya. Pengisian dilakukan atasan di ponsel. */
class ReviewCycleController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('admin/hr/performance/index', [
            'table' => Table::make(ReviewCycle::query()->withCount(['reviews', 'reviews as done_count' => fn ($q) => $q->whereIn('status', ['submitted', 'acknowledged'])])
                ->withAvg('reviews as avg_score', 'average'), $request)
                ->search(['name'])->sortable(['id'])->defaultSort('id', 'desc')
                ->map(fn (ReviewCycle $c) => [
                    'id' => $c->id, 'name' => $c->name, 'period' => $c->period_start->translatedFormat('j M Y').' – '.$c->period_end->translatedFormat('j M Y'),
                    'status' => $c->status, 'total' => $c->reviews_count, 'done' => $c->done_count, 'average' => $c->avg_score !== null ? round((float) $c->avg_score, 2) : null,
                    'show_url' => route('admin.hr.performance-cycles.show', $c), 'close_url' => $c->isOpen() ? route('admin.hr.performance-cycles.close', $c) : null,
                ]),
            'urls' => ['store' => route('admin.hr.performance-cycles.store')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'period_start' => ['required', 'date'], 'period_end' => ['required', 'date', 'after_or_equal:period_start'],
        ], [], ['name' => 'nama siklus', 'period_start' => 'awal periode', 'period_end' => 'akhir periode']);
        $cycle = ReviewCycle::start($data['name'], Carbon::parse($data['period_start']), Carbon::parse($data['period_end']), $request->user() ?? abort(403));

        return redirect()->route('admin.hr.performance-cycles.show', $cycle)->with('success', 'Siklus dibuka. Atasan diberi tahu untuk menilai timnya.');
    }

    public function show(ReviewCycle $performanceCycle): Response
    {
        $reviews = $performanceCycle->reviews()->with(['employee.department', 'reviewer'])->get()->sortBy(fn (PerformanceReview $r) => $r->employee->full_name)->values();

        return Inertia::render('admin/hr/performance/show', [
            'cycle' => ['id' => $performanceCycle->id, 'name' => $performanceCycle->name, 'status' => $performanceCycle->status,
                'period' => $performanceCycle->period_start->translatedFormat('j M Y').' – '.$performanceCycle->period_end->translatedFormat('j M Y')],
            'criteria' => PerformanceReview::CRITERIA,
            'reviews' => $reviews->map(fn (PerformanceReview $r) => [
                'id' => $r->id, 'employee' => $r->employee->full_name, 'department' => $r->employee->department?->name, 'reviewer' => $r->reviewer?->name,
                'status' => $r->status, 'average' => $r->average, 'scores' => $r->scores ?? (object) [], 'strengths' => $r->strengths, 'improvements' => $r->improvements, 'reply' => $r->reply,
            ])->all(),
            'urls' => ['index' => route('admin.hr.performance-cycles.index')],
        ]);
    }

    public function close(ReviewCycle $performanceCycle): RedirectResponse
    {
        $performanceCycle->close();

        return back()->with('success', 'Siklus ditutup. Lembar yang belum diisi tidak bisa diisi lagi.');
    }
}
