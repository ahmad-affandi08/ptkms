<?php

namespace App\Filament\Resources\OvertimeRequestResource\Pages;

use App\Filament\Resources\OvertimeRequestResource;
use App\Models\OvertimeRequest;
use DomainException;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class CreateOvertimeRequest extends CreateRecord
{
    protected static string $resource = OvertimeRequestResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return OvertimeRequest::file(auth()->user()->employee, Carbon::parse($data['date']), $data['start_time'], $data['end_time'], $data['reason']);
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['data.end_time' => $e->getMessage()]);
        }
    }

    protected function getRedirectUrl(): string
    {
        return OvertimeRequestResource::getUrl();
    }
}
