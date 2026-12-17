<?php

use App\Domain\Hr\Models\Department;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\Holiday;
use App\Domain\Hr\Models\WorkLocation;
use App\Domain\Hr\Models\WorkSchedule;
use App\Models\User;
use App\Support\Access;
use Database\Seeders\DatabaseSeeder;

at('2026-09-01 08:00');

// Konten situs (pengaturan, layanan, FAQ, galeri, artikel, katalog software). Akun admin dari .env sengaja tidak dibuat.
config(['app.admin' => ['email' => null, 'password' => null]]);
(new DatabaseSeeder)->run();

// --- Akun ------------------------------------------------------------------------------------------------------
$accounts = [
    // kunci => [nama login, nama lengkap, peran]
    'admin' => ['admin.demo', 'Administrator Demo', Access::DIREKTUR],
    'direktur' => ['direktur.demo', 'Bambang Hartono', Access::DIREKTUR],
    'manajer' => ['manajer.demo', 'Ratna Kusumawati', Access::MANAJER],
    'sales' => ['sales.demo', 'Dimas Prasetyo', Access::SALES],
    'teknisi' => ['teknisi.demo', 'Agus Setiawan', Access::TEKNISI],
    'teknisi2' => ['teknisi2.demo', 'Fajar Nugroho', Access::TEKNISI],
    'gudang' => ['gudang.demo', 'Wulan Maharani', Access::GUDANG],
    'keuangan' => ['keuangan.demo', 'Hendra Gunawan', Access::KEUANGAN],
    'sdm' => ['sdm.demo', 'Lestari Wulandari', Access::SDM],
    'karyawan' => ['karyawan.demo', 'Rizky Ramadhan', Access::KARYAWAN],
];
foreach ($accounts as $key => [$login, $name, $role]) {
    $user = new User(['name' => $name, 'email' => "$login@contoh.test", 'password' => 'demo-12345', 'is_active' => true]);
    $user->email_verified_at = now();
    $user->save();
    $user->syncRoles($role);
    $U[$key] = $user;
}
// Penandatangan voucher dan penyetuju gaji: Direktur memegang semua izin, tetapi keuangan perlu izin membuat voucher (sudah ada di peran).

// --- Master SDM ------------------------------------------------------------------------------------------------
$dept = [];
foreach ([['Direksi', 'DIR'], ['Penjualan', 'SLS'], ['Teknik dan Servis', 'TEK'], ['Gudang dan Pembelian', 'GDG'], ['Keuangan', 'FIN'], ['SDM dan Umum', 'HRD']] as [$n, $c]) {
    $dept[$c] = Department::create(['name' => $n, 'code' => $c]);
}

$office = WorkLocation::create(['name' => 'Kantor Pusat', 'address' => 'Jl. Contoh Raya No. 12, Kabupaten Bogor', 'latitude' => -6.3842, 'longitude' => 106.7131, 'radius_m' => 150, 'timezone' => 'Asia/Jakarta', 'is_active' => true]);
$ID['lokasi_kantor'] = $office->id;

$regular = WorkSchedule::default();
$regular->update(['name' => 'Kantor (Senin–Jumat)']);
$shiftPagi = WorkSchedule::create(['name' => 'Shift Pagi (Gudang)', 'work_days' => [1, 2, 3, 4, 5, 6], 'start_time' => '07:00:00', 'end_time' => '15:00:00', 'break_minutes' => 60, 'late_tolerance_minutes' => 5, 'is_default' => false]);
$shiftSiang = WorkSchedule::create(['name' => 'Shift Siang (Gudang)', 'work_days' => [1, 2, 3, 4, 5, 6], 'start_time' => '13:00:00', 'end_time' => '21:00:00', 'break_minutes' => 60, 'late_tolerance_minutes' => 5, 'is_default' => false]);
$lapangan = WorkSchedule::create(['name' => 'Teknisi Lapangan', 'work_days' => [1, 2, 3, 4, 5], 'start_time' => '08:30:00', 'end_time' => '17:30:00', 'break_minutes' => 60, 'late_tolerance_minutes' => 15, 'is_default' => false]);
$ID['jadwal_pagi'] = $shiftPagi->id;
$ID['jadwal_siang'] = $shiftSiang->id;

// Libur 2026 (nasional dan cuti bersama yang berlaku untuk periode demo; contoh perusahaan).
foreach ([
    ['2026-10-17', 'Hari Ulang Tahun Perusahaan (contoh)', 'company'],
    ['2026-12-24', 'Cuti Bersama Natal', 'collective'],
    ['2026-12-25', 'Hari Raya Natal', 'national'],
    ['2027-01-01', 'Tahun Baru Masehi', 'national'],
] as [$date, $name, $type]) {
    Holiday::create(['date' => $date, 'name' => $name, 'type' => $type]);
}

