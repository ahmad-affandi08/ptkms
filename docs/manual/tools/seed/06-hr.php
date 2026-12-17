<?php

use App\Domain\Hr\Models\Announcement;
use App\Domain\Hr\Models\Attendance;
use App\Domain\Hr\Models\AttendanceCorrection;
use App\Domain\Hr\Models\BusinessTrip;
use App\Domain\Hr\Models\Candidate;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\EmployeeContract;
use App\Domain\Hr\Models\EmployeeLoan;
use App\Domain\Hr\Models\ExpenseClaim;
use App\Domain\Hr\Models\Holiday;
use App\Domain\Hr\Models\JobOpening;
use App\Domain\Hr\Models\LeaveRequest;
use App\Domain\Hr\Models\LeaveType;
use App\Domain\Hr\Models\OnboardingTask;
use App\Domain\Hr\Models\OvertimeRequest;
use App\Domain\Hr\Models\PerformanceReview;
use App\Domain\Hr\Models\ReviewCycle;
use App\Domain\Hr\Models\ShiftAssignment;
use App\Domain\Hr\Models\WorkLocation;
use App\Domain\Hr\Support\Geo;
use App\Domain\Hr\Support\LeaveLedger;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Carbon;

$office = WorkLocation::first();
Setting::put(['final_approver_id' => $U['direktur']->id, 'meal_rate' => 100000, 'hotel_cap' => 600000, 'back_days' => 14, 'max_days' => 31], 'trip');
Setting::put(['annual_days' => 12, 'leave_expiry_months' => 12, 'require_selfie' => true, 'max_accuracy_m' => 200, 'correction_window_days' => 14, 'attendance_start' => '2026-10-01', 'overtime_back_days' => 7], 'hr');

at('2026-09-01 12:00');
foreach ($E as $e) {
    LeaveLedger::ensureGranted($e);
}
// Kontrak karyawan PKWT dan riwayat.
EmployeeContract::create(['employee_id' => $E['admin2']->id, 'type' => 'pkwt', 'number' => 'PKWT/KMS/III/2025/004', 'start_date' => '2025-03-03', 'end_date' => '2027-03-02', 'notes' => 'Kontrak 24 bulan.']);
EmployeeContract::create(['employee_id' => $E['gudang2']->id, 'type' => 'probation', 'number' => 'PRB/KMS/IX/2024/011', 'start_date' => '2024-09-02', 'end_date' => '2024-12-01', 'notes' => 'Masa percobaan 3 bulan, lalu diangkat tetap.']);

// --- Roster shift gudang (30 Nov – 3 Jan) --------------------------------------------------------------------------------
$shiftId = fn (int $week) => $week % 2 ? $ID['jadwal_siang'] : $ID['jadwal_pagi'];
for ($day = Carbon::parse('2026-11-30'); $day->lte(Carbon::parse('2027-01-03')); $day = $day->copy()->addDay()) {
    $week = (int) $day->diffInWeeks(Carbon::parse('2026-11-30'));
    ShiftAssignment::create(['employee_id' => $E['gudang2']->id, 'date' => $day->toDateString(), 'work_schedule_id' => $day->isSunday() ? null : $shiftId($week)]);
}

$annual = LeaveType::where('code', 'ANNUAL')->first();
$sick = LeaveType::where('code', 'SICK')->first();

// --- Pengajuan cuti dalam berbagai status ------------------------------------------------------------------------------------
$leave = function (string $who, LeaveType $type, string $filed, string $from, string $to, string $reason, ?string $half = null) use ($E): LeaveRequest {
    at($filed);

    return LeaveRequest::file($E[$who], $type, d($from), d($to), $half, $reason, '0812-0000-0000');
};

