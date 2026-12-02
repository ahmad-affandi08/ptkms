<?php

namespace App\Filament\Resources\SupplierBillResource\Pages;

use App\Filament\Resources\SupplierBillResource;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditSupplierBill extends EditRecord
{
    protected static string $resource = SupplierBillResource::class;

    protected function getHeaderActions(): array
    {
        return [ViewAction::make(), ...array_filter(SupplierBillResource::actions(), fn ($a) => $a->getName() === 'post'), DeleteAction::make()];
    }

    protected function getRedirectUrl(): string
    {
        return SupplierBillResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
