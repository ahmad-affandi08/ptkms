<?php

namespace App\Domain\System;

use App\Admin\DomainProvider;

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
}