$l1 = $leave('karyawan', $annual, '2026-10-01 09:00', '2026-10-12', '2026-10-14', 'Acara keluarga di luar kota.');
at('2026-10-02 09:30'); $l1->approve($U['manajer'], 'Silakan, pekerjaan sudah dilimpahkan.');
at('2026-10-03 10:00'); $l1->refresh()->approve($U['sdm']);
$l2 = $leave('sales', $sick, '2026-11-18 08:00', '2026-11-18', '2026-11-18', 'Demam dan flu.');
at('2026-11-18 10:00'); $l2->approve($U['manajer']);
at('2026-11-18 11:00'); $l2->refresh()->approve($U['sdm']);
$l3 = $leave('keuangan', $annual, '2026-10-26 09:00', '2026-11-05', '2026-11-06', 'Mengurus keperluan pribadi.');
at('2026-10-27 09:00'); $l3->approve($U['direktur']);
$l4 = $leave('gudang', $annual, '2026-11-16 09:00', '2026-11-23', '2026-11-24', 'Menjenguk keluarga.');
at('2026-11-17 09:00'); $l4->reject($U['manajer'], 'Bentrok dengan stok opname akhir bulan; mohon ganti tanggal.');
$l5 = $leave('sdm', $annual, '2026-12-16 08:00', '2026-12-18', '2026-12-18', 'Keperluan keluarga.');
at('2026-12-16 15:00'); $l5->fresh()->cancel($U['sdm']);
$l6 = $leave('karyawan', $annual, '2026-12-15 10:00', '2026-12-28', '2026-12-30', 'Libur akhir tahun bersama keluarga.');           // menunggu atasan
$l7 = $leave('teknisi2', $annual, '2026-12-14 10:00', '2026-12-21', '2026-12-23', 'Pulang kampung.');
at('2026-12-16 09:00'); $l7->approve($U['manajer'], 'Setuju, jadwal servis sudah dibagi.');                                         // menunggu SDM
$l8 = $leave('manajer', $annual, '2026-12-14 14:00', '2027-01-04', '2027-01-08', 'Cuti awal tahun.');                                // menunggu Direktur
$ID += ['cuti_menunggu_atasan' => $l6->id, 'cuti_menunggu_sdm' => $l7->id, 'cuti_ditolak' => $l4->id, 'cuti_disetujui' => $l1->id, 'cuti_dibatalkan' => $l5->id];

// Cuti bersama Natal memotong 1 hari cuti tahunan semua karyawan.
at('2026-12-01 10:00');
Holiday::where('date', '2026-12-24')->first()->deductAnnualLeave();

