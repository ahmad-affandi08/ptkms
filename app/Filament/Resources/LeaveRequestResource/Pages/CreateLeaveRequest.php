<?php

namespace App\Filament\Resources\LeaveRequestResource\Pages;

use App\Domain\Hr\Models\LeaveRequest;
use App\Domain\Hr\Models\LeaveType;
use App\Filament\Resources\LeaveRequestResource;
use DomainException;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class CreateLeaveRequest extends CreateRecord
{
    protected static string $resource = LeaveRequestResource::class;

    /** Aturan cuti (saldo, tumpang tindih, hak per peristiwa) diperiksa di model, supaya sama untuk semua jalur. */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            return LeaveRequest::file(
                auth()->user()->employee, LeaveType::whereKey($data['leave_type_id'])->firstOrFail(), Carbon::parse($data['start_date']), Carbon::parse($data['end_date']),
                $data['half_day'] ?? null, $data['reason'] ?? null, $data['contact_phone'] ?? null,
            );
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['data.start_date' => $e->getMessage()]);
        }
    }

    protected function getRedirectUrl(): string
    {
        return LeaveRequestResource::getUrl();
    }
}
