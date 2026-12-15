<?php

namespace App\Domain\Mobile\Http\Controllers;

use App\Domain\Hr\Models\AttendanceCorrection;
use App\Domain\Hr\Models\BusinessTrip;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\EmployeeLoan;
use App\Domain\Hr\Models\ExpenseClaim;
use App\Domain\Hr\Models\LeaveRequest;
use App\Domain\Hr\Models\OvertimeRequest;
use App\Support\Biz;
use App\Support\Money;
use Illuminate\Support\Collection;

/** Daftar gabungan pengajuan milik satu karyawan (cuti, lembur, koreksi absen, perjalanan dinas, klaim biaya) dengan label status yang seragam. */
final class AjuanFeed
{
    public const KINDS = ['leave', 'overtime', 'correction', 'trip', 'claim', 'loan'];

    public const PAGE = 40;

    public const MAX = 200;

    /** status → [label, warna] */
    private const BADGES = [
        'pending' => ['Menunggu', 'amber'], 'approved' => ['Disetujui', 'green'], 'rejected' => ['Ditolak', 'red'], 'cancelled' => ['Dibatalkan', 'gray'],
        'draft' => ['Draf', 'gray'], 'running' => ['Berjalan', 'blue'], 'report' => ['Perlu laporan', 'amber'], 'review' => ['Diperiksa', 'amber'], 'done' => ['Selesai', 'green'],
    ];

    /** @return array{label: string, tone: string} */
    public static function badge(string $status): array
    {
        [$label, $tone] = self::BADGES[$status];

        return ['label' => $label, 'tone' => $tone];
    }

    /** Status seragam pinjaman: disetujui yang sudah lunas "selesai", yang menunggu dicairkan atau dicicil "berjalan". */
    public static function loanStatus(EmployeeLoan $l): string
    {
        return match ($l->stage()) {
            'settled' => 'done', 'running', 'disbursing' => 'running', default => $l->status,
        };
    }

    /** Status seragam cuti: dua tahap menunggu (atasan, SDM) sama-sama "menunggu". */
    public static function leaveStatus(LeaveRequest $r): string
    {
        return str_starts_with($r->status, 'pending') ? 'pending' : $r->status;
    }

    /**
     * Tahap hidup perjalanan dinas: draft, pending, rejected, cancelled, upcoming (disetujui, belum berangkat), running, report (pulang, belum
     * ada pertanggungjawaban terkirim), review (menunggu Keuangan), done. Dipakai chip daftar dan tahapan di halaman dinas.
     */
    public static function tripPhase(BusinessTrip $t): string
    {
        $today = Biz::today();

        return match (true) {
            $t->status === 'approved' && $t->settlement_status === 'approved' => 'done',
            $t->status === 'approved' && $t->settlement_status === 'submitted' => 'review',
            $t->status === 'approved' && $today->gt($t->return_on) => 'report',
            $t->status === 'approved' && $today->gte($t->depart_on) => 'running',
            $t->status === 'approved' => 'upcoming',
            default => str_starts_with($t->status, 'pending') ? 'pending' : $t->status,
        };
    }

    /** @return array{label: string, tone: string} */
    public static function tripBadge(BusinessTrip $t): array
    {
        $phase = self::tripPhase($t);

        return $phase === 'upcoming' ? self::badge('approved') : self::badge($phase);
    }