// --- Karyawan --------------------------------------------------------------------------------------------------
$E = [];
// Status perkawinan dan tanggungan (harus sejalan dengan status PTKP di data gaji).
$civil = ['direktur' => ['K', 2], 'manajer' => ['K', 1], 'sales' => ['K', 0], 'teknisi' => ['K', 2], 'keuangan' => ['K', 1], 'sdm' => ['K', 0]];
$mk = function (string $key, ?User $user, string $name, string $g, string $deptCode, string $title, ?string $managerKey, string $join, array $more = []) use (&$E, $dept, $office, $regular, $civil): Employee {
    $n = count($E) + 1;
    $e = Employee::create([
        'user_id' => $user?->id, 'employee_no' => sprintf('KMS-%04d', $n), 'full_name' => $name, 'gender' => $g,
        'birth_place' => 'Bogor', 'birth_date' => (2000 - ($n * 2 % 17) - 15).'-0'.(($n % 9) + 1).'-1'.($n % 9), 'religion' => 'Islam', 'marital_status' => ($civil[$key] ?? ['TK', 0])[0], 'dependents' => ($civil[$key] ?? ['TK', 0])[1],
        'address' => 'Jl. Contoh Indah No. '.(10 + $n).', Bogor', 'phone' => '0812000000'.sprintf('%02d', $n), 'personal_email' => strtolower(explode(' ', $name)[0]).'@contoh.test',
        'department_id' => $dept[$deptCode]->id, 'job_title' => $title, 'manager_id' => $managerKey ? $E[$managerKey]->id : null, 'employment_status' => 'pkwtt', 'join_date' => $join,
        'work_schedule_id' => $regular->id, 'work_location_id' => $office->id, 'attendance_mode' => 'office',
        'nik' => '320100000000'.sprintf('%04d', $n), 'npwp' => '00.000.000.0-000.'.sprintf('%03d', $n), 'bpjs_kesehatan_no' => '000000000'.sprintf('%04d', $n), 'bpjs_ketenagakerjaan_no' => '110000000'.sprintf('%04d', $n),
        'bank_name' => 'BCA', 'bank_account_no' => '00000'.sprintf('%05d', $n), 'bank_account_name' => $name,
        'emergency_name' => 'Keluarga '.explode(' ', $name)[0], 'emergency_relation' => 'Keluarga', 'emergency_phone' => '0813000000'.sprintf('%02d', $n),
        ...$more,
    ]);

    return $E[$key] = $e->refresh();
};

$mk('direktur', $U['direktur'], 'Bambang Hartono', 'L', 'DIR', 'Direktur Utama', null, '2018-03-01', ['attendance_mode' => 'exempt']);
$mk('manajer', $U['manajer'], 'Ratna Kusumawati', 'P', 'SLS', 'Manajer Operasional', 'direktur', '2019-06-10');
$mk('sales', $U['sales'], 'Dimas Prasetyo', 'L', 'SLS', 'Sales Executive', 'manajer', '2021-02-15', ['attendance_mode' => 'field']);
$mk('teknisi', $U['teknisi'], 'Agus Setiawan', 'L', 'TEK', 'Teknisi Elektromedis Senior', 'manajer', '2020-01-20', ['attendance_mode' => 'field', 'work_schedule_id' => $lapangan->id]);
$mk('teknisi2', $U['teknisi2'], 'Fajar Nugroho', 'L', 'TEK', 'Teknisi Elektromedis', 'manajer', '2023-04-03', ['attendance_mode' => 'field', 'work_schedule_id' => $lapangan->id]);
$mk('gudang', $U['gudang'], 'Wulan Maharani', 'P', 'GDG', 'Staf Gudang dan Pembelian', 'manajer', '2022-08-01');
$mk('keuangan', $U['keuangan'], 'Hendra Gunawan', 'L', 'FIN', 'Staf Keuangan', 'direktur', '2021-05-17');
$mk('sdm', $U['sdm'], 'Lestari Wulandari', 'P', 'HRD', 'Staf SDM dan Umum', 'direktur', '2022-01-10');
$mk('karyawan', $U['karyawan'], 'Rizky Ramadhan', 'L', 'SLS', 'Staf Administrasi Penjualan', 'manajer', '2024-02-05');
// Tanpa akun login: dua karyawan lain (gudang bershift; staf servis).
$mk('gudang2', null, 'Eko Prasetya', 'L', 'GDG', 'Staf Gudang (Shift)', 'manajer', '2024-09-02', ['work_schedule_id' => $shiftPagi->id]);
$mk('admin2', null, 'Putri Anggraini', 'P', 'SLS', 'Admin Penjualan', 'manajer', '2025-03-03', ['employment_status' => 'pkwt', 'contract_end_date' => '2027-03-02']);

foreach ($E as $key => $e) {
    $ID['karyawan_'.$key] = $e->id;
}
$ID['admin_demo_user'] = $U['admin']->id;
