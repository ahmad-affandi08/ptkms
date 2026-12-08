<?php

namespace App\Domain\Purchasing\Support;

use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Models\User;
use App\Support\Aging;
use App\Support\Biz;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;

/** Isi dasbor Pembelian dan Utang Usaha bagi satu pengguna (kontrak: docs/ARCHITECTURE.md bagian 4.9). */
final class Dashboard
{
    /** @return array{kpis?: list<array<string, mixed>>, tasks?: list<array<string, mixed>>, charts?: list<array<string, mixed>>, tables?: list<array<string, mixed>>} */
    public static function for(User $user): array
    {
        $out = ['tasks' => []];
        $orders = fn () => PurchaseOrder::visibleTo($user);
        $notMine = fn (Builder $q, string $column) => $q->where(fn ($w) => $w->whereNull($column)->orWhere($column, '!=', $user->id));
        $task = fn (string $label, int $count, string $url, string $tone = 'warn') => $count > 0 ? [['label' => $label, 'count' => $count, 'url' => $url, 'tone' => $tone]] : [];

        // Persetujuan: sama dengan PurchaseOrder::canDecideBy dan SupplierPayment::canDecideBy (pembuat tidak boleh menyetujui sendiri).
        $user->can('pembelian.setujui') && $out['tasks'] = [...$out['tasks'], ...$task(
            'Pesanan pembelian menunggu persetujuan Anda',
            $notMine($orders()->where('status', 'pending_approval'), 'created_by')->count(),
            route('admin.purchasing.purchase-orders.index', ['filters' => ['status' => 'pending_approval']]),
        )];

        $user->canAny(['pembelian.kelola', 'pembelian.setujui']) && $out['tasks'] = [...$out['tasks'], ...$task(
            'Pesanan lewat tanggal harapan, barang belum datang',
            $orders()->whereIn('status', ['approved', 'partial'])->whereDate('expected_date', '<', Biz::today())->count(),
            route('admin.purchasing.purchase-orders.index'),
        )];

        if ($user->canAny(['hutang.kelola', 'hutang.setujui'])) {
            // shortcut: semua tagihan belum lunas dimuat sekali untuk KPI, grafik, tabel, dan tugas; ubah ke agregat SQL bila ribuan tagihan terbuka.
            $bills = SupplierBill::whereIn('status', ['open', 'hold'])->whereColumn('paid_total', '<', 'total')->with('supplier:id,name')
                ->get(['id', 'number', 'supplier_id', 'due_date', 'total', 'paid_total', 'status', 'currency', 'exchange_rate']);
            $overdue = $bills->filter(fn (SupplierBill $b) => $b->due_date->lt(Biz::today()));
            $aging = Aging::viewData(Aging::rows($bills, fn (SupplierBill $b) => [$b->supplier_id, $b->supplier->name]));
            $agingUrl = route('admin.purchasing.payables-aging');

            $out['tasks'] = [
                ...$out['tasks'],
                ...$task('Tagihan pemasok ditahan (selisih harga)', $bills->where('status', 'hold')->count(), route('admin.purchasing.supplier-bills.index', ['filters' => ['scope' => 'hold']])),
                ...$task(
                    'Pembayaran pemasok menunggu persetujuan Anda',
                    $user->can('hutang.setujui') ? $notMine(SupplierPayment::where('status', 'pending'), 'created_by')->count() : 0,
                    route('admin.purchasing.supplier-payments.index', ['filters' => ['status' => 'pending']]),
                ),
                ...$task('Tagihan pemasok lewat jatuh tempo', $overdue->where('status', 'open')->count(), route('admin.purchasing.supplier-bills.index', ['filters' => ['scope' => 'overdue']]), 'bad'),
            ];

            $out['kpis'] = [array_filter([
                'label' => 'Utang usaha', 'value' => Money::rp($aging['grand']), 'priority' => 4, 'url' => $agingUrl,
                'hint' => $bills->count().' tagihan, '.$overdue->count().' lewat jatuh tempo', 'tone' => $overdue->isNotEmpty() ? 'bad' : null,
            ], fn ($v) => $v !== null)];

            $out['charts'] = [[
                'key' => 'umur-utang', 'title' => 'Umur utang usaha', 'type' => 'stacked', 'x' => 'kelompok',
                'series' => [['name' => 'utang', 'label' => 'Utang', 'color' => 'orange']],
                'data' => array_map(fn (string $key, string $label) => ['kelompok' => $label, 'utang' => round((float) $aging['totals'][$key], 2)], array_keys(Aging::BUCKETS), Aging::BUCKETS),
                'money' => true, 'url' => $agingUrl,
            ]];

            $rows = $bills->sortBy('due_date')->take(5)->map(fn (SupplierBill $b) => [
                'number' => $b->number, 'supplier' => $b->supplier->name, 'due_date' => $b->due_date->format('d/m/Y'), 'outstanding' => $b->outstandingBase(),
                'url' => route('admin.purchasing.supplier-bills.show', $b),
            ])->values()->all();
            $rows && $out['tables'] = [[
                'title' => 'Tagihan jatuh tempo terdekat dan terlewat', 'url' => route('admin.purchasing.supplier-bills.index'),
                'columns' => [['key' => 'number', 'label' => 'Nomor'], ['key' => 'supplier', 'label' => 'Pemasok'], ['key' => 'due_date', 'label' => 'Jatuh tempo'], ['key' => 'outstanding', 'label' => 'Sisa', 'align' => 'right', 'money' => true]],
                'rows' => $rows,
            ]];
        }

        return array_filter($out);
    }
}
