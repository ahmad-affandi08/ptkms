<?php

namespace App\Filament\Pages;

use App\Filament\Resources\ServiceReportResource;
use Filament\Pages\Dashboard as BaseDashboard;

/** Teknisi tidak punya dasbor; setelah login langsung diarahkan ke laporan yang ditugaskan. */
class Dashboard extends BaseDashboard
{
    public static function shouldRegisterNavigation(): bool
    {
        return ! auth()->user()?->isTechnician();
    }

    public function mount(): void
    {
        if (auth()->user()?->isTechnician()) {
            $this->redirect(ServiceReportResource::getUrl());
        }
    }
}