    /**
     * Pengajuan terbaru, paling banyak `$limit`; `more` bila masih ada yang lebih lama. Tiap jenis diambil `$limit + 1` baris teratas,
     * yang pasti mencakup bagiannya dalam urutan gabungan.
     *
     * @param  'all'|'leave'|'overtime'|'correction'|'trip'|'claim'|'loan'  $kind
     * @return array{items: list<array<string, mixed>>, more: bool}
     */
    public static function for(Employee $employee, string $kind, int $limit): array
    {
        $take = $limit + 1;
        $want = fn (string $k) => $kind === 'all' || $kind === $k;
        /** @var Collection<int, array<string, mixed>> $rows */
        $rows = new Collection;

        $want('leave') && $rows = $rows->concat(LeaveRequest::where('employee_id', $employee->id)->with('type')->latest('id')->limit($take)->get()->map(fn (LeaveRequest $r) => [
            'at' => $r->created_at, 'key' => "leave-$r->id", 'kind' => 'leave', 'title' => $r->type->name, 'from' => $r->start_date->toDateString(), 'to' => $r->end_date->toDateString(),
            'detail' => self::num($r->days).' hari', 'note' => $r->reason, 'status' => self::leaveStatus($r),
            'url' => route('admin.mobile.ajuan.show', ['leave', $r->id]),
        ]));
        $want('overtime') && $rows = $rows->concat(OvertimeRequest::where('employee_id', $employee->id)->latest('id')->limit($take)->get()->map(fn (OvertimeRequest $r) => [
            'at' => $r->created_at, 'key' => "overtime-$r->id", 'kind' => 'overtime', 'title' => 'Lembur', 'from' => $r->date->toDateString(), 'to' => null,
            'detail' => self::num($r->hours).' jam', 'note' => $r->reason, 'status' => $r->status, 'url' => route('admin.mobile.ajuan.show', ['overtime', $r->id]),
        ]));
        $want('correction') && $rows = $rows->concat(AttendanceCorrection::where('employee_id', $employee->id)->latest('id')->limit($take)->get()->map(fn (AttendanceCorrection $r) => [
            'at' => $r->created_at, 'key' => "correction-$r->id", 'kind' => 'correction', 'title' => 'Koreksi absensi', 'from' => $r->date->toDateString(), 'to' => null,
            'detail' => null, 'note' => $r->reason, 'status' => $r->status, 'url' => route('admin.mobile.ajuan.show', ['correction', $r->id]),
        ]));
        $want('claim') && $rows = $rows->concat(ExpenseClaim::where('employee_id', $employee->id)->latest('id')->limit($take)->get()->map(fn (ExpenseClaim $c) => [
            'at' => $c->created_at, 'key' => "claim-$c->id", 'kind' => 'claim', 'title' => 'Klaim '.mb_strtolower($c->categoryLabel()), 'from' => $c->spent_on->toDateString(), 'to' => null,
            'detail' => Money::rp($c->amount), 'note' => $c->description, 'status' => $c->status, 'url' => route('admin.mobile.ajuan.show', ['claim', $c->id]),
        ]));
        $want('loan') && $rows = $rows->concat(EmployeeLoan::where('employee_id', $employee->id)->latest('id')->limit($take)->get()->map(fn (EmployeeLoan $l) => [
            'at' => $l->created_at, 'key' => "loan-$l->id", 'kind' => 'loan', 'title' => 'Pinjaman '.Money::rp($l->amount), 'from' => $l->created_at->toDateString(), 'to' => null,
            'detail' => $l->installments.' cicilan', 'note' => $l->reason, 'status' => self::loanStatus($l), 'url' => route('admin.mobile.ajuan.show', ['loan', $l->id]),
        ]));
        $want('trip') && $rows = $rows->concat(BusinessTrip::where('employee_id', $employee->id)->with('days')->latest('id')->limit($take)->get()->map(fn (BusinessTrip $t) => [
            'at' => $t->created_at, 'key' => "trip-$t->id", 'kind' => 'trip', 'title' => 'Dinas ke '.($t->days->pluck('city')->map(fn ($c) => trim((string) $c))->filter()->unique()->implode(', ') ?: '-'),
            'from' => $t->depart_on->toDateString(), 'to' => $t->return_on->toDateString(), 'detail' => BusinessTrip::spanDays($t->depart_on, $t->return_on).' hari', 'note' => null,
            'status' => self::tripPhase($t), 'url' => route('admin.mobile.dinas.show', $t),
        ]));

        $sorted = $rows->sortByDesc(fn (array $r) => $r['at']?->getTimestamp() ?? 0)->values();

        return [
            'items' => array_values($sorted->take($limit)->map(function (array $r) {
                $status = $r['status'] === 'upcoming' ? 'approved' : $r['status'];
                unset($r['at']);

                return [...$r, 'status' => $status, ...self::badge($status)];
            })->all()),
            'more' => $sorted->count() > $limit,
        ];
    }

    /** Angka gaya Indonesia: 3 → "3", 2.5 → "2,5". */
    public static function num(float|int $n): string
    {
        return rtrim(rtrim(number_format((float) $n, 2, ',', ''), '0'), ',');
    }
}
