<?php

namespace App\Filament\Resources\StockReceiptResource\Pages;

use App\Filament\Resources\StockReceiptResource;
use App\Support\Sales\DocumentNumber;
use Filament\Resources\Pages\CreateRecord;

class CreateStockReceipt extends CreateRecord
{
    protected static string $resource = StockReceiptResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return [...$data, 'number' => DocumentNumber::next('GR'), 'created_by' => auth()->id()];
    }
}
