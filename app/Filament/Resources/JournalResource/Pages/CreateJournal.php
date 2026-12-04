<?php

namespace App\Filament\Resources\JournalResource\Pages;

use App\Domain\Accounting\Models\Journal;
use App\Filament\Resources\JournalResource;
use DomainException;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class CreateJournal extends CreateRecord
{
    protected static string $resource = JournalResource::class;

    /** Jurnal tidak disimpan lewat form biasa: Journal::record memeriksa keseimbangan, akun aktif, dan tutup buku. */
    protected function handleRecordCreation(array $data): Model
    {
        try {
            return Journal::record(Carbon::parse($data['date']), $data['description'], array_map(
                fn (array $l) => ['account' => (int) $l['account_id'], 'debit' => (float) ($l['debit'] ?? 0), 'credit' => (float) ($l['credit'] ?? 0), 'memo' => $l['memo'] ?? null], $data['lines'],
            ), ['kind' => 'manual']);
        } catch (DomainException $e) {
            Notification::make()->danger()->title('Jurnal ditolak')->body($e->getMessage())->persistent()->send();

            throw ValidationException::withMessages(['data.lines' => $e->getMessage()]);
        }
    }

    protected function getRedirectUrl(): string
    {
        return JournalResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
