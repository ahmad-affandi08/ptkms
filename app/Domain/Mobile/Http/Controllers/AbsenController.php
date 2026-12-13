<?php

namespace App\Domain\Mobile\Http\Controllers;

use App\Domain\Hr\Support\AttendanceSnapshot;
use App\Domain\Hr\Support\Staff;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/** Layar absen mobile. Datanya sama dengan layar absen desktop (AttendanceSnapshot); tombolnya memakai rute absen HR yang sudah ada. */
class AbsenController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $employee = Staff::of($request->user()) ?? abort(403);
        $employee->attendance_mode === 'exempt' && abort(403, 'Anda tidak diwajibkan absen.');
        $snapshot = AttendanceSnapshot::for($employee);
        $location = $employee->location;

        return Inertia::render('admin/m/absen', [
            ...$snapshot,
            // Titik kantor dipakai menggambar jarak pengguna ke kantor; server tetap yang menilai radius saat absen.
            'point' => $location && $employee->attendance_mode === 'office' ? ['name' => $location->name, 'latitude' => $location->latitude, 'longitude' => $location->longitude, 'radius_m' => $location->radius_m] : null,
            'urls' => [
                'clock_in' => route('admin.hr.my-attendance.clock-in'), 'clock_out' => route('admin.hr.my-attendance.clock-out'),
                'correction' => Route::has('admin.mobile.ajuan.index') ? route('admin.mobile.ajuan.index', ['buat' => 'koreksi']) : route('admin.hr.attendance-corrections.create'),
            ],
        ]);
    }
}
