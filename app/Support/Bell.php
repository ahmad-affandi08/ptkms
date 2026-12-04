<?php

namespace App\Support;

use App\Admin\Notifications\Alert;
use App\Models\User;
use Throwable;

/** Notifikasi lonceng di panel (tabel notifications). Gagal mengirim tidak boleh membatalkan aksi utamanya. */
final class Bell
{
    public static function send(?User $user, string $title, string $body, ?string $url = null, string $label = 'Buka'): void
    {
        if (! $user) {
            return;
        }

        try {
            $user->notify(new Alert($title, $body, $url, $label));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
