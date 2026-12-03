<?php

namespace App\Filament\Resources;

use App\Filament\Resources\JournalResource\Pages\CreateJournal;
use App\Filament\Resources\JournalResource\Pages\ListJournals;
use App\Filament\Resources\JournalResource\Pages\ViewJournal;
use App\Models\Account;
use App\Models\DeliveryOrder;
use App\Models\FinanceVoucher;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Journal;
use App\Models\StockAdjustment;
use App\Models\StockReceipt;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Support\Sales\Money;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use UnitEnum;

class JournalResource extends Resource
{
    protected static ?string $model = Journal::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static string|UnitEnum|null $navigationGroup = 'Akuntansi';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'Jurnal';

    protected static ?string $pluralModelLabel = 'Jurnal';

    protected static ?string $recordTitleAttribute = 'number';

    /** Jenis dokumen sumber (kelas morf) => nama yang dibaca orang. */
    public const SOURCES = [
        Invoice::class => 'Faktur penjualan', InvoicePayment::class => 'Pembayaran pelanggan', DeliveryOrder::class => 'Surat jalan', StockReceipt::class => 'Penerimaan barang',
        StockAdjustment::class => 'Penyesuaian stok', SupplierBill::class => 'Tagihan pemasok', SupplierPayment::class => 'Pembayaran pemasok', FinanceVoucher::class => 'Voucher pembayaran',
    ];

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->can('akuntansi.lihat');
    }

    public static function canCreate(): bool
    {
        return auth()->user()->can('akuntansi.jurnal');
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

    private static function balance(Get $get): Htmlable
    {
        $lines = collect((array) ($get('lines') ?? []));
        $debit = $lines->sum(fn ($l) => (float) ($l['debit'] ?? 0));
        $credit = $lines->sum(fn ($l) => (float) ($l['credit'] ?? 0));
        $diff = round($debit - $credit, 2);

        return new HtmlString(e('Debit '.Money::rp($debit).' · Kredit '.Money::rp($credit)).' · '.($diff == 0.0 && $debit > 0
            ? '<span style="color:#15803d">seimbang</span>' : '<span style="color:#b45309">'.e('selisih '.Money::rp(abs($diff))).'</span>'));
    }

    public static function form(Schema $schema): Schema
    {
        $accounts = fn () => Account::usable()->get()->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all();

        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            DatePicker::make('date')->label('Tanggal')->default(now())->required(),
            TextInput::make('description')->label('Keterangan')->required()->maxLength(200),
            Placeholder::make('info')->label('Dokumen sumber')->content(fn (?Journal $record) => $record ? (self::SOURCES[$record->source_type] ?? ($record->kind === 'manual' ? 'Jurnal manual' : '—')).($record->reversal_of_id ? ' · pembalik' : '') : '')
                ->visible(fn (?Journal $record) => (bool) $record),
            Repeater::make('lines')->label('Baris jurnal')->columnSpanFull()->minItems(2)->defaultItems(2)->addActionLabel('Tambah baris')->columns(['default' => 2, 'sm' => 5])->schema([
                Select::make('account_id')->label('Akun')->required()->searchable()->options($accounts)->columnSpan(['default' => 2, 'sm' => 2]),
                TextInput::make('debit')->label('Debit (Rp)')->numeric()->minValue(0)->default(0)->live(onBlur: true),
                TextInput::make('credit')->label('Kredit (Rp)')->numeric()->minValue(0)->default(0)->live(onBlur: true),
                TextInput::make('memo')->label('Catatan'),
            ])->live(onBlur: true),
            Placeholder::make('balance')->label('Keseimbangan')->content(fn (Get $get) => self::balance($get))->columnSpanFull()->visible(fn (?Journal $record) => ! $record),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withSum('lines as total_debit', 'debit')->withExists('reversals'))
            ->defaultSort('date', 'desc')->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label('Nomor')->searchable(),
                TextColumn::make('date')->label('Tanggal')->date('d M Y')->sortable(),
                TextColumn::make('description')->label('Keterangan')->searchable()->wrap(),
                TextColumn::make('source_type')->label('Sumber')->formatStateUsing(fn ($state, Journal $r) => ($state ? (self::SOURCES[$state] ?? 'Dokumen') : 'Manual').($r->reversal_of_id ? ' (pembalik)' : ''))
                    ->badge()->color(fn (Journal $r) => $r->kind === 'manual' ? 'warning' : 'gray'),
                TextColumn::make('total_debit')->label('Total')->formatStateUsing(fn ($state) => Money::rp((float) $state))->alignEnd(),
                TextColumn::make('reversals_exists')->label('')->formatStateUsing(fn ($state) => $state ? 'Dibalik' : '')->color('danger'),
            ])
            ->filters([
                SelectFilter::make('kind')->label('Jenis')->options(['auto' => 'Otomatis dari dokumen', 'manual' => 'Manual']),
                Filter::make('range')->label('Tanggal')->schema([DatePicker::make('from')->label('Dari'), DatePicker::make('to')->label('Sampai')])
                    ->query(fn (Builder $query, array $data) => $query->when($data['from'] ?? null, fn (Builder $q, $d) => $q->whereDate('date', '>=', $d))->when($data['to'] ?? null, fn (Builder $q, $d) => $q->whereDate('date', '<=', $d))),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ListJournals::route('/'), 'create' => CreateJournal::route('/create'), 'view' => ViewJournal::route('/{record}')];
    }
}
