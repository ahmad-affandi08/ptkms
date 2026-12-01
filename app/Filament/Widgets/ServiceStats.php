<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\ServiceReportResource;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class ServiceStats extends StatsOverviewWidget
{
    // Tanpa lazy: widget ikut dirender di permintaan halaman. Lazy = satu permintaan + boot framework per widget di server 1 core.
    protected static ?bool $isLazyLoaded = false;

    protected static ?int $sort = -2;

    public static function canView(): bool
    {
        return auth()->user()?->canManageService() ?? false;
    }

    /** @return array<int, Stat> */
    protected function getStats(): array
    {
        $reports = fn () => ServiceReportResource::getEloquentQuery();

        return [
            Stat::make('Belum dikerjakan', $reports()->where('status', 'open')->count())->description('Status Baru, belum ditugaskan')->color('danger'),
            Stat::make('Sedang dikerjakan', $reports()->where('status', 'progress')->count())->description('Sedang ditangani teknisi')->color('warning'),
            Stat::make('Selesai', $reports()->where('status', 'done')->count())
                ->description($reports()->where('status', 'done')->where('completed_at', '>=', now()->startOfWeek())->count().' selesai minggu ini')->color('success'),
        ];
    }
}
