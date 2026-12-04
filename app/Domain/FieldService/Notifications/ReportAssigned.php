<?php

namespace App\Domain\FieldService\Notifications;

use App\Filament\Resources\ServiceReportResource;
use App\Domain\FieldService\Models\ServiceReport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ReportAssigned extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public ServiceReport $report) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $r = $this->report;

        return (new MailMessage)
            ->subject("Penugasan servis {$r->dispatch_no}")
            ->line("Anda ditugaskan ke laporan servis {$r->dispatch_no}.")
            ->line("Pelanggan: {$r->customer_name}".($r->customer_address ? " · {$r->customer_address}" : ''))
            ->line("Alat: {$r->device_name}".($r->serial_number ? " (SN {$r->serial_number})" : ''))
            ->line("Keluhan: {$r->complaint}")
            ->action('Buka laporan', ServiceReportResource::getUrl('edit', ['record' => $r]));
    }
}
