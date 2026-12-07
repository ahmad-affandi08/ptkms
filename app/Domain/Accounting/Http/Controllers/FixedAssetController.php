<?php

namespace App\Domain\Accounting\Http\Controllers;

use App\Admin\Table;
use App\Domain\Accounting\Http\Requests\FixedAssetDisposeRequest;
use App\Domain\Accounting\Http\Requests\FixedAssetRequest;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\FixedAsset;
use App\Domain\Accounting\Models\FixedAssetDepreciation;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Support\Depreciation;
use App\Http\Controllers\Controller;
use App\Support\Biz;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Aset tetap: daftar, form, penyusutan bulanan, dan pelepasan. Melihat butuh akuntansi.lihat; mengubah butuh aset.kelola (rute). */
class FixedAssetController extends Controller
{
    /** Kolom yang membentuk angka penyusutan: dikunci setelah ada penyusutan terjurnal. */
    private const LOCKED = ['acquired_on', 'depreciation_start', 'cost', 'residual_value', 'useful_life_months', 'accumulated_opening', 'asset_account_id', 'accumulated_account_id', 'expense_account_id'];

    public function index(Request $request): Response
    {
        $active = FixedAsset::query()->where('status', 'active');

        return Inertia::render('admin/accounting/fixed-assets/index', [
            'table' => Table::make(FixedAsset::query(), $request)
                ->search(['code', 'name', 'serial_number', 'location'])
                ->sortable(['code', 'name', 'acquired_on', 'cost'])
                ->defaultSort('code', 'asc')
                ->filter('status', fn ($q, $v) => $q->where('status', $v))
                ->filter('category', fn ($q, $v) => $q->where('category', $v))
                ->map(fn (FixedAsset $a) => [
                    'id' => $a->id, 'code' => $a->code, 'name' => $a->name, 'category' => FixedAsset::CATEGORIES[$a->category] ?? $a->category, 'acquired_on' => $a->acquired_on->toDateString(),
                    'cost' => $a->cost, 'accumulated' => $a->accumulated_depreciation, 'book_value' => $a->bookValue(), 'status' => $a->status,
                    'url' => route('admin.accounting.fixed-assets.show', $a),
                ])->get(),
            'totals' => [
                'cost' => (float) (clone $active)->sum('cost'), 'accumulated' => (float) (clone $active)->sum('accumulated_depreciation'),
                'book_value' => (float) (clone $active)->selectRaw('COALESCE(SUM(cost - accumulated_depreciation), 0) as v')->value('v'),
            ],
            'filterOptions' => ['status' => FixedAsset::STATUSES, 'category' => FixedAsset::CATEGORIES],
            'can_manage' => (bool) $request->user()?->can('aset.kelola'),
            'urls' => ['create' => route('admin.accounting.fixed-assets.create'), 'depreciation' => route('admin.accounting.fixed-assets.depreciation')],
        ]);
    }

    public function create(): Response
    {
        return $this->form(null);
    }

    public function store(FixedAssetRequest $request): RedirectResponse
    {
        $data = $this->normalized($request->validated());
        $payment = isset($data['acquisition_account_id']) ? Account::query()->whereKey($data['acquisition_account_id'])->first() : null;
        unset($data['acquisition_account_id']);

        $journal = DB::transaction(function () use ($data, $payment, $request) {
            $asset = FixedAsset::create($data + ['code' => FixedAsset::nextCode(), 'accumulated_depreciation' => $data['accumulated_opening']]);

            return [$asset, $asset->recordAcquisition($payment, $request->user())];
        });
        [$asset, $entry] = $journal;

        return redirect()->route('admin.accounting.fixed-assets.show', $asset)->with('success', $entry ? "Aset ditambahkan dan perolehannya dijurnalkan ({$entry->number})." : 'Aset ditambahkan. Perolehannya belum dijurnalkan: catat lewat tagihan pemasok, voucher, atau jurnal.');
    }

