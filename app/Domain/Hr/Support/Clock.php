<?php

namespace App\Domain\Hr\Support;

use App\Domain\FieldService\Support\ServiceReportPdf;
use App\Domain\Hr\Models\Attendance;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\LeaveRequest;
use DomainException;
use Illuminate\Support\Carbon;

/**
 * Absen masuk dan pulang. Jam yang dipakai selalu jam server, bukan jam HP; lokasi dicek terhadap radius lokasi kerja
 * (tipe Kantor), atau hanya dicatat (tipe Lapangan). Akurasi GPS dicatat; pemalsuan lokasi tidak bisa dideteksi penuh,
 * jadi foto selfie, jarak, dan akurasi disimpan sebagai bukti yang bisa ditinjau SDM.
 */
final class Clock
{
    /** Absen masuk yang belum pulang tetap dianggap berjalan selama sekian jam (shift malam); lewat itu dianggap lupa pulang. */
    private const OPEN_HOURS = 20;

    /** Toleransi atas akurasi GPS: titik sebenarnya bisa sejauh akurasi dari titik terbaca, tapi paling banyak ini (meter). */
    private const MAX_FORGIVEN_METERS = 50;

    public static function timezone(Employee $employee): string
    {
        // Memakai relasi yang sudah dimuat bila ada: memanggil ini per karyawan di daftar tidak lagi menjalankan satu query per orang.
        $zone = $employee->relationLoaded('location') ? $employee->location?->timezone : $employee->location()->value('timezone');

        return $zone ?? 'Asia/Jakarta';
    }

    public static function today(Employee $employee): Carbon
    {
        return Carbon::now(self::timezone($employee))->startOfDay();
    }

    public static function todayRecord(Employee $employee): ?Attendance
    {
        return Attendance::where('employee_id', $employee->id)->whereDate('date', self::today($employee)->toDateString())->first();
    }

    /** Catatan yang sedang berjalan: hari ini, atau kemarin yang belum pulang (shift malam, pulang lewat tengah malam). */
    public static function current(Employee $employee): ?Attendance
    {
        return self::openRecord($employee) ?? self::todayRecord($employee);
    }

    private static function openRecord(Employee $employee): ?Attendance
    {
        return Attendance::where('employee_id', $employee->id)->whereNotNull('clock_in_at')->whereNull('clock_out_at')
            ->where('clock_in_at', '>=', now()->subHours(self::OPEN_HOURS))->latest('clock_in_at')->first();
    }

    public static function in(Employee $employee, ?float $lat, ?float $lng, ?int $accuracy, ?string $photo = null, ?string $note = null): Attendance
    {
        [$distance] = self::check($employee, $lat, $lng, $accuracy, $photo, $note);
        $day = self::today($employee);

        self::todayRecord($employee)?->clock_in_at && throw new DomainException('Anda sudah absen masuk hari ini.');
        ($open = self::openRecord($employee)) && throw new DomainException('Absen pulang untuk '.$open->date->translatedFormat('d M').' belum dilakukan. Absen pulang dulu, atau ajukan koreksi absen bila sudah lewat.');
        LeaveRequest::where('employee_id', $employee->id)->where('status', 'approved')->whereDate('start_date', '<=', $day)->whereDate('end_date', '>=', $day)->exists()
            && throw new DomainException('Hari ini Anda sedang cuti. Batalkan cuti dulu bila ingin masuk kerja.');

        $schedule = $employee->scheduleOn($day);
        $attendance = Attendance::create([
            'employee_id' => $employee->id, 'date' => $day->toDateString(), 'timezone' => self::timezone($employee), 'clock_in_at' => now(),
            'in_latitude' => $lat, 'in_longitude' => $lng, 'in_accuracy_m' => $accuracy, 'in_distance_m' => $distance,
            'scheduled_start' => $schedule?->start_time, 'scheduled_end' => $schedule?->end_time, 'break_minutes' => $schedule->break_minutes ?? 0,
            'tolerance_minutes' => $schedule->late_tolerance_minutes ?? 0, 'mode' => $employee->attendance_mode, 'source' => 'self', 'note' => $note,
        ]);
        $attendance->recalculate();
        $attendance->save();
        self::keepPhoto($attendance, 'in_photo', $photo);

        return $attendance;
    }

    public static function out(Employee $employee, ?float $lat, ?float $lng, ?int $accuracy, ?string $photo = null): Attendance
    {
        [$distance] = self::check($employee, $lat, $lng, $accuracy, $photo, null, requireNote: false);
        $attendance = self::current($employee);

        (! $attendance || ! $attendance->clock_in_at) && throw new DomainException('Anda belum absen masuk hari ini.');
        $attendance->clock_out_at && throw new DomainException('Anda sudah absen pulang hari ini.');

        $attendance->fill(['clock_out_at' => now(), 'out_latitude' => $lat, 'out_longitude' => $lng, 'out_accuracy_m' => $accuracy, 'out_distance_m' => $distance]);
        $attendance->recalculate();
        $attendance->save();
        self::keepPhoto($attendance, 'out_photo', $photo);

        return $attendance;
    }

    /** @return array{0: int|null} jarak ke lokasi kerja dalam meter bila lokasinya diketahui */
    private static function check(Employee $employee, ?float $lat, ?float $lng, ?int $accuracy, ?string $photo, ?string $note, bool $requireNote = false): array
    {
        $employee->status !== 'active' && throw new DomainException('Karyawan tidak aktif.');
        $employee->attendance_mode === 'exempt' && throw new DomainException('Anda tidak diwajibkan absen.');
        ($lat === null || $lng === null) && throw new DomainException('Lokasi belum terbaca. Izinkan akses lokasi di browser lalu coba lagi.');
        $accuracy !== null && $accuracy > (int) HrSettings::get('max_accuracy_m') && throw new DomainException("Sinyal GPS kurang akurat (±{$accuracy} m). Pindah ke tempat terbuka lalu coba lagi.");
        HrSettings::get('require_selfie') && blank($photo) && throw new DomainException('Foto selfie wajib dilampirkan.');

        $location = $employee->location;
        $distance = $location ? Geo::distanceMeters($lat, $lng, $location->latitude, $location->longitude) : null;

        if ($employee->attendance_mode === 'office') {
            ! $location && throw new DomainException('Lokasi kerja Anda belum diatur. Hubungi SDM.');
            ($distance - min($accuracy ?? 0, self::MAX_FORGIVEN_METERS)) > $location->radius_m && throw new DomainException("Anda berada {$distance} m dari {$location->name}; absen hanya bisa dalam radius {$location->radius_m} m.");
        }

        return [$distance];
    }

    private static function keepPhoto(Attendance $attendance, string $collection, ?string $photo): void
    {
        if (blank($photo)) {
            return;
        }

        // Selfie dikecilkan: HP menghasilkan 5-12 MB, cukup 800 px untuk bukti kehadiran.
        $attendance->addMediaFromString(ServiceReportPdf::thumbnail($photo, 800) ?? $photo)->usingFileName("{$collection}.jpg")->toMediaCollection($collection);
    }
}
