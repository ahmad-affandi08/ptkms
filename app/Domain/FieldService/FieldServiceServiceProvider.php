<?php

namespace App\Domain\FieldService;

use App\Admin\DomainProvider;
use App\Domain\FieldService\Models\Partner;
use App\Domain\FieldService\Models\PartnerLocation;
use App\Domain\FieldService\Models\ServiceReport;
use App\Domain\FieldService\Support\Dashboard;
use App\Models\User;

/** Domain Servis lapangan: laporan servis, mitra rumah sakit (peta), dan brand & klien. */
class FieldServiceServiceProvider extends DomainProvider
{
    protected function domain(): string
    {
        return 'field-service';
    }

    /** @return list<array<string, mixed>> */
    public function nav(): array
    {
        return [
            [
                'group' => 'Servis', 'label' => 'Laporan Servis', 'route' => 'admin.field-service.service-reports.index', 'icon' => 'tool',
                'can' => ['servis.kelola', 'servis.kerjakan'], 'sort' => 10,
                // Admin servis melihat yang belum ditugaskan; teknisi melihat yang sedang dikerjakannya.
                'badge' => fn (User $user) => ServiceReport::visibleTo($user)->where('status', $user->isTechnician() ? 'progress' : 'open')->count(),
            ],
            ['group' => 'Konten', 'label' => 'Mitra Rumah Sakit (Peta)', 'route' => 'admin.field-service.partner-locations.index', 'icon' => 'map-pin', 'can' => ['servis.kelola'], 'sort' => 20],
            ['group' => 'Perusahaan', 'label' => 'Brand & Klien', 'route' => 'admin.field-service.partners.index', 'icon' => 'building', 'can' => ['konten.kelola'], 'sort' => 40],
        ];
    }

    public function search(User $user, string $term): array
    {
        return [
            ...($user->canAny(['servis.kelola', 'servis.kerjakan']) ? $this->hits('Laporan Servis', 'tool', ServiceReport::visibleTo($user), ['dispatch_no', 'customer_name', 'device_name', 'serial_number'], $term, fn (ServiceReport $r) => [
                'label' => $r->dispatch_no, 'description' => trim($r->customer_name.' · '.$r->device_name, ' ·'), 'url' => route('admin.field-service.service-reports.show', $r),
            ]) : []),
            ...($user->can('konten.kelola') ? $this->hits('Brand & Klien', 'building', Partner::query(), ['name', 'url'], $term, fn (Partner $p) => [
                'label' => $p->name, 'description' => null, 'url' => route('admin.field-service.partners.edit', $p),
            ]) : []),
        ];
    }

    /** @return array<string, list<array<string, mixed>>> */
    public function stats(User $user): array
    {
        if (! $user->canManageService()) {
            return [];
        }

        $reports = fn () => ServiceReport::visibleTo($user);
        $index = route('admin.field-service.service-reports.index');
        $statusUrl = fn (string $status) => $index.'?'.http_build_query(['filters' => ['status' => $status]]);
        $locations = PartnerLocation::query();

        return [
            'Servis' => [
                ['label' => 'Belum dikerjakan', 'value' => $reports()->where('status', 'open')->count(), 'description' => 'Status Baru, belum ditugaskan', 'color' => 'danger', 'url' => $statusUrl('open')],
                ['label' => 'Sedang dikerjakan', 'value' => $reports()->where('status', 'progress')->count(), 'description' => 'Sedang ditangani teknisi', 'color' => 'warning', 'url' => $statusUrl('progress')],
                [
                    'label' => 'Selesai', 'value' => $reports()->where('status', 'done')->count(), 'color' => 'success', 'url' => $statusUrl('done'),
                    'description' => $reports()->where('status', 'done')->where('completed_at', '>=', now()->startOfWeek())->count().' selesai minggu ini',
                ],
                [
                    'label' => 'Mitra rumah sakit', 'value' => (clone $locations)->count(), 'color' => 'info', 'url' => route('admin.field-service.partner-locations.index'),
                    'description' => (clone $locations)->distinct()->count('province_code').' provinsi · '.(int) (clone $locations)->sum('maintenance_count').' maintenance',
                ],
            ],
            'Laporan terbaru' => array_values($reports()->with('technician:id,name')->latest('updated_at')->limit(8)->get()->map(fn (ServiceReport $r) => [
                'label' => "{$r->dispatch_no} · {$r->customer_name}",
                'value' => ServiceReport::STATUSES[$r->status] ?? $r->status,
                'description' => ($r->technician->name ?? 'Belum ditugaskan').' · '.$r->updated_at?->diffForHumans(),
                'color' => ['open' => 'danger', 'progress' => 'warning', 'done' => 'success'][$r->status] ?? 'gray',
                'url' => route('admin.field-service.service-reports.show', $r->id),
            ])->all()),
        ];
    }

    public function dashboard(User $user): array
    {
        return Dashboard::for($user);
    }

    /** Teknisi hanya mengerjakan laporan, jadi dasbor langsung melompat ke daftar laporannya. */
    public function home(User $user): ?string
    {
        return $user->isTechnician() ? 'admin.field-service.service-reports.index' : null;
    }
}