// --- Rekrutmen -----------------------------------------------------------------------------------------------------------------
at('2026-11-02 09:00');
as_($U['sdm']);
$jo1 = JobOpening::create(['title' => 'Teknisi Elektromedis', 'department_id' => $E['teknisi']->department_id, 'supervisor_id' => $E['teknisi']->id, 'headcount' => 2, 'description' => "Memasang, memelihara, dan memperbaiki alat kesehatan di rumah sakit pelanggan.\nPengalaman minimal 2 tahun dan bersedia dinas luar kota.", 'status' => 'open', 'created_by' => $U['sdm']->id]);
$jo2 = JobOpening::create(['title' => 'Sales Executive Area Jawa Tengah', 'department_id' => $E['sales']->department_id, 'supervisor_id' => null, 'headcount' => 1, 'description' => 'Mengembangkan pelanggan rumah sakit dan klinik di Jawa Tengah.', 'status' => 'open', 'created_by' => $U['sdm']->id]);
$jo3 = JobOpening::create(['title' => 'Admin Gudang', 'department_id' => $E['gudang']->department_id, 'supervisor_id' => $E['gudang']->id, 'headcount' => 1, 'description' => 'Mencatat penerimaan dan pengiriman barang serta stok opname.', 'status' => 'open', 'created_by' => $U['sdm']->id]);
$cand = function (JobOpening $jo, string $name, string $email, string $source, ?int $salary, string $stage, string $filed, ?string $reject = null) use ($U): Candidate {
    at($filed);

    return $jo->candidates()->create(['name' => $name, 'phone' => '0812-2000-'.sprintf('%04d', mt_rand(1000, 9999)), 'email' => $email, 'source' => $source, 'expected_salary' => $salary, 'stage' => 'applied', 'stage_changed_at' => now(), 'created_by' => $U['sdm']->id]);
};
$advance = function (Candidate $c, int $steps) { for ($i = 0; $i < $steps; $i++) { $c->advance(); } };
$cd = [];
$cd[] = $advance($x = $cand($jo1, 'Yoga Pratama', 'yoga@contoh.test', 'Situs lowongan', 7500000, 'applied', '2026-11-05 09:00'), 0) ?? $x;
$cd[] = $advance($x = $cand($jo1, 'Anisa Rahmawati', 'anisa@contoh.test', 'Referensi karyawan', 8000000, 'applied', '2026-11-06 09:00'), 1) ?? $x;
$cd[] = $advance($x = $cand($jo1, 'Dedi Kurniawan', 'dedi@contoh.test', 'Situs lowongan', 8500000, 'applied', '2026-11-08 09:00'), 2) ?? $x;
$cd[] = $advance($x = $cand($jo1, 'Maulana Yusuf', 'maulana@contoh.test', 'Situs lowongan', 9000000, 'applied', '2026-11-10 09:00'), 3) ?? $x;
$rj = $cand($jo1, 'Bagus Setiaji', 'bagus@contoh.test', 'Situs lowongan', 12000000, 'applied', '2026-11-07 09:00');
at('2026-11-12 10:00'); $rj->reject('Ekspektasi gaji di atas anggaran posisi.');
$cd[] = $advance($x = $cand($jo2, 'Intan Permatasari', 'intan@contoh.test', 'Situs lowongan', 9500000, 'applied', '2026-11-14 09:00'), 1) ?? $x;
$cd[] = $advance($x = $cand($jo2, 'Ferry Hidayat', 'ferry@contoh.test', 'Referensi karyawan', 10000000, 'applied', '2026-11-16 09:00'), 2) ?? $x;
$hire = $advance($x = $cand($jo3, 'Nadia Safitri', 'nadia@contoh.test', 'Situs lowongan', 5500000, 'applied', '2026-11-03 09:00'), 3) ?? $x;
at('2026-11-30 10:00');
$newEmployee = $hire->refresh()->hire($U['sdm'], d('2026-12-01'), 'probation');
$newEmployee->update(['work_location_id' => $office->id, 'gender' => 'P', 'attendance_mode' => 'office']);
$jo3->update(['status' => 'closed']);
foreach ($newEmployee->onboardingTasks()->orderBy('sort')->take(3)->get() as $task) {
    at('2026-12-02 11:00');
    $task->toggle($U['sdm']);
}
$E['nadia'] = $newEmployee;
$ID += ['lowongan_teknisi_atasan_langsung' => $jo1->id, 'lowongan_sales_tanpa_atasan' => $jo2->id, 'lowongan_admin_gudang_ditutup' => $jo3->id, 'karyawan_baru_nadia' => $newEmployee->id];

