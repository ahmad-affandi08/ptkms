<?php

namespace App\Domain\Sales\Console;

use App\Filament\Resources\CrmActivityResource;
use App\Domain\Sales\Models\CrmActivity;
use App\Domain\Sales\Models\Quotation;
use App\Models\User;
use App\Support\Bell;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/** Harian: penawaran lewat masa berlaku menjadi kedaluwarsa, dan sales diingatkan tindak lanjut yang jatuh tempo. */
class SalesReminders extends Command
{
    protected $signature = 'sales:remind';

    protected $description = 'Kedaluwarsakan penawaran lama dan ingatkan tindak lanjut pelanggan';

    public function handle(): void
    {
        $this->info(Quotation::expireOverdue().' penawaran kedaluwarsa.');

        $due = CrmActivity::where('follow_up_done', false)->whereDate('next_follow_up', '<=', today())->whereNotNull('user_id')->get()->groupBy('user_id');
        foreach ($due as $userId => $activities) {
            $user = User::find($userId);
            if (! $user?->is_active || ! Cache::add("sales.remind.$userId.".today()->toDateString(), true, now()->addDay())) {
                continue;
            }
            Bell::send($user, 'Tindak lanjut pelanggan', $activities->count().' tindak lanjut jatuh tempo atau terlewat.', CrmActivityResource::getUrl(), 'Lihat');
        }
    }
}
