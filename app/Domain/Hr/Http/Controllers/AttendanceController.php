<?php

namespace App\Domain\Hr\Http\Controllers;

use App\Admin\Table;
use App\Domain\Hr\Models\Attendance;
use App\Domain\Hr\Models\Employee;
use App\Http\Controllers\Controller;
use App\Support\Biz;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Riwayat absensi: hanya dibaca. Perbaikan lewat Koreksi Absen supaya ada alasan dan persetujuan. */
class AttendanceController extends Controller
{
    private const MODES = ['office' => 'Kantor', 'field' => 'Lapangan'];

    public function index(Request $request): Response
    {
        $user = $request->user();
        $ids = $user->employeeIdsFor('absensi.kelola', 'absensi.lihat-tim');

        return Inertia::render('admin/hr/attendances/index', [
            'table' => Table::make(Attendance::visibleTo($user)->with('employee'), $request)
                ->search(['employee.full_name'])
                ->sortable(['date', 'work_minutes'])->defaultSort('date', 'desc')
                ->filter('date_from', fn (Builder $q, $v) => $q->whereDate('date', '>=', $v))
                ->filter('date_to', fn (Builder $q, $v) => $q->whereDate('date', '<=', $v))
                ->filter('employee_id', fn (Builder $q, $v) => $q->where('employee_id', $v))
                ->filter('no_checkout', fn (Builder $q) => $q->whereNotNull('clock_in_at')->whereNull('clock_out_at'))
                ->filter('late', fn (Builder $q, $v) => $q->where('late_minutes', $v === 'yes' ? '>' : '=', 0))
                ->map(fn (Attendance $a) => [
                    'id' => $a->id, 'date' => $a->date->toDateString(), 'employee' => $a->employee->full_name,
                    'in' => $a->localIn()?->format('H:i'), 'in_note' => $a->late_minutes ? "terlambat {$a->late_minutes} mnt" : null,
                    'out' => $a->localOut()?->format('H:i'),
                    'out_note' => $a->early_leave_minutes ? "lebih cepat {$a->early_leave_minutes} mnt" : ($a->clock_in_at && ! $a->clock_out_at && $a->date->lt(Biz::today()) ? 'lupa absen pulang' : null),
                    'work' => $a->work_minutes ? intdiv($a->work_minutes, 60).'j '.($a->work_minutes % 60).'m' : null,
                    'mode_label' => $a->mode === 'field' ? 'Lapangan' : 'Kantor', 'source_label' => Attendance::SOURCES[$a->source] ?? $a->source,
                    'url' => route('admin.hr.attendances.show', $a),
                ]),
            'filterOptions' => [
                'employees' => Employee::whereIn('id', $ids ?? Employee::pluck('id'))->orderBy('full_name')->pluck('full_name', 'id')->all(),
                'no_checkout' => ['yes' => 'Ya'], 'late' => ['yes' => 'Terlambat', 'no' => 'Tepat waktu'],
            ],
            // Pengguna yang hanya melihat dirinya sendiri tidak perlu kolom dan filter karyawan.
            'showEmployee' => $ids !== [] && ($ids === null || count($ids) > 1),
            'urls' => ['correction' => route('admin.hr.attendance-corrections.index')],
        ]);
    }

    public function show(Attendance $attendance): Response
    {
        $attendance->load('employee');
        $side = fn (string $key, string $label) => [
            'label' => $label, 'at' => ($key === 'in' ? $attendance->localIn() : $attendance->localOut())?->format('H:i:s'),
            'accuracy' => $attendance->{$key.'_accuracy_m'}, 'distance' => $attendance->{$key.'_distance_m'},
            'map' => $attendance->{$key.'_latitude'} !== null ? 'https://www.google.com/maps?q='.$attendance->{$key.'_latitude'}.','.$attendance->{$key.'_longitude'} : null,
            'photo' => $attendance->hasMedia($key.'_photo') ? route('admin.hr.attendances.photo', [$attendance, $key.'_photo']) : null,
        ];

        return Inertia::render('admin/hr/attendances/show', [
            'attendance' => [
                'id' => $attendance->id, 'employee' => $attendance->employee->full_name, 'date' => $attendance->date->toDateString(), 'timezone' => $attendance->timezone,
                'mode_label' => self::MODES[$attendance->mode] ?? $attendance->mode, 'source_label' => Attendance::SOURCES[$attendance->source] ?? $attendance->source,
                'scheduled' => $attendance->scheduled_start ? substr($attendance->scheduled_start, 0, 5).' – '.substr((string) $attendance->scheduled_end, 0, 5) : null,
                'late_minutes' => $attendance->late_minutes, 'early_leave_minutes' => $attendance->early_leave_minutes, 'work_minutes' => $attendance->work_minutes, 'note' => $attendance->note,
                'in' => $side('in', 'Masuk'), 'out' => $side('out', 'Pulang'),
            ],
            'urls' => ['index' => route('admin.hr.attendances.index')],
        ]);
    }

    /** Selfie disajikan lewat rute ini (disk privat), hanya bagi yang boleh melihat catatan absennya. */
    public function photo(Attendance $attendance, string $collection): BinaryFileResponse
    {
        abort_unless(in_array($collection, ['in_photo', 'out_photo'], true), 404);
        $media = $attendance->getFirstMedia($collection) ?? abort(404);

        return response()->file($media->getPath());
    }
}
