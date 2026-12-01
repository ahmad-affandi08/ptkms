<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\FinanceVoucherResource;
use Filament\Widgets\ChartWidget;

class MonthlyVouchers extends ChartWidget
{
    // Tanpa lazy: widget ikut dirender di permintaan halaman. Lazy = satu permintaan + boot framework per widget di server 1 core.
    protected static ?bool $isLazyLoaded = false;

    protected ?string $heading = 'Pengajuan voucher per bulan';

    public static function canView(): bool
    {
        return auth()->user()?->canViewFinance() ?? false;
    }

    protected function getType(): string
    {
        return 'bar';
    }

    /** @return array<string, mixed> */
    protected function getOptions(): array
    {
        // Jumlah voucher bilangan bulat; tanpa ini sumbu menampilkan 0.2, 0.4, ...
        return ['scales' => ['y' => ['ticks' => ['precision' => 0]]]];
    }

    /** @return array<string, mixed> */
    protected function getData(): array
    {
        $months = collect(range(5, 0))->map(fn ($i) => now()->subMonths($i)->startOfMonth());
        $counts = FinanceVoucherResource::getEloquentQuery()->where('created_at', '>=', $months->first())->pluck('created_at')
            ->countBy(fn ($date) => $date->format('Y-m'));

        return [
            'datasets' => [['label' => 'Voucher', 'data' => $months->map(fn ($m) => $counts[$m->format('Y-m')] ?? 0)->all()]],
            'labels' => $months->map(fn ($m) => $m->format('M Y'))->all(),
        ];
    }
}
