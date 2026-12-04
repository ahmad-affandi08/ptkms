<?php

namespace App\Filament\Widgets;

use App\Domain\Sales\Models\Invoice;
use App\Domain\Sales\Models\Opportunity;
use App\Domain\Sales\Models\Quotation;
use App\Domain\Sales\Models\SalesOrder;
use App\Filament\Pages\ReceivablesAging;
use App\Filament\Resources\CrmActivityResource;
use App\Filament\Resources\OpportunityResource;
use App\Filament\Resources\QuotationResource;
use App\Filament\Resources\SalesOrderResource;
use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class SalesStats extends StatsOverviewWidget
{
    // Tanpa lazy: lihat FinanceStats.
    protected static ?bool $isLazyLoaded = false;

    protected ?string $heading = 'Penjualan';

    public static function canView(): bool
    {
        return auth()->user()?->canAny(['penjualan.kelola', 'penjualan.lihat-semua', 'penjualan.lihat-tim', 'penjualan.setujui-diskon', 'pengiriman.kelola', 'faktur.kelola']) ?? false;
    }

    /** @return array<int, Stat> */
    protected function getStats(): array
    {
        $user = auth()->user();
        $stats = [];

        if ($user->canAny(['penjualan.kelola', 'penjualan.lihat-semua', 'penjualan.lihat-tim'])) {
            $ids = $user->ownerIdsFor('penjualan.lihat-semua');
            $open = Opportunity::whereNotIn('stage', ['won', 'lost'])->when($ids !== null, fn ($q) => $q->whereIn('owner_id', $ids));
            $stats[] = Stat::make('Pipeline berjalan', Money::rp((float) (clone $open)->sum('amount')))->description((clone $open)->count().' prospek')->url(OpportunityResource::getUrl());

            $followUps = CrmActivityResource::getEloquentQuery()->where('follow_up_done', false)->whereDate('next_follow_up', '<=', today())->count();
            $followUps > 0 && $stats[] = Stat::make('Tindak lanjut jatuh tempo', $followUps)->color('warning')->url(CrmActivityResource::getUrl());
        }

        $approvals = Quotation::where('status', 'pending_approval')->get()->filter(fn (Quotation $q) => $q->canDecideBy($user))->count();
        $approvals > 0 && $stats[] = Stat::make('Penawaran menunggu persetujuan Anda', $approvals)->color('warning')->url(QuotationResource::getUrl());

        if ($user->can('pengiriman.kelola')) {
            $ready = SalesOrder::whereIn('status', ['confirmed', 'partial'])->count();
            $stats[] = Stat::make('Pesanan siap dikirim', $ready)->color($ready ? 'info' : 'gray')->url(SalesOrderResource::getUrl());
        }
        if ($user->canAny(['faktur.kelola', 'penjualan.lihat-semua'])) {
            $late = Invoice::open()->whereDate('due_date', '<', today());
            $stats[] = Stat::make('Piutang lewat jatuh tempo', Money::rp((float) (clone $late)->selectRaw('COALESCE(SUM(total - paid_total), 0) as due')->value('due')))
                ->description($late->count().' faktur')->color($late->count() ? 'danger' : 'gray')->url(ReceivablesAging::getUrl());
        }

        return $stats;
    }
}
