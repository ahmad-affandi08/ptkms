<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\FinanceVoucherResource;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class FinanceStats extends StatsOverviewWidget
{
    // Tanpa lazy: widget ikut dirender di permintaan halaman. Lazy = satu permintaan + boot framework per widget di server 1 core.
    protected static ?bool $isLazyLoaded = false;

    public static function canView(): bool
    {
        return auth()->user()?->canViewFinance() ?? false;
    }

    /** @return array<int, Stat> */
    protected function getStats(): array
    {
        $vouchers = fn () => FinanceVoucherResource::getEloquentQuery();
        $signed = $vouchers()->where('status', 'signed');

        return [
            Stat::make('Total pengeluaran', 'Rp '.number_format((float) $signed->sum('total_amount'), 0, ',', '.'))->description('Voucher selesai'),
            Stat::make('Total pengajuan', $vouchers()->count())->description('Semua voucher'),
            Stat::make('Pending', $vouchers()->whereNotIn('status', ['signed', 'rejected'])->count())->description('Belum selesai')->color('warning'),
            Stat::make('Selesai', (clone $signed)->count())->description('Sudah ditandatangani')->color('success'),
            Stat::make('Ditolak', $vouchers()->where('status', 'rejected')->count())->color('danger'),
        ];
    }
}
