<?php

namespace App\Support;

use App\Admin\Notifications\Alert;
use App\Jobs\SendWebPush;
use App\Models\PushSubscription;
use App\Models\User;
use Throwable;

/** Notifikasi lonceng di panel (tabel notifications). Gagal mengirim tidak boleh membatalkan aksi utamanya. */
final class Bell
{
    /** @param ?string $pushUrl tujuan saat notifikasi push diketuk di ponsel; bawaannya daftar notifikasi di aplikasi mobile */
    public static function send(?User $user, string $title, string $body, ?string $url = null, string $label = 'Buka', ?string $pushUrl = null): void
    {
        if (! $user) {
            return;
        }

        try {
            $user->notify(new Alert($title, $body, $url, $label));
            PushSubscription::where('user_id', $user->id)->exists()
                && SendWebPush::dispatch($user->id, $title, $body, $pushUrl ?? route('admin.mobile.notifikasi', absolute: false));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
