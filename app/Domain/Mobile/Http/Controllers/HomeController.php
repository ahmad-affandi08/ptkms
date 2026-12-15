<?php

namespace App\Domain\Mobile\Http\Controllers;

use App\Domain\FieldService\Models\ServiceReport;
use App\Domain\Hr\Models\Announcement;
use App\Domain\Hr\Support\Clock;
use App\Domain\Hr\Support\Staff;
use App\Domain\Mobile\Support\Shell;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Biz;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/** Beranda aplikasi mobile: kartu absen hari ini, jalan pintas menurut hak pengguna, dan tugas servis yang sedang berjalan. */
class HomeController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $user instanceof User || abort(403);
        $staff = Staff::of($user);
        $name = $staff ? $staff->full_name : $user->name;
        $canClock = $staff && $staff->attendance_mode !== 'exempt';
        $hour = (int) Biz::now()->format('G');

        $attendance = null;
        if ($canClock) {
            $staff->load(['location', 'schedule']);
            $today = Clock::current($staff);
            $schedule = $staff->scheduleOn(Clock::today($staff));
            $attendance = [
                'state' => ! $today?->clock_in_at ? 'in' : (! $today->clock_out_at ? 'out' : 'done'),
                'in' => $today?->localIn()?->format('H:i'), 'out' => $today?->localOut()?->format('H:i'),
                'late_minutes' => (int) ($today->late_minutes ?? 0),
                'schedule' => $schedule ? substr($schedule->start_time, 0, 5).' – '.substr($schedule->end_time, 0, 5) : null,
                'location' => $staff->location?->name, 'timezone' => Clock::timezone($staff), 'now' => now(Clock::timezone($staff))->toIso8601String(),
                'no_location' => $staff->attendance_mode === 'office' && ! $staff->location,
                'url' => route('admin.mobile.absen'),
            ];
        }

        $has = fn (string $name) => Route::has($name);
        $menus = Shell::menus($user);
        $pending = self::pendingDecisions($user);
        $warehouse = self::warehouseTasks($user);
        $actions = array_values(array_filter([
            $menus['persetujuan'] && $has('admin.mobile.persetujuan.index') ? ['key' => 'persetujuan', 'label' => 'Persetujuan', 'url' => route('admin.mobile.persetujuan.index'), 'badge' => $pending] : null,
            $menus['gudang'] && $has('admin.mobile.gudang.index') ? ['key' => 'gudang', 'label' => 'Gudang', 'url' => route('admin.mobile.gudang.index'), 'badge' => $warehouse] : null,
            $menus['prospek'] && $has('admin.mobile.prospek.index') ? ['key' => 'prospek', 'label' => 'Prospek', 'url' => route('admin.mobile.prospek.index')] : null,
            $menus['servis'] && $has('admin.mobile.servis.index') ? ['key' => 'servis', 'label' => 'Servis', 'url' => route('admin.mobile.servis.index')] : null,
            $staff && $has('admin.mobile.ajuan.index') ? ['key' => 'cuti', 'label' => 'Cuti', 'url' => route('admin.mobile.ajuan.index', ['buat' => 'cuti'])] : null,
            $staff && $has('admin.mobile.ajuan.index') ? ['key' => 'lembur', 'label' => 'Lembur', 'url' => route('admin.mobile.ajuan.index', ['buat' => 'lembur'])] : null,
            $staff && $has('admin.mobile.ajuan.index') ? ['key' => 'koreksi', 'label' => 'Koreksi', 'url' => route('admin.mobile.ajuan.index', ['buat' => 'koreksi'])] : null,
            $staff && $has('admin.mobile.ajuan.index') ? ['key' => 'klaim', 'label' => 'Klaim', 'url' => route('admin.mobile.ajuan.index', ['buat' => 'klaim'])] : null,
            $staff ? ['key' => 'slip', 'label' => 'Slip gaji', 'url' => route('admin.mobile.slip')] : null,
        ]));

        $jobs = [];
        if ($menus['servis']) {
            $show = $has('admin.mobile.servis.show');
            $jobs = ServiceReport::visibleTo($user)->whereIn('status', ['open', 'progress'])->orderByRaw("status = 'progress' desc")->latest('opened_at')->limit(3)->get()
                ->map(fn (ServiceReport $r) => [
                    'id' => $r->id, 'dispatch_no' => $r->dispatch_no, 'customer' => $r->customer_name, 'device' => $r->device_name, 'status' => $r->status,
                    'opened_at' => $r->opened_at->toDateString(), 'url' => $show ? route('admin.mobile.servis.show', $r->id) : null,
                ])->all();
        }

        return Inertia::render('admin/m/home', [
            'greeting' => $hour < 4 ? 'Selamat malam' : ($hour < 11 ? 'Selamat pagi' : ($hour < 15 ? 'Selamat siang' : ($hour < 18 ? 'Selamat sore' : 'Selamat malam'))),
            'name' => $name,
            'today' => Biz::today()->toDateString(),
            'attendance' => $attendance,
            'actions' => $actions,
            'jobs' => $jobs,
            'jobs_url' => $menus['servis'] && $has('admin.mobile.servis.index') ? route('admin.mobile.servis.index') : null,
            'reviews' => $staff ? ['count' => PenilaianController::toReview($user)->count() + PenilaianController::unread($user)->count(), 'url' => route('admin.mobile.penilaian.index')] : null,
            'announcements' => Announcement::active()->limit(2)->get()->map(fn (Announcement $a) => PengumumanController::card($a))->all(),
            'announcements_url' => $has('admin.mobile.pengumuman') ? route('admin.mobile.pengumuman') : null,
            'waiting' => ['count' => $pending, 'url' => $pending > 0 ? ($has('admin.mobile.persetujuan.index') ? route('admin.mobile.persetujuan.index') : route('admin.dashboard')) : null],
        ]);
    }

    /** Hal yang menunggu keputusan pengguna: hitungan yang sama dengan kotak Persetujuan. */
    private static function pendingDecisions(User $user): int
    {
        return $user->canAny(Shell::APPROVER_PERMISSIONS) ? PersetujuanFeed::count($user) : 0;
    }

    /** Pekerjaan gudang yang menunggu (draf penerimaan + surat jalan draf). */
    private static function warehouseTasks(User $user): int
    {
        return $user->canAny(Shell::WAREHOUSE_PERMISSIONS) ? GudangFeed::count($user) : 0;
    }
}
