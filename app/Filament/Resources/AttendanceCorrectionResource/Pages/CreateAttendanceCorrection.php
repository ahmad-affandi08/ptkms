<?php

namespace App\Filament\Resources\AttendanceCorrectionResource\Pages;

use App\Domain\Hr\Models\AttendanceCorrection;
use App\Domain\Hr\Models\Employee;
use App\Filament\Resources\AttendanceCorrectionResource;
use App\Models\User;
use App\Support\Bell;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;

class CreateAttendanceCorrection extends CreateRecord
{
    protected static string $resource = AttendanceCorrectionResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['employee_id'] ??= auth()->user()->employee?->id;

        if (! $data['employee_id']) {
            Notification::make()->danger()->title('Akun Anda belum terhubung ke data karyawan')->send();
            $this->halt();
        }

        return $data;
    }

    protected function afterCreate(): void
    {
        $record = AttendanceCorrection::whereKey($this->getRecord()->getKey())->firstOrFail();
        $employee = Employee::with('manager.user')->findOrFail($record->employee_id);
        $text = "{$employee->full_name} - {$record->date->translatedFormat('d M Y')}: {$record->reason}";
        $url = AttendanceCorrectionResource::getUrl();

        Bell::send($employee->manager?->user, 'Pengajuan koreksi absen', $text, $url);
        User::permission('absensi.kelola')->where('is_active', true)->get()->each(fn (User $hr) => Bell::send($hr, 'Pengajuan koreksi absen', $text, $url));
    }

    protected function getRedirectUrl(): string
    {
        return AttendanceCorrectionResource::getUrl();
    }
}
