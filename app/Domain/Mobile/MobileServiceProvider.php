<?php

namespace App\Domain\Mobile;

use App\Admin\DomainProvider;

/**
 * Aplikasi mobile (PWA) untuk karyawan dan teknisi: tampilan ponsel dengan navigasi bawah yang memakai ulang data dan aturan domain lain.
 * Rute di routes.php dan routes/*.php (satu berkas per area); layar di resources/js/pages/admin/m.
 */
class MobileServiceProvider extends DomainProvider
{
    protected function domain(): string
    {
        return 'mobile';
    }
}