// --- Absensi 1 Okt – 17 Des (hari ini sampai jam masuk saja) ----------------------------------------------------------------------
$approvedLeave = LeaveRequest::where('status', 'approved')->get()->groupBy('employee_id');
$absent = [$E['gudang']->id => ['2026-10-22'], $E['karyawan']->id => ['2026-11-20'], $E['admin2']->id => ['2026-12-03']];
$holidays = Holiday::pluck('name', 'date')->mapWithKeys(fn ($n, $dte) => [Carbon::parse($dte)->toDateString() => $n])->all();
mt_srand(2026);
$jak = 'Asia/Jakarta';
$toUtc = fn (string $day, string $time) => Carbon::parse("$day $time", $jak)->utc();
$attendance = function (Employee $e, Carbon $day, bool $today) use ($office, $toUtc, $jak, $approvedLeave, $absent, $holidays) {
    $date = $day->toDateString();
    if ($e->attendance_mode === 'exempt' || ($e->join_date && $day->lt($e->join_date)) || isset($holidays[$date])) {
        return;
    }
    $schedule = $e->scheduleOn($day);
    if (! $schedule || ! $schedule->isWorkDay($day) || in_array($date, $absent[$e->id] ?? [], true)) {
        return;
    }
    foreach ($approvedLeave[$e->id] ?? [] as $lv) {
        if ($date >= $lv->start_date->toDateString() && $date <= $lv->end_date->toDateString()) {
            return;
        }
    }
    $r = mt_rand(1, 100);
    $in = Carbon::parse("$date {$schedule->start_time}", $jak)->addMinutes($r <= 70 ? -mt_rand(3, 25) : ($r <= 88 ? mt_rand(1, 12) : mt_rand(16, 45)));
    $outAt = Carbon::parse("$date {$schedule->end_time}", $jak)->addMinutes(mt_rand(1, 100) <= 7 ? -mt_rand(30, 60) : mt_rand(0, 40));
    $field = $e->attendance_mode === 'field';
    $lat = $field && mt_rand(1, 100) <= 60 ? $office->latitude + mt_rand(-900, 900) / 10000 : $office->latitude + mt_rand(-5, 5) / 100000;
    $lng = $field && mt_rand(1, 100) <= 60 ? $office->longitude + mt_rand(-900, 900) / 10000 : $office->longitude + mt_rand(-5, 5) / 100000;
    $dist = (int) Geo::distanceMeters($lat, $lng, $office->latitude, $office->longitude);
    if ($today && $in->gt(Carbon::parse('2026-12-17 10:00', $jak))) {
        return;     // belum jam masuk saat tangkapan layar diambil
    }
    $row = Attendance::create([
        'employee_id' => $e->id, 'date' => $date, 'timezone' => $jak, 'clock_in_at' => $in->copy()->utc(), 'in_latitude' => $lat, 'in_longitude' => $lng, 'in_accuracy_m' => mt_rand(8, 45), 'in_distance_m' => $dist,
        'clock_out_at' => $today ? null : $outAt->copy()->utc(), 'out_latitude' => $today ? null : $lat, 'out_longitude' => $today ? null : $lng, 'out_accuracy_m' => $today ? null : mt_rand(8, 45), 'out_distance_m' => $today ? null : $dist,
        'scheduled_start' => $schedule->start_time, 'scheduled_end' => $schedule->end_time, 'break_minutes' => $schedule->break_minutes, 'tolerance_minutes' => $schedule->late_tolerance_minutes,
        'mode' => $e->attendance_mode, 'source' => 'self',
    ]);
    $row->recalculate();
    $row->save();
};
foreach ($E as $e) {
    $e->unsetRelations();
}
for ($day = Carbon::parse('2026-10-01'); $day->lte(Carbon::parse('2026-12-17')); $day = $day->copy()->addDay()) {
    at($day->toDateString() === '2026-12-17' ? '2026-12-17 08:30' : $day->toDateString().' 18:00');
    foreach ($E as $e) {
        $attendance($e, $day->copy(), $day->toDateString() === '2026-12-17');
    }
}
// Hari ini: hanya yang sudah absen masuk pagi ini (jam sekarang kira-kira 10.00 WIB).
at('2026-12-17 10:00');

// --- Koreksi absen --------------------------------------------------------------------------------------------------------
$corr = function (string $who, string $filed, string $date, ?string $in, ?string $out, string $reason) use ($E): AttendanceCorrection {
    at($filed);

    return AttendanceCorrection::file($E[$who], ['date' => $date, 'clock_in' => $in, 'clock_out' => $out, 'reason' => $reason]);
};
$c1 = $corr('karyawan', '2026-11-04 08:30', '2026-11-03', '07:55', '17:10', 'Lupa absen pulang karena rapat sampai sore.');
at('2026-11-04 10:00'); $c1->approve($U['manajer'], 'Sesuai catatan rapat.');
$c2 = $corr('sales', '2026-11-25 09:00', '2026-11-24', '08:40', '17:30', 'Sinyal GPS bermasalah di lokasi pelanggan.');
at('2026-11-25 11:00'); $c2->reject($U['manajer'], 'Tidak ada bukti kunjungan pada tanggal itu.');
$c3 = $corr('gudang', '2026-12-15 08:20', '2026-12-14', '07:00', '15:05', 'Ponsel mati saat jam pulang.');
$ID['koreksi_menunggu'] = $c3->id;

