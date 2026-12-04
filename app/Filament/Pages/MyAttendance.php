<?php

namespace App\Filament\Pages;

use App\Domain\Hr\Models\Attendance;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Support\Clock;
use App\Domain\Hr\Support\HrSettings;
use App\Models\User;
use BackedEnum;
use DomainException;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use UnitEnum;

/** Halaman absen untuk HP: tombol masuk/pulang, lokasi dari GPS, dan selfie dari kamera depan. */
class MyAttendance extends Page
{
    use WithFileUploads;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFingerPrint;

    protected static string|UnitEnum|null $navigationGroup = 'SDM';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Absensi Saya';

    protected static ?string $title = 'Absensi Saya';

    protected string $view = 'filament.pages.my-attendance';

    public ?TemporaryUploadedFile $photo = null;

    public ?string $note = null;

    public static function canAccess(): bool
    {
        $employee = auth()->user() instanceof User ? auth()->user()->employee : null;

        return $employee?->status === 'active' && $employee->attendance_mode !== 'exempt';
    }

    public function employee(): Employee
    {
        return auth()->user()->employee;
    }

    public function clockIn(?float $lat, ?float $lng, ?int $accuracy): void
    {
        $this->punch(fn () => Clock::in($this->employee(), $lat, $lng, $accuracy, $this->photo?->get() ?: null, $this->note), 'Absen masuk tercatat');
    }

    public function clockOut(?float $lat, ?float $lng, ?int $accuracy): void
    {
        $this->punch(fn () => Clock::out($this->employee(), $lat, $lng, $accuracy, $this->photo?->get() ?: null), 'Absen pulang tercatat');
    }

    private function punch(callable $action, string $done): void
    {
        try {
            /** @var Attendance $attendance */
            $attendance = $action();
        } catch (DomainException $e) {
            Notification::make()->danger()->title('Absen gagal')->body($e->getMessage())->persistent()->send();

            return;
        }

        $this->reset('photo', 'note');
        $late = $attendance->late_minutes ? " (terlambat {$attendance->late_minutes} menit)" : '';
        Notification::make()->success()->title($done.$late)->send();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $employee = $this->employee();

        return [
            'employee' => $employee,
            'today' => Clock::current($employee),
            'now' => now(Clock::timezone($employee)),
            'schedule' => $employee->workSchedule(),
            'recent' => Attendance::where('employee_id', $employee->id)->orderByDesc('date')->limit(14)->get(),
            'selfie' => (bool) HrSettings::get('require_selfie'),
        ];
    }
}
