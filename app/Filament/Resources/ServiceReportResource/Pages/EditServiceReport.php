<?php

namespace App\Filament\Resources\ServiceReportResource\Pages;

use App\Filament\Resources\ServiceReportResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditServiceReport extends EditRecord
{
    protected static string $resource = ServiceReportResource::class;

    protected function getHeaderActions(): array
    {
        return [ServiceReportResource::pdfAction(), ServiceReportResource::pdfAction(download: true), ServiceReportResource::shareActions(), ServiceReportResource::assignAction(), ServiceReportResource::progressAction(), DeleteAction::make()->visible(fn () => ServiceReportResource::canDelete($this->getRecord()))];
    }

    /** Kolom disabled tidak ikut dikirim; tanpa merge, simpan oleh teknisi akan menghapus isian admin di `details`. */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['details'] = array_merge($this->record->details ?? [], $data['details'] ?? []);

        return $data;
    }
}
