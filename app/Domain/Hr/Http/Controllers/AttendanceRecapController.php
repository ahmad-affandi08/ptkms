<?php

namespace App\Domain\Hr\Http\Controllers;

use App\Domain\Hr\Models\Department;
use App\Domain\Hr\Support\Recap;
use App\Http\Controllers\Controller;
use App\Support\Biz;
use App\Support\Csv;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceRecapController extends Controller
{
    public function index(Request $request): Response
    {
        [$month, $department] = $this->filters($request);

        return Inertia::render('admin/hr/attendance-recap', [
            'month' => $month, 'department' => $department ? (string) $department : '',
            'months' => collect(range(0, 11))->mapWithKeys(fn ($i) => [Biz::today()->startOfMonth()->subMonths($i)->format('Y-m') => Biz::today()->startOfMonth()->subMonths($i)->translatedFormat('F Y')])->all(),
            'departments' => Department::orderBy('name')->pluck('name', 'id')->all(),
            'columns' => Recap::COLUMNS,
            'rows' => collect($this->rows($request, $month, $department))->map(fn (array $row) => [
                'id' => $row['employee']->id, 'name' => $row['employee']->full_name, 'department' => $row['employee']->department?->name,
                ...collect(array_keys(Recap::COLUMNS))->mapWithKeys(fn ($key) => [$key => $row[$key]])->all(),
            ])->all(),
            'urls' => ['index' => route('admin.hr.attendance-recap.index'), 'export' => route('admin.hr.attendance-recap.export', ['month' => $month, 'department' => $department ?: null])],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$month, $department] = $this->filters($request);
        $rows = $this->rows($request, $month, $department);

        return Csv::download("rekap-absensi-$month.csv", 'Rekap Absensi', CarbonImmutable::parse("$month-01")->translatedFormat('F Y'), ['NIK Karyawan', 'Nama', 'Departemen', ...array_values(Recap::COLUMNS)],
            array_map(fn (array $row) => [$row['employee']->employee_no, $row['employee']->full_name, $row['employee']->department?->name, ...array_map(fn ($key) => $row[$key], array_keys(Recap::COLUMNS))], $rows));
    }

    /** @return array{string, int|null} */
    private function filters(Request $request): array
    {
        $month = (string) $request->query('month', '');
        preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) || $month = Biz::today()->format('Y-m');

        return [$month, $request->integer('department') ?: null];
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(Request $request, string $month, ?int $department): array
    {
        return Recap::month(Carbon::parse($month.'-01'), $request->user()->employeeIdsFor('absensi.kelola', 'absensi.lihat-tim'), $department);
    }
}
