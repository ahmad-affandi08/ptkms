<?php

namespace App\Domain\Accounting\Http\Controllers;

use App\Admin\Table;
use App\Domain\Accounting\Http\Requests\JournalRequest;
use App\Domain\Accounting\Http\Requests\JournalReverseRequest;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Models\JournalLine;
use App\Http\Controllers\Controller;
use App\Support\Biz;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/** Jurnal: hanya ditambah (manual) atau dibalik; tidak ada ubah dan hapus. */
class JournalController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('admin/accounting/journals/index', [
            'table' => Table::make(Journal::query()->withSum('lines as total_debit', 'debit')->withExists('reversals'), $request)
                ->search(['number', 'description'])->sortable(['number', 'date'])->defaultSort('date', 'desc')
                ->filter('kind', fn ($q, $v) => $q->where('kind', $v))
                ->filter('date_from', fn ($q, $v) => $q->whereDate('date', '>=', $v))
                ->filter('date_to', fn ($q, $v) => $q->whereDate('date', '<=', $v))
                ->map(fn (Journal $j) => [
                    'id' => $j->id, 'number' => $j->number, 'date' => $j->date->toDateString(), 'description' => $j->description,
                    'source' => $this->sourceLabel($j), 'manual' => $j->kind === 'manual', 'total' => (float) $j->total_debit, 'reversed' => (bool) $j->reversals_exists,
                    'url' => route('admin.accounting.journals.show', $j),
                ])->get(),
            'filterOptions' => ['kind' => ['auto' => 'Otomatis dari dokumen', 'manual' => 'Manual']],
            'urls' => ['create' => route('admin.accounting.journals.create')],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/accounting/journals/form', [
            'accounts' => Account::usable()->get()->map(fn (Account $a) => ['value' => (string) $a->id, 'label' => $a->label()])->all(),
            'defaults' => ['date' => Biz::today()->toDateString()],
            'urls' => ['index' => route('admin.accounting.journals.index'), 'store' => route('admin.accounting.journals.store')],
        ]);
    }

    /** Jurnal tidak disimpan lewat model biasa: Journal::record memeriksa keseimbangan, akun aktif, dan tutup buku. */
    public function store(JournalRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $journal = Journal::record(Carbon::parse($data['date']), $data['description'], array_map(
            fn (array $l) => ['account' => (int) $l['account_id'], 'debit' => (float) ($l['debit'] ?? 0), 'credit' => (float) ($l['credit'] ?? 0), 'memo' => $l['memo'] ?? null], $data['lines'],
        ), ['kind' => 'manual']);

        return redirect()->route('admin.accounting.journals.show', $journal)->with('success', "Jurnal {$journal->number} dicatat.");
    }

    public function show(Journal $journal): Response
    {
        $journal->load('lines.account', 'creator', 'reversalOf', 'reversals');

        return Inertia::render('admin/accounting/journals/show', [
            'journal' => [
                'id' => $journal->id, 'number' => $journal->number, 'date' => $journal->date->toDateString(), 'description' => $journal->description,
                'source' => $this->sourceLabel($journal), 'manual' => $journal->kind === 'manual', 'creator' => $journal->creator?->name,
                'reversal_of' => $journal->reversalOf ? ['number' => $journal->reversalOf->number, 'url' => route('admin.accounting.journals.show', $journal->reversalOf)] : null,
                'reversals' => $journal->reversals->map(fn (Journal $r) => ['number' => $r->number, 'url' => route('admin.accounting.journals.show', $r)])->all(),
                'lines' => $journal->lines->map(fn (JournalLine $l) => ['id' => $l->id, 'account' => $l->account->label(), 'debit' => $l->debit, 'credit' => $l->credit, 'memo' => $l->memo])->all(),
            ],
            'can_reverse' => $this->canReverse($journal),
            'urls' => ['index' => route('admin.accounting.journals.index'), 'reverse' => route('admin.accounting.journals.reverse', $journal)],
        ]);
    }

    public function reverse(JournalReverseRequest $request, Journal $journal): RedirectResponse
    {
        // Jurnal dari dokumen dibalik lewat dokumennya (membatalkan faktur, tagihan, dst.), bukan langsung.
        $journal->source_type && throw new DomainException('Jurnal ini berasal dari dokumen; batalkan dokumennya untuk membaliknya.');
        $journal->isFixedAssetEntry() && throw new DomainException('Jurnal ini milik aset tetap; batalkan penyusutan lewat Aset Tetap › Penyusutan.');
        $reversal = $journal->reverse($request->validated('reason'), null, $request->user());

        return redirect()->route('admin.accounting.journals.show', $reversal)->with('success', "Jurnal pembalik {$reversal->number} dibuat.");
    }

    private function canReverse(Journal $journal): bool
    {
        return auth()->user()->can('akuntansi.jurnal') && ! $journal->reversal_of_id && ! $journal->isReversed() && ! $journal->source_type && ! $journal->isFixedAssetEntry();
    }

    private function sourceLabel(Journal $journal): string
    {
        // Jurnal otomatis tanpa dokumen sumber hanya penyusutan dan pelepasan aset tetap (satu jurnal mencakup banyak aset).
        $label = $journal->source_type ? (Journal::SOURCES[$journal->source_type] ?? 'Dokumen') : ($journal->kind === 'manual' ? 'Manual' : Journal::SOURCES['fixed_asset']);

        return $label.($journal->reversal_of_id ? ' (pembalik)' : '');
    }
}