    public function show(Request $request, FixedAsset $fixedAsset): Response
    {
        $asset = $fixedAsset->load(['depreciations.journal']);
        $user = $request->user();

        return Inertia::render('admin/accounting/fixed-assets/show', [
            'asset' => [
                'id' => $asset->id, 'code' => $asset->code, 'name' => $asset->name, 'category' => FixedAsset::CATEGORIES[$asset->category] ?? $asset->category, 'status' => $asset->status,
                'serial_number' => $asset->serial_number, 'location' => $asset->location, 'notes' => $asset->notes,
                'acquired_on' => $asset->acquired_on->toDateString(), 'depreciation_start' => $asset->depreciation_start->toDateString(),
                'cost' => $asset->cost, 'residual_value' => $asset->residual_value, 'useful_life_months' => $asset->useful_life_months, 'monthly' => $asset->monthly(),
                'accumulated_opening' => $asset->accumulated_opening, 'accumulated' => $asset->accumulated_depreciation, 'book_value' => $asset->bookValue(), 'remaining' => $asset->remaining(),
                'disposed_on' => $asset->disposed_on?->toDateString(), 'disposal_proceeds' => $asset->disposal_proceeds,
                'disposal_journal_url' => $asset->disposal_journal_id ? route('admin.accounting.journals.show', $asset->disposal_journal_id) : null,
                'acquisition_journal_url' => $asset->acquisition_journal_id ? route('admin.accounting.journals.show', $asset->acquisition_journal_id) : null,
            ],
            'history' => $asset->depreciations->map(fn (FixedAssetDepreciation $d) => [
                'id' => $d->id, 'period' => $d->period->toDateString(), 'amount' => $d->amount, 'journal' => $d->journal->number, 'journal_url' => route('admin.accounting.journals.show', $d->journal_id),
            ])->all(),
            'can_manage' => (bool) $user?->can('aset.kelola'),
            'bank_accounts' => Account::usable()->where('is_bank', true)->get()->map(fn (Account $a) => ['value' => (string) $a->id, 'label' => $a->label()])->all(),
            'urls' => [
                'index' => route('admin.accounting.fixed-assets.index'), 'edit' => route('admin.accounting.fixed-assets.edit', $asset), 'dispose' => route('admin.accounting.fixed-assets.dispose', $asset),
                'destroy' => route('admin.accounting.fixed-assets.destroy', $asset),
            ],
            'deletable' => $asset->isActive() && $asset->depreciations->isEmpty(),
        ]);
    }

    public function edit(FixedAsset $fixedAsset): Response
    {
        $fixedAsset->isActive() || throw new DomainException('Aset yang sudah dilepas tidak bisa diubah.');

        return $this->form($fixedAsset);
    }

    public function update(FixedAssetRequest $request, FixedAsset $fixedAsset): RedirectResponse
    {
        $fixedAsset->isActive() || throw new DomainException('Aset yang sudah dilepas tidak bisa diubah.');
        $data = $this->normalized($request->validated());
        unset($data['acquisition_account_id']); // hanya saat aset dibuat
        $locked = $fixedAsset->hasDepreciation();
        $locked && $data = array_diff_key($data, array_flip(self::LOCKED));
        $fixedAsset->update($data);
        $locked || $fixedAsset->update(['accumulated_depreciation' => $fixedAsset->accumulated_opening]);

        return redirect()->route('admin.accounting.fixed-assets.show', $fixedAsset)->with('success', 'Aset disimpan.');
    }

    public function destroy(FixedAsset $fixedAsset): RedirectResponse
    {
        ($fixedAsset->isActive() && ! $fixedAsset->hasDepreciation()) || throw new DomainException('Aset yang sudah disusutkan atau dilepas tidak bisa dihapus.');
        DB::transaction(function () use ($fixedAsset) {
            // Jurnal perolehan dibalik (bukan dihapus), lalu asetnya dihapus.
            $fixedAsset->acquisition_journal_id && Journal::findOrFail($fixedAsset->acquisition_journal_id)->reverse("aset {$fixedAsset->code} dihapus", "fixed-asset:{$fixedAsset->id}:delete");
            $fixedAsset->delete();
        });

        return redirect()->route('admin.accounting.fixed-assets.index')->with('success', 'Aset dihapus.');
    }

    public function dispose(FixedAssetDisposeRequest $request, FixedAsset $fixedAsset): RedirectResponse
    {
        $data = $request->validated();
        $fixedAsset->dispose(CarbonImmutable::parse($data['disposed_on']), (float) $data['proceeds'], isset($data['account_id']) ? Account::query()->whereKey($data['account_id'])->first() : null, $request->user());

        return back()->with('success', 'Aset dilepas dan jurnalnya dicatat.');
    }

