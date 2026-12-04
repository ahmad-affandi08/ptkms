<?php

namespace App\Filament\Pages;

use App\Domain\Hr\Models\Department;
use App\Domain\Hr\Support\Recap;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

class AttendanceRecap extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;

    protected static string|UnitEnum|null $navigationGroup = 'SDM';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Rekap Absensi';

    protected static ?string $title = 'Rekap Absensi Bulanan';

    protected string $view = 'filament.pages.attendance-recap';

    public string $month = '';

    public ?int $department = null;

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->canAny(['absensi.kelola', 'absensi.lihat-tim']);
    }

    public function mount(): void
    {
        $this->month = now()->format('Y-m');
    }

    /** @return array<string, string> */
    public function months(): array
    {
        return collect(range(0, 11))->mapWithKeys(fn ($i) => [now()->startOfMonth()->subMonths($i)->format('Y-m') => now()->startOfMonth()->subMonths($i)->translatedFormat('F Y')])->all();
    }

    /** @return array<int, string> */
    public function departments(): array
    {
        return Department::orderBy('name')->pluck('name', 'id')->all();
    }

    /** @return array<int, array<string, mixed>> */
    public function rows(): array
    {
        return Recap::month(Carbon::parse($this->month.'-01'), auth()->user()->employeeIdsFor('absensi.kelola', 'absensi.lihat-tim'), $this->department);
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('csv')->label('Unduh CSV')->icon('heroicon-o-arrow-down-tray')->action(fn () => $this->download())];
    }

    private function download(): StreamedResponse
    {
        $rows = $this->rows();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w') ?: throw new \RuntimeException('Tidak bisa membuka keluaran.');
            fwrite($out, "\xEF\xBB\xBF"); // BOM supaya Excel membaca UTF-8
            fputcsv($out, ['NIK Karyawan', 'Nama', 'Departemen', ...array_values(Recap::COLUMNS)]);
            foreach ($rows as $row) {
                fputcsv($out, [$row['employee']->employee_no, $row['employee']->full_name, $row['employee']->department?->name, ...array_map(fn ($key) => $row[$key], array_keys(Recap::COLUMNS))]);
            }
            fclose($out);
        }, "rekap-absensi-{$this->month}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
