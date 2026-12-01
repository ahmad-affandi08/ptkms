<?php

namespace App\Console\Commands;

use App\Support\Access;
use Illuminate\Console\Command;

class SyncAccess extends Command
{
    protected $signature = 'access:sync';

    protected $description = 'Selaraskan hak akses dengan katalog di kode (izin baru ditambah; peran yang sudah diatur di dashboard tidak ditimpa)';

    public function handle(): void
    {
        Access::sync();
        $this->info('Hak akses disinkronkan.');
    }
}
