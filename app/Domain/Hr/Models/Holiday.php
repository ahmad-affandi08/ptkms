<?php

namespace App\Domain\Hr\Models;

use App\Domain\Hr\Support\LeaveLedger;
use App\Models\Concerns\Audited;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property CarbonInterface $date
 */
class Holiday extends Model
{
    use Audited;

    public const TYPES = ['national' => 'Libur nasional', 'collective' => 'Cuti bersama', 'company' => 'Libur perusahaan'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    /**
     * Daftar tempelan, satu per baris: "2027-03-10; Hari Raya Idul Fitri 1448 H; nasional" (jenis: nasional, bersama, perusahaan; kosong = nasional).
     *
     * @return array{0: list<array{date: string, name: string, type: string}>, 1: list<string>} baris yang valid dan pesan untuk baris yang gagal
     */
    public static function parse(string $text): array
    {
        $types = ['nasional' => 'national', 'national' => 'national', 'bersama' => 'collective', 'cuti bersama' => 'collective', 'collective' => 'collective', 'perusahaan' => 'company', 'company' => 'company'];
        $rows = [];
        $errors = [];
        foreach (preg_split('/\R/', trim($text)) ?: [] as $i => $line) {
            if (trim($line) === '') {
                continue;
            }
            [$date, $name, $type] = array_pad(array_map('trim', preg_split('/[;\t|]/', $line) ?: []), 3, '');
            $valid = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4));
            $type = $types[mb_strtolower($type)] ?? ($type === '' ? 'national' : null);
            if (! $valid || $name === '' || ! $type) {
                $errors[] = 'Baris '.($i + 1).': "'.$line.'" (format: 2027-03-10; Nama; nasional/bersama/perusahaan)';

                continue;
            }
            $rows[] = ['date' => $date, 'name' => $name, 'type' => $type];
        }

        return [$rows, $errors];
    }

    /**
     * Memotong 1 hari cuti tahunan dari tiap karyawan aktif yang sudah punya saldo (praktik cuti bersama untuk swasta; keputusan
     * perusahaan). Aman diulang: satu pemotongan per karyawan per hari libur.
     *
     * @return array{applied: int, skipped: int}
     */
    public function deductAnnualLeave(): array
    {
        $type = LeaveLedger::annualType();
        $applied = 0;
        $skipped = 0;
        foreach (Employee::active()->get() as $employee) {
            LeaveLedger::ensureGranted($employee, $this->date);
            if (LeaveBalance::where('employee_id', $employee->id)->where('holiday_id', $this->id)->exists()) {
                continue;
            }
            if (! $type || LeaveLedger::balance($employee, $type, $this->date) < 1) {
                $skipped++;

                continue;
            }
            LeaveBalance::create(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'kind' => 'usage', 'days' => -1, 'effective_date' => $this->date, 'holiday_id' => $this->id, 'note' => "Cuti bersama: {$this->name}"]);
            $applied++;
        }

        return ['applied' => $applied, 'skipped' => $skipped];
    }

    /** @return array<string, string> tanggal (Y-m-d) => nama libur, untuk rentang tanggal */
    public static function between(CarbonInterface $from, CarbonInterface $to): array
    {
        return static::whereBetween('date', [$from->toDateString(), $to->toDateString()])->pluck('name', 'date')
            ->mapWithKeys(fn ($name, $date) => [Carbon::parse($date)->toDateString() => $name])->all();
    }
}
