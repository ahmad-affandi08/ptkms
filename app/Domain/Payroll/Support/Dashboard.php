<?php

namespace App\Domain\Payroll\Support;

use App\Domain\Payroll\Models\PayrollRun;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Isi dasbor penggajian (kontrak: docs/ARCHITECTURE.md 4.9): antrean persetujuan, periode belum dihitung, dan periode terakhir. */
final class Dashboard
{
    /** @return array{tasks?: list<array<string, mixed>>, tables?: list<array<string, mixed>>} */
    public static function for(User $user): array
    {
        $out = ['tasks' => [], 'tables' => []];

        if ($user->can('gaji.setujui')) {
            // Periode yang dibuat sendiri tidak boleh disetujui sendiri.
            $out['tasks'][] = self::task('Periode gaji menunggu persetujuan Anda', PayrollRun::where('status', 'calculated')->where(fn ($q) => $q->whereNull('created_by')->orWhere('created_by', '!=', $user->id)), 'warn', $user);
        }
        if ($user->can('gaji.kelola')) {
            $out['tasks'][] = self::task('Periode gaji belum dihitung', PayrollRun::where('status', 'draft'), 'info', $user);
        }
        $out['tasks'] = array_values(array_filter($out['tasks']));

        if ($user->can('gaji.lihat')) {
            $out['tables'][] = self::latest();
        }

        return array_filter($out);
    }

    /**
     * @param  Builder<PayrollRun>  $runs
     * @return array<string, mixed>|null
     */
    private static function task(string $label, $runs, string $tone, User $user): ?array
    {
        $found = $runs->selectRaw('COUNT(*) as n, MIN(id) as id')->first();
        $count = (int) $found->getAttribute('n');
        if ($count === 0) {
            return null;
        }
        // Satu periode: langsung ke periodenya (bila boleh melihat); lebih dari satu: ke daftar.
        $url = match (true) {
            ! $user->can('gaji.lihat') => route('admin.dashboard'),
            $count === 1 => route('admin.payroll.runs.show', (int) $found->getAttribute('id')),
            default => route('admin.payroll.runs.index'),
        };

        return ['label' => $label, 'count' => $count, 'url' => $url, 'tone' => $tone];
    }

    /** @return array<string, mixed> */
    private static function latest(): array
    {
        $rows = PayrollRun::orderByDesc('year')->orderByDesc('month')->limit(5)->get()->map(fn (PayrollRun $r) => [
            'period' => $r->title, 'status' => PayrollRun::STATUSES[$r->status] ?? $r->status, 'employees' => $r->employee_count, 'net' => (float) $r->total_net,
            'url' => route('admin.payroll.runs.show', $r),
        ]);

        return [
            'title' => 'Periode gaji terakhir', 'url' => route('admin.payroll.runs.index'),
            'columns' => [['key' => 'period', 'label' => 'Periode'], ['key' => 'status', 'label' => 'Status'], ['key' => 'employees', 'label' => 'Karyawan', 'align' => 'right'], ['key' => 'net', 'label' => 'Gaji bersih', 'align' => 'right', 'money' => true]],
            'rows' => $rows->all(),
        ];
    }
}
