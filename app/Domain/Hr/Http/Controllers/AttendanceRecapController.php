<?php

namespace App\Domain\Hr\Http\Controllers;

use App\Domain\Hr\Models\Department;
use App\Domain\Hr\Support\Recap;
use App\Http\Controllers\Controller;
use App\Support\Biz;
use App\Support\ReportDownload;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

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

    public function export(Request $request): HttpResponse
    {
        [$month, $department] = $this->filters($request);
        $keys = array_keys(Recap::COLUMNS);
        $lines = array_map(fn (array $row) => ['cells' => [$row['employee']->employee_no, $row['employee']->full_name, $row['employee']->department?->name, ...array_map(fn ($k) => $row[$k], $keys)]], $this->rows($request, $month, $department));
        $hours = ['work_hours', 'overtime_hours', 'overtime_weighted'];

        return ReportDownload::send([
            'title' => 'Rekap Absensi Bulanan', 'meta' => ['Periode' => CarbonImmutable::parse("$month-01")->translatedFormat('F Y'), 'Departemen' => $department ? (string) Department::whereKey($department)->value('name') : 'Semua'], 'landscape' => true,
            'columns' => [['NIK', 'left', 12, 6], ['Nama', 'left', 28, 14], ['Departemen', 'left', 18, 9], ...array_map(fn ($k) => [Recap::COLUMNS[$k], 'right', 11, 5, in_array($k, $hours, true) ? 1 : 0], $keys)],
            'rows' => $lines, 'note' => 'Angka ini yang dipakai penggajian (potongan alfa, lembur).',
        ], ReportDownload::wants($request) ?? 'xlsx', "rekap-absensi-$month");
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
