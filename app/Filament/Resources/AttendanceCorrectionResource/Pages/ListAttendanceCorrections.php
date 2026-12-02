<?php

namespace App\Filament\Resources\AttendanceCorrectionResource\Pages;

use App\Filament\Resources\AttendanceCorrectionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListAttendanceCorrections extends ListRecords
{
    protected static string $resource = AttendanceCorrectionResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Ajukan koreksi')];
    }
}
