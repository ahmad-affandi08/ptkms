<?php

namespace App\Filament\Resources\JournalResource\Pages;

use App\Domain\Accounting\Models\Journal;
use App\Filament\Resources\JournalResource;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;

class ViewJournal extends ViewRecord
{
    protected static string $resource = JournalResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $journal = Journal::with('lines')->findOrFail((int) $data['id']);
        $data['lines'] = $journal->lines->map(fn ($l) => ['account_id' => $l->account_id, 'debit' => $l->debit, 'credit' => $l->credit, 'memo' => $l->memo])->all();

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('reverse')->label('Balik jurnal')->icon('heroicon-o-arrow-uturn-left')->color('danger')->schema([TextInput::make('reason')->label('Alasan')->required()])
                ->modalDescription('Dibuat jurnal pembalik bertanggal hari ini; jurnal asli tidak diubah.')
                ->visible(fn (Journal $record) => auth()->user()->can('akuntansi.jurnal') && ! $record->reversal_of_id && ! $record->isReversed() && ! $record->source_type)
                ->action(function (Journal $record, array $data) {
                    try {
                        $reversal = $record->reverse($data['reason'], null, auth()->user());
                    } catch (DomainException $e) {
                        Notification::make()->danger()->title($e->getMessage())->persistent()->send();

                        return null;
                    }

                    return redirect(JournalResource::getUrl('view', ['record' => $reversal]));
                }),
        ];
    }
}
