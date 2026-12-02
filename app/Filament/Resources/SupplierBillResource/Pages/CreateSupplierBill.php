<?php

namespace App\Filament\Resources\SupplierBillResource\Pages;

use App\Filament\Resources\SupplierBillResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSupplierBill extends CreateRecord
{
    protected static string $resource = SupplierBillResource::class;

    protected function getRedirectUrl(): string
    {
        return SupplierBillResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
