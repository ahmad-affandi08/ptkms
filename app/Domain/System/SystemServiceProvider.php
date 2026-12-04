<?php

namespace App\Domain\System;

use App\Admin\DomainProvider;
use App\Domain\System\Http\Controllers\ActivityLogController as Log;
use App\Models\User;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;

/** Domain Sistem: pengguna, peran dan hak akses, log audit, dan pengaturan situs. */
class SystemServiceProvider extends DomainProvider
{
    protected function domain(): string
    {
        return 'system';
    }

    /** @return list<array<string, mixed>> */
    public function nav(): array
    {
        return [
            ['group' => 'Sistem', 'label' => 'Pengguna', 'route' => 'admin.system.users.index', 'icon' => 'users', 'can' => ['pengguna.kelola', 'pengguna.kelola-teknisi'], 'sort' => 10],
            ['group' => 'Sistem', 'label' => 'Peran & hak akses', 'route' => 'admin.system.roles.index', 'icon' => 'shield-check', 'can' => ['peran.kelola'], 'sort' => 20],
            ['group' => 'Sistem', 'label' => 'Log audit', 'route' => 'admin.system.activity-log.index', 'icon' => 'clipboard-list', 'can' => ['audit.lihat'], 'sort' => 30],
            ['group' => 'Perusahaan', 'label' => 'Pengaturan Situs', 'route' => 'admin.system.site-settings.index', 'icon' => 'settings', 'can' => ['pengaturan.kelola'], 'sort' => 10],
        ];
    }

    public function dashboard(User $user): array
    {
        if (! $user->can('audit.lihat')) {
            return [];
        }

        return ['tables' => [[
            'title' => 'Aktivitas terakhir', 'url' => route('admin.system.activity-log.index'),
            'columns' => [['key' => 'waktu', 'label' => 'Waktu'], ['key' => 'pelaku', 'label' => 'Pelaku'], ['key' => 'uraian', 'label' => 'Uraian']],
            'rows' => Activity::with('causer')->latest('id')->limit(5)->get()->map(fn (Activity $a) => [
                'waktu' => $a->created_at?->format('d/m/Y H:i'), 'pelaku' => $a->causer?->getAttribute('name') ?? 'Sistem',
                'uraian' => trim((Log::EVENTS[$a->event] ?? $a->event ?? $a->description).' '.($a->subject_type ? (Log::SUBJECTS[$a->subject_type] ?? Str::headline($a->subject_type)).' #'.$a->subject_id : '')),
            ])->all(),
        ]]];
    }
}
