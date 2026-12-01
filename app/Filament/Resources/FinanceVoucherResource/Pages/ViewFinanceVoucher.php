<?php

namespace App\Filament\Resources\FinanceVoucherResource\Pages;

use App\Filament\Resources\FinanceVoucherResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewFinanceVoucher extends ViewRecord
{
    protected static string $resource = FinanceVoucherResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            FinanceVoucherResource::submitAction(),
            FinanceVoucherResource::approveAction(),
            FinanceVoucherResource::rejectAction(),
            FinanceVoucherResource::signAction(),
        ];
    }
}
