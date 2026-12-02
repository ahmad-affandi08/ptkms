<?php

namespace App\Filament\Resources\SupplierPaymentResource\Pages;

use App\Filament\Resources\SupplierPaymentResource;
use App\Models\SupplierPayment;
use Filament\Resources\Pages\CreateRecord;

class CreateSupplierPayment extends CreateRecord
{
    protected static string $resource = SupplierPaymentResource::class;

    protected function afterCreate(): void
    {
        SupplierPayment::findOrFail((int) $this->getRecord()->getKey())->notifyApprovers();
    }

    protected function getRedirectUrl(): string
    {
        return SupplierPaymentResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
