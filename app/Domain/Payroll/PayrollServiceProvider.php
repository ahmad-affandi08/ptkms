<?php

namespace App\Domain\Payroll;

use App\Admin\DomainProvider;
use App\Domain\Payroll\Models\PayrollRun;
use App\Domain\Payroll\Models\Payslip;
use App\Domain\Payroll\Support\Dashboard;
use App\Models\User;
use Illuminate\Support\Facades\Route;

class PayrollServiceProvider extends DomainProvider
{
    protected function domain(): string
    {
        return 'payroll';
    }

    public function boot(): void
    {
        parent::boot();

        $user = fn () => request()->user() ?? abort(403);
        Route::bind('run', fn (string $id) => PayrollRun::findOrFail($id));
        // Karyawan hanya menemukan slipnya sendiri yang periodenya sudah disetujui; yang lain 404.
        Route::bind('payslip', fn (string $id) => Payslip::visibleTo($user())->findOrFail($id));
    }

    public function nav(): array
    {
        $me = request()->user()?->employee;
        $item = fn (string $label, string $route, string $icon, int $sort, array $can): array => [
            'group' => 'Penggajian', 'label' => $label, 'route' => $route, 'icon' => $icon, 'can' => $can, 'sort' => $sort,
        ];

        return [
            $item('Periode Gaji', 'admin.payroll.runs.index', 'wallet', 1, ['gaji.lihat']),
            $item('Gaji Karyawan', 'admin.payroll.compensations.index', 'users', 2, ['gaji.lihat']),
            ...($me?->status === 'active' ? [$item('Slip Gaji Saya', 'admin.payroll.my-payslips.index', 'receipt', 3, [])] : []),
            $item('Laporan PPh 21 & BPJS', 'admin.payroll.reports.pph21', 'report-money', 4, ['gaji.lihat']),
            $item('Komponen Gaji', 'admin.payroll.components.index', 'list-details', 5, ['gaji.kelola']),
            $item('Aturan Penggajian', 'admin.payroll.settings.edit', 'settings', 6, ['gaji.pengaturan']),
        ];
    }

    public function dashboard(User $user): array
    {
        return Dashboard::for($user);
    }
}