// --- Lembur --------------------------------------------------------------------------------------------------------------
$ot = function (string $who, string $date, string $start, string $end, string $reason, string $filedAt) use ($E): OvertimeRequest {
    at($filedAt);

    return OvertimeRequest::file($E[$who], d($date), $start, $end, $reason);
};
$o1 = $ot('karyawan', '2026-11-12', '17:30', '19:30', 'Menyelesaikan rekap penawaran akhir bulan.', '2026-11-13 08:30');
at('2026-11-13 10:00'); $o1->approve($U['manajer']);
$o2 = $ot('keuangan', '2026-11-28', '09:00', '13:00', 'Penutupan buku November (hari Sabtu).', '2026-11-29 09:00');
at('2026-11-30 10:00'); $o2->approve($U['sdm'], 'Disetujui SDM atas persetujuan Direktur.');
$o3 = $ot('sales', '2026-12-08', '17:30', '20:00', 'Menyiapkan dokumen tender.', '2026-12-09 08:30');
at('2026-12-09 10:00'); $o3->reject($U['manajer'], 'Dokumen tender sudah disiapkan oleh tim administrasi.');
$o4 = $ot('teknisi', '2026-12-15', '17:30', '20:30', 'Instalasi darurat di RS Mitra Bahagia.', '2026-12-16 08:30');
$ID['lembur_menunggu'] = $o4->id;

// --- Klaim biaya --------------------------------------------------------------------------------------------------------------
$claim = function (string $who, string $filed, string $spent, string $cat, float $amount, string $desc) use ($E): ExpenseClaim {
    at($filed);

    return ExpenseClaim::file($E[$who], d($spent), $cat, $amount, $desc, [fakeImage("Nota $desc")]);
};
$k1 = $claim('karyawan', '2026-10-21 09:00', '2026-10-20', 'transport', 175000, 'Taksi ke kantor pelanggan untuk serah terima dokumen');
at('2026-10-22 09:30'); $k1->approve($U['manajer']);
at('2026-10-23 10:00'); $k1v = $k1->refresh()->createVoucher($U['keuangan']);
$k2 = $claim('teknisi', '2026-11-06 09:00', '2026-11-05', 'meal', 320000, 'Makan siang tim saat servis di RSUD Tirta Wangi');
$k3 = $claim('sales', '2026-11-15 09:00', '2026-11-14', 'transport', 450000, 'Bensin dan tol kunjungan pelanggan');
at('2026-11-16 10:00'); $k3->reject($U['manajer'], 'Nota tidak terbaca; unggah ulang foto yang jelas.');
$k4 = $claim('gudang', '2026-12-03 09:00', '2026-12-02', 'supplies', 780000, 'Lakban, label, dan kardus untuk pengiriman');
at('2026-12-04 09:30'); $k4->approve($U['manajer']);
$k5 = $claim('teknisi2', '2026-12-11 09:00', '2026-12-10', 'communication', 150000, 'Paket data untuk laporan servis lapangan');
$ID += ['klaim_disetujui_voucher' => $k1->id, 'klaim_disetujui_belum_voucher' => $k4->id, 'klaim_menunggu' => $k2->id, 'klaim_ditolak' => $k3->id, 'klaim_menunggu2' => $k5->id];

