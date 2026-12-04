<?php

namespace App\Domain\Hr\Http\Controllers;

use App\Admin\Table;
use App\Domain\Hr\Http\Requests\WorkScheduleRequest;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\WorkSchedule;
use App\Http\Controllers\Controller;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WorkScheduleController extends Controller
{
    public function index(Request $request): Response
    {
        $used = Employee::whereNotNull('work_schedule_id')->pluck('work_schedule_id')->unique()->all();

        return Inertia::render('admin/hr/work-schedules/index', [
            'table' => Table::make(WorkSchedule::query(), $request)
                ->search(['name'])->sortable(['name'])->defaultSort('name')
                ->map(fn (WorkSchedule $s) => [
                    'id' => $s->id, 'name' => $s->name, 'work_days' => array_map('intval', $s->work_days ?? []),
                    'days_label' => collect($s->work_days ?? [])->map(fn ($d) => substr(WorkSchedule::DAYS[(int) $d] ?? '', 0, 3))->implode(', '),
                    'start_time' => substr($s->start_time, 0, 5), 'end_time' => substr($s->end_time, 0, 5),
                    'break_minutes' => $s->break_minutes, 'late_tolerance_minutes' => $s->late_tolerance_minutes, 'is_default' => $s->is_default,
                    'weekly_hours' => round(count($s->work_days ?? []) * $s->dailyMinutes() / 60, 1),
                    'update_url' => route('admin.hr.work-schedules.update', $s),
                    'destroy_url' => in_array($s->id, $used, true) ? null : route('admin.hr.work-schedules.destroy', $s),
                ]),
            'options' => ['days' => WorkSchedule::DAYS],
            'urls' => ['store' => route('admin.hr.work-schedules.store')],
        ]);
    }

    public function store(WorkScheduleRequest $request): RedirectResponse
    {
        WorkSchedule::create($request->scheduleData());

        return back()->with('success', 'Jadwal kerja ditambahkan.');
    }

    public function update(WorkScheduleRequest $request, WorkSchedule $workSchedule): RedirectResponse
    {
        $workSchedule->update($request->scheduleData());

        return back()->with('success', 'Jadwal kerja disimpan.');
    }

    public function destroy(WorkSchedule $workSchedule): RedirectResponse
    {
        Employee::where('work_schedule_id', $workSchedule->id)->exists() && throw new DomainException('Jadwal masih dipakai karyawan.');
        $workSchedule->delete();

        return back()->with('success', 'Jadwal kerja dihapus.');
    }
}
