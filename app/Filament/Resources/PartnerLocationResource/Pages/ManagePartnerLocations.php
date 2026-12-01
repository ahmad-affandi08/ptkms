<?php

namespace App\Filament\Resources\PartnerLocationResource\Pages;

use App\Filament\Resources\PartnerLocationResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePartnerLocations extends ManageRecords
{
    protected static string $resource = PartnerLocationResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
