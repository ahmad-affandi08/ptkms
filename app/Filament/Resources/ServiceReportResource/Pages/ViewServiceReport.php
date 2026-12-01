<?php

namespace App\Filament\Resources\ServiceReportResource\Pages;

use App\Filament\Resources\ServiceReportResource;
use Filament\Resources\Pages\ViewRecord;

/** Tampilan baca-saja; dipakai untuk laporan Selesai yang terkunci. */
class ViewServiceReport extends ViewRecord
{
    protected static string $resource = ServiceReportResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ServiceReportResource::pdfAction(),
            ServiceReportResource::pdfAction(download: true),
            ServiceReportResource::shareActions(),
            ServiceReportResource::reopenAction(),
        ];
    }
}
