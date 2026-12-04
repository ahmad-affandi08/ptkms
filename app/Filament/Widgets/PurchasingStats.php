<?php

namespace App\Filament\Widgets;

use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Filament\Pages\PayablesAging;
use App\Filament\Resources\PurchaseOrderResource;
use App\Filament\Resources\SupplierBillResource;
use App\Filament\Resources\SupplierPaymentResource;
use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class PurchasingStats extends StatsOverviewWidget
{
    // Tanpa lazy: lihat FinanceStats.
    protected static ?bool $isLazyLoaded = false;

    protected ?string $heading = 'Pembelian dan utang';

    public static function canView(): bool
    {
        return auth()->user()?->canAny(['pembelian.kelola', 'pembelian.setujui', 'hutang.kelola', 'hutang.setujui']) ?? false;
    }

    /** @return array<int, Stat> */
    protected function getStats(): array
    {
        $user = auth()->user();
        $stats = [];

        $approvals = PurchaseOrder::where('status', 'pending_approval')->get()->filter(fn (PurchaseOrder $o) => $o->canDecideBy($user))->count();
        $approvals > 0 && $stats[] = Stat::make('Pesanan pembelian menunggu persetujuan Anda', $approvals)->color('warning')->url(PurchaseOrderResource::getUrl());

        if ($user->canAny(['pembelian.kelola', 'pembelian.setujui'])) {
            $waiting = PurchaseOrder::whereIn('status', ['approved', 'partial']);
            $late = (clone $waiting)->whereDate('expected_date', '<', today())->count();
            $stats[] = Stat::make('Barang pesanan belum datang', (clone $waiting)->count())->description($late ? "$late lewat tanggal perkiraan" : null)->color($late ? 'danger' : 'info')->url(PurchaseOrderResource::getUrl());
        }

        if ($user->canAny(['hutang.kelola', 'hutang.setujui'])) {
            $due = SupplierBill::whereIn('status', ['open', 'hold'])->whereColumn('paid_total', '<', 'total');
            $sum = fn ($q) => Money::rp((float) $q->selectRaw('COALESCE(SUM(total - paid_total), 0) as due')->value('due'));
            $overdue = (clone $due)->whereDate('due_date', '<', today());
            $stats[] = Stat::make('Utang usaha', $sum(clone $due))->description((clone $due)->count().' tagihan')->url(PayablesAging::getUrl());
            $stats[] = Stat::make('Utang lewat jatuh tempo', $sum(clone $overdue))->description($overdue->count().' tagihan')->color($overdue->count() ? 'danger' : 'gray')->url(SupplierBillResource::getUrl());

            $held = SupplierBill::where('status', 'hold')->count();
            $held > 0 && $stats[] = Stat::make('Tagihan ditahan', $held)->description('Selisih harga dari pesanan')->color('warning')->url(SupplierBillResource::getUrl());
            $pay = SupplierPayment::where('status', 'pending')->get()->filter(fn (SupplierPayment $p) => $p->canDecideBy($user))->count();
            $pay > 0 && $stats[] = Stat::make('Pembayaran menunggu persetujuan Anda', $pay)->color('warning')->url(SupplierPaymentResource::getUrl());
        }

        return $stats;
    }
}
