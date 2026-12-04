<?php

namespace App\Filament\Pages;

use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\LeaveBalance;
use App\Domain\Hr\Support\LeaveLedger;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class LeaveBalances extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static string|UnitEnum|null $navigationGroup = 'SDM';

    protected static ?int $navigationSort = 7;

    protected static ?string $navigationLabel = 'Saldo Cuti';

    protected static ?string $title = 'Saldo Cuti Tahunan';

    protected string $view = 'filament.pages.leave-balances';

    public ?int $employeeId = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->employee || $user->can('cuti.kelola'));
    }

    public function mount(): void
    {
        $this->employeeId = auth()->user()->employee?->id;
    }

    public function isHr(): bool
    {
        return auth()->user()->can('cuti.kelola');
    }

    /** @return array<int, string> */
    public function employees(): array
    {
        return Employee::active()->orderBy('full_name')->pluck('full_name', 'id')->all();
    }

    public function employee(): ?Employee
    {
        $own = auth()->user()->employee;

        return $this->isHr() && $this->employeeId ? Employee::find($this->employeeId) : $own;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $employee = $this->employee();
        $type = LeaveLedger::annualType();
        $employee && LeaveLedger::ensureGranted($employee);

        return [
            'employee' => $employee,
            'type' => $type,
            'balance' => $employee && $type ? LeaveLedger::balance($employee, $type) : null,
            'available' => $employee && $type ? LeaveLedger::available($employee, $type) : null,
            'entries' => $employee && $type ? LeaveBalance::where('employee_id', $employee->id)->where('leave_type_id', $type->id)->orderByDesc('effective_date')->orderByDesc('id')->get() : collect(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('adjust')->label('Sesuaikan saldo')->icon('heroicon-o-adjustments-horizontal')->color('gray')
                ->visible(fn () => $this->isHr() && $this->employee())
                ->modalDescription('Menambah (angka positif) atau mengurangi (negatif) saldo, mis. cuti bersama yang memotong cuti atau saldo awal karyawan lama. Tercatat di log audit.')
                ->schema([
                    TextInput::make('days')->label('Hari (+/-)')->numeric()->required()->step(0.5),
                    DatePicker::make('effective_date')->label('Berlaku sejak')->default(now())->required(),
                    DatePicker::make('expires_on')->label('Hangus pada (opsional)')->visible(fn ($get) => (float) $get('days') > 0),
                    TextInput::make('note')->label('Alasan')->required()->maxLength(200),
                ])
                ->action(function (array $data) {
                    LeaveBalance::create([
                        'employee_id' => $this->employee()->id, 'leave_type_id' => LeaveLedger::annualType()->id, 'kind' => 'adjustment',
                        'days' => $data['days'], 'effective_date' => $data['effective_date'], 'expires_on' => $data['expires_on'] ?? null, 'note' => $data['note'],
                    ]);
                    Notification::make()->success()->title('Saldo disesuaikan')->send();
                }),
        ];
    }
}
