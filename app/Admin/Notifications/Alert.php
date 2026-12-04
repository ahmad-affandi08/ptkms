<?php

namespace App\Admin\Notifications;

use Illuminate\Notifications\Notification;

/** Notifikasi lonceng: disimpan di tabel notifications dengan bentuk {title, body, actions:[{label,url}]} (sama dengan baris lama dari Filament). */
class Alert extends Notification
{
    public function __construct(private string $title, private string $body, private ?string $url = null, private string $label = 'Buka') {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => $this->title, 'body' => $this->body,
            'actions' => $this->url ? [['label' => $this->label, 'url' => $this->url]] : [],
        ];
    }
}
