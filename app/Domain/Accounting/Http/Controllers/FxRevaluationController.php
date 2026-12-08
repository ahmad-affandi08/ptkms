<?php

namespace App\Domain\Accounting\Http\Controllers;

use App\Domain\Accounting\Models\FxRevaluation;
use App\Domain\Accounting\Support\FxRevaluator;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Biz;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Revaluasi kurs akhir periode. Melihat butuh akuntansi.lihat; menjalankan dan membatalkan butuh kurs.kelola (rute). */
class FxRevaluationController extends Controller
{
    public function index(Request $request): Response
    {
        $date = $this->date($request->query('as_of')) ?? Biz::today()->subMonthNoOverflow()->endOfMonth();
        $preview = null;
        $error = null;
        try {
            $preview = FxRevaluator::preview($date);
        } catch (DomainException $e) {
            $error = $e->getMessage(); // mis. kurs penutupan belum diisi
        }
        $latest = FxRevaluation::query()->max('as_of');

        return Inertia::render('admin/accounting/fx-revaluation/index', [
            'as_of' => $date->toDateString(),
            'preview' => $preview,
            'error' => $error,
            'history' => FxRevaluation::query()->orderByDesc('as_of')->limit(24)->get()->map(fn (FxRevaluation $r) => [
                'id' => $r->id, 'as_of' => $r->as_of->toDateString(), 'receivable' => $r->receivable_adjustment, 'payable' => $r->payable_adjustment,
                'journal_url' => $r->journal_id ? route('admin.accounting.journals.show', $r->journal_id) : null,
                'undo_url' => $latest && $r->as_of->toDateString() === substr((string) $latest, 0, 10) ? route('admin.accounting.fx-revaluation.undo', $r) : null,
            ])->values()->all(),
            'can_manage' => (bool) $request->user()?->can('kurs.kelola'),
            'urls' => ['index' => route('admin.accounting.fx-revaluation.index'), 'run' => route('admin.accounting.fx-revaluation.run'), 'currencies' => route('admin.accounting.currencies.index')],
        ]);
    }

    public function run(Request $request): RedirectResponse
    {
        $data = $request->validate(['as_of' => ['required', 'date']]);
        $user = $request->user();
        $user instanceof User || abort(403);
        $revaluation = FxRevaluator::run(CarbonImmutable::parse($data['as_of']), $user);

        return redirect()->route('admin.accounting.fx-revaluation.index', ['as_of' => $revaluation->as_of->toDateString()])->with('success', 'Revaluasi dijurnalkan; jurnal baliknya otomatis bertanggal sehari sesudahnya.');
    }

    public function undo(Request $request, FxRevaluation $fxRevaluation): RedirectResponse
    {
        $user = $request->user();
        $user instanceof User || abort(403);
        FxRevaluator::undo($fxRevaluation, $user);

        return back()->with('success', 'Revaluasi dibatalkan.');
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 ? CarbonImmutable::parse($value) : null;
    }
}
