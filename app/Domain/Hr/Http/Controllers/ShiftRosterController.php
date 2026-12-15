<?php

namespace App\Domain\Hr\Http\Controllers;

use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\ShiftAssignment;
use App\Domain\Hr\Models\WorkSchedule;
use App\Http\Controllers\Controller;
use App\Support\Bell;
use App\Support\Biz;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Jadwal shift mingguan: SDM memilih shift atau libur per karyawan per hari; kosong = ikut jadwal tetap karyawan. */
class ShiftRosterController extends Controller
{
    public function index(Request $request): Response
    {
        $week = $this->week($request->query('week'));
        $days = collect(range(0, 6))->map(fn (int $i) => $week->copy()->addDays($i));
        $employees = Employee::active()->where('attendance_mode', '!=', 'exempt')->with('department')->orderBy('full_name')
            ->when($request->query('department'), fn ($q, $d) => $q->where('department_id', $d))->get();
        $cells = ShiftAssignment::whereIn('employee_id', $employees->pluck('id'))->whereBetween('date', [$week->toDateString(), $week->copy()->addDays(6)->toDateString()])->get()
            ->groupBy('employee_id')->map(fn ($rows) => $rows->mapWithKeys(fn (ShiftAssignment $s) => [$s->date->toDateString() => $s->isOff() ? 'off' : (string) $s->work_schedule_id]));

        return Inertia::render('admin/hr/shift-roster/index', [
            'week' => $week->toDateString(),
            'range' => $week->translatedFormat('j M').' – '.$week->copy()->addDays(6)->translatedFormat('j M Y'),
            'days' => $days->map(fn (Carbon $d) => ['date' => $d->toDateString(), 'label' => $d->translatedFormat('D j')])->all(),
            'employees' => $employees->map(fn (Employee $e) => [
                'id' => $e->id, 'name' => $e->full_name, 'department' => $e->department?->name, 'default' => $e->schedule?->name,
                'cells' => (object) ($cells[$e->id] ?? []),
            ])->all(),
            'schedules' => WorkSchedule::orderBy('name')->get()->map(fn (WorkSchedule $s) => ['value' => (string) $s->id, 'label' => $s->name.' ('.substr($s->start_time, 0, 5).'–'.substr($s->end_time, 0, 5).')'])->all(),
            'urls' => [
                'save' => route('admin.hr.shift-roster.update'),
                'prev' => route('admin.hr.shift-roster.index', ['week' => $week->copy()->subWeek()->toDateString()]),
                'next' => route('admin.hr.shift-roster.index', ['week' => $week->copy()->addWeek()->toDateString()]),
                'this' => route('admin.hr.shift-roster.index'),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'week' => ['required', 'date_format:Y-m-d'],
            'cells' => ['present', 'array'],
            'cells.*' => ['array'],
            'cells.*.*' => ['nullable', 'string', 'max:10'],
        ]);
        $week = $this->week($data['week']);
        $last = $week->copy()->addDays(6);
        $schedules = WorkSchedule::pluck('id')->map(fn ($id) => (string) $id)->all();
        $changed = [];

        DB::transaction(function () use ($data, $week, $last, $schedules, &$changed) {
            foreach ($data['cells'] as $employeeId => $row) {
                $employee = Employee::active()->find((int) $employeeId);
                if (! $employee) {
                    continue;
                }
                foreach ($row as $date => $value) {
                    $day = Carbon::createFromFormat('!Y-m-d', (string) $date);
                    if (! $day || $day->lt($week) || $day->gt($last)) {
                        continue;
                    }
                    $value = (string) $value;
                    ($value === '' || $value === 'off' || in_array($value, $schedules, true)) || abort(422, 'Shift tidak dikenal.');
                    $existing = ShiftAssignment::where('employee_id', $employee->id)->whereDate('date', $day)->first();
                    $before = $existing ? ($existing->isOff() ? 'off' : (string) $existing->work_schedule_id) : '';
                    if ($before === $value) {
                        continue;
                    }
                    $value === ''
                        ? $existing?->delete()
                        : ShiftAssignment::updateOrCreate(['employee_id' => $employee->id, 'date' => $day->toDateString()], ['work_schedule_id' => $value === 'off' ? null : (int) $value]);
                    $changed[$employee->id] = $employee;
                }
            }
        });

        $range = $week->translatedFormat('j M').' – '.$last->translatedFormat('j M');
        foreach ($changed as $employee) {
            Bell::send($employee->user, 'Jadwal kerja diperbarui', "Jadwal shift Anda untuk $range berubah. Cek jadwal terbaru.", route('admin.mobile.jadwal'), 'Lihat jadwal', route('admin.mobile.jadwal', absolute: false));
        }

        return back()->with('success', count($changed) ? count($changed).' karyawan diberi tahu jadwalnya berubah.' : 'Tidak ada perubahan.');
    }

    /** Senin pada pekan tanggal itu (hari ini bila kosong atau tidak valid). */
    private function week(mixed $date): Carbon
    {
        $parsed = is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? Carbon::parse($date) : Carbon::instance(Biz::today());

        return $parsed->copy()->startOfWeek(Carbon::MONDAY)->startOfDay();
    }
}
