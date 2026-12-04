<?php

namespace App\Filament\Widgets;

use App\Domain\FieldService\Models\ServiceReport;
use App\Filament\Resources\ServiceReportResource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class LatestReports extends TableWidget
{
    // Tanpa lazy: widget ikut dirender di permintaan halaman. Lazy = satu permintaan + boot framework per widget di server 1 core.
    protected static ?bool $isLazyLoaded = false;

    protected static ?int $sort = -1;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->canManageService() ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Laporan terbaru')
            ->query(ServiceReportResource::getEloquentQuery()->latest('updated_at')->limit(8))
            ->paginated(false)
            ->columns([
                TextColumn::make('dispatch_no')->label('No. dispatch'),
                TextColumn::make('customer_name')->label('Pelanggan')->description(fn (ServiceReport $r) => $r->device_name),
                TextColumn::make('technician.name')->label('Teknisi')->placeholder('Belum ditugaskan'),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => ServiceReport::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => ['open' => 'danger', 'progress' => 'warning', 'done' => 'success'][$state] ?? 'gray'),
                TextColumn::make('updated_at')->label('Diperbarui')->since(),
            ])
            ->recordUrl(fn (ServiceReport $r) => ServiceReportResource::getUrl($r->status === 'done' ? 'view' : 'edit', ['record' => $r]));
    }
}
