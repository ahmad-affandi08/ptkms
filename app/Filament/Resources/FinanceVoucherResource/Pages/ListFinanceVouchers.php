<?php

namespace App\Filament\Resources\FinanceVoucherResource\Pages;

use App\Filament\Resources\FinanceVoucherResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListFinanceVouchers extends ListRecords
{
    protected static string $resource = FinanceVoucherResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
