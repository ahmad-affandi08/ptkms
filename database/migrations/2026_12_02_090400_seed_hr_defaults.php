<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Jenis cuti bawaan menurut UU 13/2003 (diubah UU 6/2023) dan PP 35/2021; semuanya bisa diubah dari dashboard. */
    private const LEAVE_TYPES = [
        // code, name, paid, uses_balance, max_days, calendar, attachment_after_days, gender, active, basis
        ['ANNUAL', 'Cuti Tahunan', true, true, null, false, null, null, true, '12 hari kerja setelah bekerja 12 bulan terus-menerus (UU 13/2003 Pasal 79, diubah UU 6/2023)'],
        ['SICK', 'Sakit', true, false, null, false, 1, null, true, 'Upah tetap dibayar; surat dokter bila lebih dari 1 hari (UU 13/2003 Pasal 93; PP 35/2021 Pasal 40)'],
        ['UNPAID', 'Izin Tidak Berbayar', false, false, null, false, null, null, true, 'Izin atas permintaan pekerja; upah tidak dibayar'],
        ['MARRIAGE', 'Menikah', true, false, 3, false, null, null, true, 'UU 13/2003 Pasal 93 ayat (4) huruf a; PP 35/2021 Pasal 40'],
        ['CHILD_MARRIAGE', 'Menikahkan Anak', true, false, 2, false, null, null, true, 'UU 13/2003 Pasal 93 ayat (4) huruf b'],
        ['CIRCUMCISION', 'Mengkhitankan Anak', true, false, 2, false, null, null, true, 'UU 13/2003 Pasal 93 ayat (4) huruf c'],
        ['BAPTISM', 'Membaptiskan Anak', true, false, 2, false, null, null, true, 'UU 13/2003 Pasal 93 ayat (4) huruf d'],
        ['SPOUSE_BIRTH', 'Istri Melahirkan/Keguguran', true, false, 2, false, null, 'L', true, 'UU 13/2003 Pasal 93 ayat (4) huruf e'],
        ['DEATH_FAMILY', 'Keluarga Inti Meninggal', true, false, 2, false, null, null, true, 'Suami/istri, orang tua/mertua, anak/menantu (UU 13/2003 Pasal 93 ayat (4) huruf f)'],
        ['DEATH_HOUSEHOLD', 'Anggota Keluarga Serumah Meninggal', true, false, 1, false, null, null, true, 'UU 13/2003 Pasal 93 ayat (4) huruf g'],
        ['MATERNITY', 'Melahirkan', true, false, 90, true, null, 'P', true, '1,5 bulan sebelum dan 1,5 bulan sesudah melahirkan (UU 13/2003 Pasal 82); UU 4/2024 paling singkat 3 bulan'],
        ['MISCARRIAGE', 'Keguguran', true, false, 45, true, null, 'P', true, '1,5 bulan atau sesuai surat dokter (UU 13/2003 Pasal 82 ayat 2)'],
        ['MENSTRUAL', 'Haid', true, false, 2, false, null, 'P', false, 'Dinonaktifkan; aktifkan bila diatur dalam peraturan perusahaan atau PKB (UU 13/2003 Pasal 81)'],
    ];

    public function up(): void
    {
        $now = now();

        foreach (self::LEAVE_TYPES as $i => [$code, $name, $paid, $balance, $max, $calendar, $attach, $gender, $active, $basis]) {
            DB::table('leave_types')->insert([
                'code' => $code, 'name' => $name, 'is_paid' => $paid, 'uses_balance' => $balance, 'max_days' => $max,
                'counts_calendar_days' => $calendar, 'attachment_after_days' => $attach, 'gender' => $gender, 'basis' => $basis,
                'is_active' => $active, 'sort' => $i + 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        // 40 jam seminggu (UU 13/2003 Pasal 77): 5 hari x 8 jam kerja, istirahat 1 jam.
        $scheduleId = DB::table('work_schedules')->insertGetId([
            'name' => 'Kantor (Senin–Jumat)', 'work_days' => json_encode([1, 2, 3, 4, 5]), 'start_time' => '08:00:00', 'end_time' => '17:00:00',
            'break_minutes' => 60, 'late_tolerance_minutes' => 0, 'is_default' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);

        // Akun yang sudah ada menjadi karyawan; tanggal masuk dan statusnya diisi SDM (sengaja dikosongkan, tidak ditebak).
        $teknisi = DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'Teknisi')->where('model_type', 'App\\Models\\User')->pluck('model_id')->all();

        foreach (DB::table('users')->orderBy('id')->get(['id', 'name']) as $user) {
            DB::table('employees')->insert([
                'user_id' => $user->id, 'employee_no' => 'KMS-'.str_pad((string) $user->id, 4, '0', STR_PAD_LEFT), 'full_name' => $user->name,
                'work_schedule_id' => $scheduleId, 'attendance_mode' => in_array($user->id, $teknisi, true) ? 'field' : 'office',
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('employees')->delete();
        DB::table('work_schedules')->delete();
        DB::table('leave_types')->delete();
    }
};
