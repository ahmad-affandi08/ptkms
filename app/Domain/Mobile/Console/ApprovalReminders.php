<?php

namespace App\Domain\Mobile\Console;

use App\Domain\Mobile\Http\Controllers\PersetujuanFeed;
use App\Domain\Mobile\Support\Shell;
use App\Models\User;
use App\Support\Bell;
use App\Support\Biz;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/** Setiap pagi hari kerja, ingatkan pemutus yang punya pengajuan menunggu lebih dari 3 hari. Satu pengingat per orang per hari. */
class ApprovalReminders extends Command
{
    public const DAYS = 3;

    protected $signature = 'mobile:remind-approvals';

    protected $description = 'Ingatkan pemutus tentang pengajuan yang sudah menunggu lebih dari 3 hari';

    public function handle(): void
    {
        $today = Biz::today()->toDateString();

        foreach (User::permission(Shell::APPROVER_PERMISSIONS)->where('is_active', true)->get() as $user) {
            $late = PersetujuanFeed::overdue($user, self::DAYS);
            if ($late === 0 || ! Cache::add("mobile.remind.waiting.{$user->id}.$today", true, now()->addDay())) {
                continue;
            }
            Bell::send($user, 'Pengajuan menunggu keputusan', "$late pengajuan sudah menunggu lebih dari ".self::DAYS.' hari. Mohon diputuskan.', route('admin.mobile.persetujuan.index'), 'Putuskan', route('admin.mobile.persetujuan.index', absolute: false));
        }
    }
}
