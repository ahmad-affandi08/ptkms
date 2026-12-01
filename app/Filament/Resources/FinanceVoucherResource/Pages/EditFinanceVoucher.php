<?php

namespace App\Filament\Resources\FinanceVoucherResource\Pages;

use App\Filament\Resources\FinanceVoucherResource;
use Filament\Resources\Pages\EditRecord;

class EditFinanceVoucher extends EditRecord
{
    protected static string $resource = FinanceVoucherResource::class;

    protected function getHeaderActions(): array
    {
        return [FinanceVoucherResource::submitAction()];
    }
}