// --- Perjalanan dinas -----------------------------------------------------------------------------------------------------------
$tripData = fn (array $over, array $days) => [[
    'depart_on' => $days[0]['date'], 'return_on' => end($days)['date'], 'origin_city' => 'Bogor', 'divisions' => ['service'], 'types' => [7], 'transport' => ['plane', 'travel'], 'ticket_destination' => 'Bandara tujuan',
    'go_date' => $days[0]['date'], 'go_time' => '07:30', 'back_date' => end($days)['date'], 'back_time' => '18:00', 'baggage_kg' => 10, 'hotel_nights' => count($days) - 1, 'hotel_rate' => 450000, 'hotel_by_office' => false,
    'meal_days' => count($days), 'meal_rate' => 100000, 'pay_method' => 'transfer', 'bank_name' => 'BCA', 'account_name' => '', 'account_no' => '0000012345', 'approver1_id' => $U['manajer']->id, 'approver2_id' => $U['direktur']->id, 'notes' => null,
    ...$over,
], $days];
$tripDay = fn (string $date, string $city, string $customer, string $device, string $purpose, array $cost) => ['date' => $date, 'city' => $city, 'customer' => $customer, 'device' => $device, 'purpose' => $purpose, ...$cost, 'other_label' => null];
$trip = function (string $who, string $filed, array $over, array $days, string $status = 'draft') use ($E, $U, $tripData): BusinessTrip {
    at($filed);
    as_($U[$who]);
    [$data, $days] = $tripData($over + ['account_name' => $E[$who]->full_name], $days);
    $t = BusinessTrip::store($E[$who], $data, $days);
    $status !== 'draft' && $t->submit($U[$who]);

    return $t->refresh();
};

// T1: teknisi ke Makassar (instalasi): disetujui dua tahap, uang muka dicairkan, pertanggungjawaban dikirim
$t1 = $trip('teknisi', '2026-10-28 09:00', ['types' => [5, 7], 'divisions' => ['service'], 'so_number' => $so4->number, 'sales_order_id' => $so4->id, 'notes' => 'Instalasi dan pelatihan pompa infus.', 'ticket_destination' => 'Sultan Hasanuddin'], [
    $tripDay('2026-11-09', 'Makassar', 'RSUD Kabupaten Tirta Wangi (cabang)', 'Infus pump IP-300', 'Instalasi dan uji fungsi', ['cost_transit' => 1450000, 'cost_local' => 180000]),
    $tripDay('2026-11-10', 'Makassar', 'RSUD Kabupaten Tirta Wangi (cabang)', 'Infus pump IP-300', 'Pelatihan perawat', ['cost_local' => 90000]),
    $tripDay('2026-11-11', 'Makassar', 'RSUD Kabupaten Tirta Wangi (cabang)', 'Syringe pump SP-20', 'Instalasi', ['cost_local' => 90000]),
    $tripDay('2026-11-12', 'Makassar', '-', '-', 'Kembali ke Bogor', ['cost_transit' => 1380000, 'cost_local' => 160000]),
], 'submit');
at('2026-10-29 09:00'); as_($U['manajer']); $t1->approve($U['manajer'], 'Setuju.');
at('2026-10-29 14:00'); as_($U['direktur']); $t1->refresh()->approve($U['direktur']);
at('2026-11-02 10:00'); as_($U['keuangan']); $t1v = $t1->refresh()->createVoucher($U['keuangan']);
at('2026-11-13 10:00'); as_($U['teknisi']);
$t1 = BusinessTrip::find($t1->id);
$t1->addMedia(fakeImage('Tiket pesawat PP'))->toMediaCollection('receipts');
$t1->saveSettlement($U['teknisi'], [
    '2026-11-09' => ['act_transit' => 1450000, 'act_local' => 210000], '2026-11-10' => ['act_local' => 90000], '2026-11-11' => ['act_local' => 70000], '2026-11-12' => ['act_transit' => 1380000, 'act_local' => 190000],
], 1350000, 400000, 'Taksi bandara lebih mahal dari rencana.', true);

