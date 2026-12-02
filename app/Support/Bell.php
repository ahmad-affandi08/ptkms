<?php

namespace App\Support;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Throwable;

/** Notifikasi lonceng di panel (lewat antrean). Gagal mengirim tidak boleh membatalkan aksi utamanya. */
final class Bell
{
    public static function send(?User $user, string $title, string $body, ?string $url = null, string $label = 'Buka'): void
    {
        if (! $user) {
            return;
        }

        try {
            $notification = Notification::make()->title($title)->body($body);
            $url && $notification->actions([Action::make('open')->label($label)->url($url)]);
            $user->notify($notification->toDatabase());
        } catch (Throwable $e) {
            report($e);
        }
    }
}