    /** Pratinjau penyusutan satu bulan, tombol jurnalkan, dan riwayat proses yang sudah dijalankan. */
    public function depreciation(Request $request): Response
    {
        $month = $this->month($request->query('month'));
        $plan = Depreciation::plan($month);
        $runs = FixedAssetDepreciation::query()->selectRaw('journal_id, period, COUNT(*) as assets, SUM(amount) as total')->groupBy('journal_id', 'period')->orderByDesc('period')->orderByDesc('journal_id')->limit(24)->get();
        $numbers = Journal::query()->whereIn('id', $runs->pluck('journal_id'))->pluck('number', 'id');
        $manage = (bool) $request->user()?->can('aset.kelola');

        return Inertia::render('admin/accounting/fixed-assets/depreciation', [
            'month' => $month->format('Y-m'),
            'plan' => $plan->map(fn (array $r) => ['id' => $r['asset']->id, 'code' => $r['asset']->code, 'name' => $r['asset']->name, 'amount' => $r['amount'], 'url' => route('admin.accounting.fixed-assets.show', $r['asset'])])->all(),
            'total' => round($plan->sum('amount'), 2),
            'runs' => $runs->map(fn ($r) => [
                'journal_id' => $r->journal_id, 'period' => CarbonImmutable::parse($r->period)->format('Y-m'), 'assets' => (int) $r->getAttribute('assets'), 'total' => (float) $r->getAttribute('total'),
                'journal' => $numbers[$r->journal_id] ?? '-', 'journal_url' => route('admin.accounting.journals.show', $r->journal_id),
                'undo_url' => $manage ? route('admin.accounting.fixed-assets.depreciation.undo', $r->journal_id) : null,
            ])->all(),
            'can_manage' => $manage,
            'urls' => ['index' => route('admin.accounting.fixed-assets.index'), 'run' => route('admin.accounting.fixed-assets.depreciation.run'), 'self' => route('admin.accounting.fixed-assets.depreciation')],
        ]);
    }

    public function run(Request $request): RedirectResponse
    {
        $month = $this->month($request->input('month'));
        $journal = Depreciation::run($month, $request->user());

        return redirect()->route('admin.accounting.fixed-assets.depreciation', ['month' => $month->format('Y-m')])->with('success', "Penyusutan dijurnalkan ({$journal->number}).");
    }

    public function undo(Request $request, Journal $journal): RedirectResponse
    {
        Depreciation::undo($journal, $request->user());

        return back()->with('success', 'Penyusutan dibatalkan; jurnal pembalik dicatat.');
    }

    private function form(?FixedAsset $asset): Response
    {
        $accounts = fn (string $type) => Account::usable()->where('type', $type)->get()->map(fn (Account $a) => ['value' => (string) $a->id, 'label' => $a->label()])->all();

        return Inertia::render('admin/accounting/fixed-assets/form', [
            'asset' => $asset ? [
                'name' => $asset->name, 'category' => $asset->category, 'serial_number' => $asset->serial_number ?? '', 'location' => $asset->location ?? '', 'notes' => $asset->notes ?? '',
                'acquired_on' => $asset->acquired_on->toDateString(), 'depreciation_start' => $asset->depreciation_start->toDateString(),
                'cost' => $asset->cost, 'residual_value' => $asset->residual_value, 'useful_life_months' => $asset->useful_life_months,
                'accumulated_opening' => $asset->accumulated_opening, 'asset_account_id' => (string) ($asset->asset_account_id ?? ''),
                'accumulated_account_id' => (string) ($asset->accumulated_account_id ?? ''), 'expense_account_id' => (string) ($asset->expense_account_id ?? ''), 'acquisition_account_id' => '',
            ] : [
                'name' => '', 'category' => 'equipment', 'serial_number' => '', 'location' => '', 'notes' => '', 'acquired_on' => Biz::today()->toDateString(),
                'depreciation_start' => Biz::today()->addMonthNoOverflow()->startOfMonth()->toDateString(), 'cost' => '', 'residual_value' => 0,
                'useful_life_months' => FixedAsset::SUGGESTED_LIFE['equipment'], 'accumulated_opening' => 0, 'asset_account_id' => '', 'accumulated_account_id' => '', 'expense_account_id' => '', 'acquisition_account_id' => '',
            ],
            'code' => $asset?->code,
            'locked' => $asset !== null && $asset->hasDepreciation(),
            'options' => [
                'categories' => FixedAsset::CATEGORIES, 'life' => FixedAsset::SUGGESTED_LIFE, 'assets' => $accounts('asset'), 'expenses' => $accounts('expense'),
                'payments' => Account::usable()->where(fn ($q) => $q->where('is_bank', true)->orWhere('type', 'liability'))->get()->map(fn (Account $a) => ['value' => (string) $a->id, 'label' => $a->label()])->all(),
            ],
            'urls' => ['index' => route('admin.accounting.fixed-assets.index'), 'save' => $asset ? route('admin.accounting.fixed-assets.update', $asset) : route('admin.accounting.fixed-assets.store')],
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalized(array $data): array
    {
        $data['depreciation_start'] = CarbonImmutable::parse($data['depreciation_start'])->startOfMonth()->toDateString();

        return $data;
    }

    private function month(mixed $value): CarbonImmutable
    {
        $parsed = is_string($value) && preg_match('/^\d{4}-\d{2}$/', $value) ? CarbonImmutable::createFromFormat('!Y-m', $value) : null;

        return CarbonImmutable::parse(($parsed ?: Biz::today())->toDateString())->startOfMonth();
    }
}