// T2 draf (sales), T3 menunggu atasan (sales), T4 menunggu persetujuan akhir (teknisi2), T5 ditolak (sales), T6 disetujui belum dicairkan (teknisi2), T7 dibatalkan (gudang)
$t2 = $trip('sales', '2026-12-10 09:00', ['types' => [1], 'divisions' => ['sales'], 'ticket_destination' => 'Ahmad Yani'], [
    $tripDay('2027-01-12', 'Semarang', 'RS Bhakti Nusantara', '-', 'Presentasi monitor pasien', ['cost_transit' => 780000, 'cost_local' => 120000]), $tripDay('2027-01-13', 'Semarang', 'RS Bhakti Nusantara', '-', 'Demo alat', ['cost_local' => 90000]),
]);
$t3 = $trip('sales', '2026-12-15 10:00', ['types' => [2], 'divisions' => ['sales'], 'ticket_destination' => 'Juanda'], [
    $tripDay('2026-12-21', 'Surabaya', 'Klinik Utama Cahaya Insani', '-', 'Pemetaan kebutuhan alat', ['cost_transit' => 820000, 'cost_local' => 110000]), $tripDay('2026-12-22', 'Surabaya', 'Klinik Utama Cahaya Insani', '-', 'Pemetaan kebutuhan alat', ['cost_local' => 90000]),
], 'submit');
$t4 = $trip('teknisi2', '2026-12-13 10:00', ['types' => [8], 'ticket_destination' => 'Kualanamu'], [
    $tripDay('2027-01-05', 'Medan', 'RS Contoh Medan', 'Mesin anestesi AX-5', 'Maintenance berkala', ['cost_transit' => 1900000, 'cost_local' => 150000]), $tripDay('2027-01-06', 'Medan', 'RS Contoh Medan', 'Mesin anestesi AX-5', 'Maintenance berkala', ['cost_local' => 90000]),
    $tripDay('2027-01-07', 'Medan', '-', '-', 'Kembali', ['cost_transit' => 1850000, 'cost_local' => 150000]),
], 'submit');
at('2026-12-14 09:00'); as_($U['manajer']); $t4->approve($U['manajer'], 'Lanjut ke Direktur.');
$t5 = $trip('sales', '2026-11-03 09:00', ['types' => [3], 'divisions' => ['sales'], 'ticket_destination' => 'Husein Sastranegara'], [
    $tripDay('2026-11-17', 'Bandung', 'Pameran Alat Kesehatan Contoh', '-', 'Menjaga stan pameran', ['cost_transit' => 400000, 'cost_local' => 100000]),
], 'submit');
at('2026-11-04 09:00'); as_($U['manajer']); $t5->approve($U['manajer']); // tahap 1 setuju, lalu ditolak pada tahap akhir
at('2026-11-04 15:00'); as_($U['direktur']); $t5->refresh()->reject($U['direktur'], 'Pameran ini tidak masuk anggaran pemasaran tahun ini.');
$t6 = $trip('teknisi2', '2026-11-29 10:00', ['types' => [7], 'ticket_destination' => 'Adisutjipto'], [
    $tripDay('2026-12-08', 'Yogyakarta', 'RS Contoh Yogyakarta', 'Patient monitor KM-800', 'Servis layar', ['cost_transit' => 650000, 'cost_local' => 120000]), $tripDay('2026-12-09', 'Yogyakarta', 'RS Contoh Yogyakarta', 'Patient monitor KM-800', 'Servis layar', ['cost_local' => 100000]),
], 'submit');
at('2026-11-30 09:00'); as_($U['manajer']); $t6->approve($U['manajer']);
at('2026-11-30 14:00'); as_($U['direktur']); $t6->refresh()->approve($U['direktur']);
$t7 = $trip('gudang', '2026-12-01 10:00', ['types' => [9], 'type_other' => 'Mengambil barang ke pemasok', 'divisions' => ['other'], 'division_other' => 'Gudang', 'transport' => ['private'], 'ticket_destination' => null], [
    $tripDay('2026-12-03', 'Bandung', 'CV Nusa Biomedis', '-', 'Mengambil suku cadang', ['cost_fuel' => 250000, 'cost_toll' => 180000]),
], 'submit');
at('2026-12-02 09:00'); as_($U['gudang']); $t7->refresh()->cancel($U['gudang']);
$ID += ['dinas_t1_pertanggungjawaban' => $t1->id, 'dinas_t2_draf' => $t2->id, 'dinas_t3_menunggu_atasan' => $t3->id, 'dinas_t4_menunggu_akhir' => $t4->id, 'dinas_t5_ditolak' => $t5->id, 'dinas_t6_disetujui' => $t6->id, 'dinas_t7_dibatalkan' => $t7->id];

