<?php

namespace App\Filament\Resources;

use App\Domain\Sales\Models\Invoice;
use App\Filament\Resources\InvoiceResource\Pages\ListInvoices;
use App\Filament\Resources\InvoiceResource\Pages\ViewInvoice;
use App\Filament\Resources\InvoiceResource\RelationManagers\PaymentsRelationManager;
use App\Models\User;
use App\Support\Money;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Faktur dibuat dari surat jalan yang sudah terkirim (Surat Jalan › Buat faktur). */
class InvoiceResource extends Resource
{
    protected static ?string $model = Invoice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Piutang';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'Faktur Penjualan';

    protected static ?string $pluralModelLabel = 'Faktur Penjualan';

    protected static ?string $recordTitleAttribute = 'number';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->canAny(['faktur.kelola', 'penjualan.lihat-semua', 'penjualan.lihat-tim']);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    /** Sales melihat faktur pesanannya (untuk menagih); keuangan melihat semuanya. */
    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();
        $ids = $user->can('faktur.kelola') ? null : $user->ownerIdsFor('penjualan.lihat-semua');

        return parent::getEloquentQuery()->when($ids !== null, fn (Builder $q) => $q->whereHas('order', fn ($o) => $o->whereIn('owner_id', $ids)));
    }

    public static function getNavigationBadge(): ?string
    {
        $ids = auth()->user()->can('faktur.kelola') ? null : auth()->user()->ownerIdsFor('penjualan.lihat-semua');
        $count = Invoice::open()->whereDate('due_date', '<', today())->when($ids !== null, fn ($q) => $q->whereHas('order', fn ($o) => $o->whereIn('owner_id', $ids)))->count();

        return $count ? (string) $count : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            Placeholder::make('customer')->label('Pelanggan')->content(fn (?Invoice $record) => $record?->customer->name),
            Placeholder::make('order')->label('Pesanan / surat jalan')->content(fn (?Invoice $record) => collect([$record?->order?->number, $record?->delivery?->number])->filter()->implode(' · ') ?: '—'),
            TextInput::make('tax_invoice_no')->label('No. faktur pajak')->helperText('Diisi manual dari e-Faktur/Coretax.'),
            Placeholder::make('dates')->label('Tanggal / jatuh tempo')->content(fn (?Invoice $record) => $record ? $record->invoice_date->translatedFormat('d M Y').' / '.$record->due_date->translatedFormat('d M Y') : '—'),
            Repeater::make('lines')->relationship()->label('Rincian')->columnSpanFull()->addable(false)->deletable(false)->reorderable(false)->columns(['default' => 2, 'sm' => 5])->schema([
                TextInput::make('description')->label('Deskripsi')->columnSpan(['default' => 2, 'sm' => 2]),
                TextInput::make('qty')->label('Jumlah'),
                TextInput::make('unit_price')->label('Harga satuan'),
                TextInput::make('line_total')->label('Jumlah (setelah diskon)'),
            ])->disabled(),
            Placeholder::make('totals')->label('Total')->columnSpanFull()->content(fn (?Invoice $record) => $record
                ? 'Subtotal '.Money::rp($record->subtotal).' · diskon '.Money::rp($record->discount_total).' · PPN '.Money::rp($record->tax_total).' · TOTAL '.Money::rp($record->total).' · dibayar '.Money::rp($record->paid_total).' · sisa '.Money::rp($record->outstanding()) : '—'),
            Textarea::make('notes')->label('Catatan')->rows(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('customer'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label('Nomor')->searchable(),
                TextColumn::make('customer.name')->label('Pelanggan')->searchable(),
                TextColumn::make('invoice_date')->label('Tanggal')->date('d M Y')->sortable(),
                TextColumn::make('due_date')->label('Jatuh tempo')->date('d M Y')->sortable(),
                TextColumn::make('total')->label('Total')->formatStateUsing(fn ($state) => Money::rp($state))->alignEnd(),
                TextColumn::make('paid_total')->label('Sisa')->state(fn (Invoice $r) => $r->outstanding())->formatStateUsing(fn ($state) => $state > 0 ? Money::rp($state) : '—')->alignEnd(),
                TextColumn::make('payment_status')->label('Status')->badge()->state(fn (Invoice $r) => $r->paymentStatus())
                    ->color(fn ($state) => match ($state) {
                        'paid' => 'success', 'overdue' => 'danger', 'partial' => 'warning', 'void' => 'gray', default => 'info'
                    })
                    ->formatStateUsing(fn ($state) => ['unpaid' => 'Belum dibayar', 'partial' => 'Dibayar sebagian', 'paid' => 'Lunas', 'overdue' => 'Lewat jatuh tempo', 'void' => 'Dibatalkan'][$state]),
            ])
            ->filters([
                Filter::make('open')->label('Belum lunas')->toggle()->default()->query(fn (Builder $query) => $query->where('status', 'issued')->whereColumn('paid_total', '<', 'total')),
                Filter::make('overdue')->label('Lewat jatuh tempo')->toggle()->query(fn (Builder $query) => $query->where('status', 'issued')->whereColumn('paid_total', '<', 'total')->whereDate('due_date', '<', today())),
                SelectFilter::make('customer_id')->label('Pelanggan')->searchable()->relationship('customer', 'name'),
            ])
            ->recordActions([ViewAction::make()]);
    }

    /** @return list<Action> */
    public static function actions(): array
    {
        return [
            Action::make('pdf')->label('PDF')->icon('heroicon-o-printer')->color('gray')->url(fn (Invoice $r) => route('documents.pdf', ['type' => 'invoice', 'id' => $r->id]), shouldOpenInNewTab: true),
            Action::make('taxNo')->label('No. faktur pajak')->icon('heroicon-o-hashtag')->color('gray')
                ->visible(fn (Invoice $r) => $r->status === 'issued' && auth()->user()->can('faktur.kelola'))
                ->fillForm(fn (Invoice $r) => ['tax_invoice_no' => $r->tax_invoice_no, 'notes' => $r->notes])
                ->schema([TextInput::make('tax_invoice_no')->label('No. faktur pajak'), Textarea::make('notes')->label('Catatan di faktur')->rows(2)])
                ->action(fn (Invoice $r, array $data) => $r->update($data)),
            Action::make('void')->label('Batalkan faktur')->icon('heroicon-o-x-circle')->color('danger')
                ->visible(fn (Invoice $r) => $r->status === 'issued' && $r->paid_total <= 0 && auth()->user()->can('faktur.kelola'))
                ->modalDescription('Barang pada faktur ini bisa difakturkan ulang. Faktur dengan pembayaran tidak bisa dibatalkan.')
                ->schema([TextInput::make('reason')->label('Alasan')->required()])
                ->action(function (Invoice $r, array $data) {
                    try {
                        $r->void($data['reason']);
                    } catch (DomainException $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();
                    }
                }),
        ];
    }

    public static function getRelations(): array
    {
        return [PaymentsRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['index' => ListInvoices::route('/'), 'view' => ViewInvoice::route('/{record}')];
    }
}