// --- Siklus penilaian kinerja ----------------------------------------------------------------------------------------------------------
at('2026-10-05 09:00');
as_($U['sdm']);
$cycle1 = ReviewCycle::start('Penilaian Triwulan III 2026', d('2026-07-01'), d('2026-09-30'), $U['sdm']);
$scoreSets = [[4, 4, 5, 4, 4], [3, 4, 4, 3, 4], [5, 4, 4, 5, 5], [4, 3, 4, 4, 3], [3, 3, 4, 3, 4], [4, 5, 4, 4, 5]];
$i = 0;
foreach ($cycle1->reviews()->with('employee')->get() as $rev) {
    at('2026-10-'.(12 + $i % 6).' 10:00');
    $reviewer = $rev->reviewer_id ? User::find($rev->reviewer_id) : $U['sdm'];
    $s = $scoreSets[$i % count($scoreSets)];
    $rev->submit($reviewer, array_combine(array_keys(PerformanceReview::CRITERIA), $s), 'Konsisten dan bisa diandalkan dalam tim.', 'Tingkatkan dokumentasi pekerjaan harian.');
    if ($i % 2 === 0 && $rev->employee->user_id) {
        at('2026-10-20 09:00');
        $rev->refresh()->acknowledge(User::find($rev->employee->user_id), 'Terima kasih atas masukannya, akan saya perbaiki.');
    }
    $i++;
}
at('2026-10-31 17:00');
$cycle1->refresh()->close();
at('2026-12-01 09:00');
as_($U['sdm']);
$cycle2 = ReviewCycle::start('Penilaian Triwulan IV 2026', d('2026-10-01'), d('2026-12-31'), $U['sdm']);
$j = 0;
foreach ($cycle2->reviews()->whereNotNull('reviewer_id')->get() as $rev) {
    if ($j++ < 4) {
        at('2026-12-1'.($j + 1).' 14:00');
        $rev->submit(User::find($rev->reviewer_id), array_combine(array_keys(PerformanceReview::CRITERIA), $scoreSets[$j]), 'Inisiatif baik pada proyek akhir tahun.', 'Perlu lebih teliti dalam pelaporan.');
    }
}
$ID += ['siklus_penilaian_selesai' => $cycle1->id, 'siklus_penilaian_berjalan' => $cycle2->id];

// --- Pengumuman ---------------------------------------------------------------------------------------------------------------------
at('2026-11-30 09:00');
Announcement::create(['title' => 'Jadwal libur dan cuti bersama akhir tahun', 'body' => "Kantor libur pada 24–25 Desember 2026 dan 1 Januari 2027. Cuti bersama 24 Desember memotong 1 hari cuti tahunan.\nLayanan darurat servis tetap dilayani lewat telepon piket.", 'pinned' => true, 'expires_on' => '2027-01-05', 'created_by' => $U['sdm']->id]);
at('2026-12-07 09:00');
Announcement::create(['title' => 'Penilaian kinerja Triwulan IV dibuka', 'body' => 'Atasan langsung mohon mengisi penilaian anggota tim paling lambat 31 Desember 2026 lewat menu Penilaian di aplikasi ponsel.', 'pinned' => false, 'expires_on' => '2026-12-31', 'created_by' => $U['sdm']->id]);
at('2026-10-13 09:00');
Announcement::create(['title' => 'Pemeliharaan sistem Sabtu malam', 'body' => 'Aplikasi tidak dapat diakses Sabtu 17 Oktober pukul 22.00–23.00 WIB karena pemeliharaan.', 'pinned' => false, 'expires_on' => '2026-10-18', 'created_by' => $U['sdm']->id]);
