<?php

namespace App\Filament\Resources;

use App\Domain\Accounting\Models\Account;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Purchasing\Support\PurchaseSettings;
use App\Domain\Sales\Support\SalesSettings;
use App\Filament\Resources\SupplierBillResource\Pages\CreateSupplierBill;
use App\Filament\Resources\SupplierBillResource\Pages\EditSupplierBill;
use App\Filament\Resources\SupplierBillResource\Pages\ListSupplierBills;
use App\Filament\Resources\SupplierBillResource\Pages\ViewSupplierBill;
use App\Models\User;
use App\Support\Money;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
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
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

class SupplierBillResource extends Resource
{
    protected static ?string $model = SupplierBill::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = 'Utang Usaha';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'Tagihan Pemasok';

    protected static ?string $pluralModelLabel = 'Tagihan Pemasok';

    protected static ?string $recordTitleAttribute = 'number';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->canAny(['pembelian.lihat', 'hutang.kelola', 'hutang.setujui']);
    }

    public static function canCreate(): bool
    {
        return auth()->user()->can('hutang.kelola');
    }

    public static function canEdit(Model $record): bool
    {
        return $record->getAttribute('status') === 'draft' && auth()->user()->can('hutang.kelola');
    }

    public static function canDelete(Model $record): bool
    {
        return $record->getAttribute('status') === 'draft' && auth()->user()->can('hutang.kelola');
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = SupplierBill::where('status', 'hold')->count();

        return $count ? (string) $count : null;
    }

    private static function summary(Get $get): Htmlable
    {
        $lines = collect((array) ($get('lines') ?? []));
        $net = $lines->sum(fn ($l) => (float) ($l['qty'] ?? 0) * (float) ($l['unit_price'] ?? 0) * (1 - (float) ($l['discount_pct'] ?? 0) / 100));
        $tax = $lines->sum(fn ($l) => (float) ($l['qty'] ?? 0) * (float) ($l['unit_price'] ?? 0) * (1 - (float) ($l['discount_pct'] ?? 0) / 100) * (float) ($l['tax_rate'] ?? 0) / 100);

        return new HtmlString(e('Jumlah '.Money::rp($net).' · PPN '.Money::rp($tax)).'<br><strong>Total '.e(Money::rp($net + $tax)).'</strong><br>'
            .e('Harga yang berbeda dari pesanan lebih dari '.PurchaseSettings::get('bill_tolerance_pct').'% menahan tagihan saat diposting.'));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            Select::make('supplier_id')->label('Pemasok')->required()->searchable()->preload()->live()
                ->disabled(fn (?SupplierBill $record) => (bool) $record?->purchase_order_id)->dehydrated()
                ->options(fn () => Supplier::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
            TextInput::make('supplier_invoice_no')->label('No. faktur pemasok')->required()->maxLength(80)
                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get) => $rule->where('supplier_id', $get('supplier_id')))
                ->validationMessages(['unique' => 'Nomor faktur ini sudah dicatat untuk pemasok yang sama.']),
            Placeholder::make('po')->label('Pesanan pembelian')->content(fn (?SupplierBill $record) => $record?->purchase_order_id ? $record->order->number : 'Tanpa pesanan (biaya langsung)'),
            TextInput::make('tax_invoice_no')->label('No. faktur pajak masukan'),
            DatePicker::make('bill_date')->label('Tanggal faktur')->default(now())->required(),
            DatePicker::make('due_date')->label('Jatuh tempo')->afterOrEqual('bill_date')->helperText('Kosongkan: mengikuti termin pemasok.'),
            Repeater::make('lines')->relationship()->label('Rincian tagihan')->columnSpanFull()->defaultItems(1)->addActionLabel('Tambah baris')->orderColumn('sort')->columns(['default' => 2, 'sm' => 6])->schema([
                Hidden::make('purchase_order_line_id'),
                Select::make('account_id')->label('Akun biaya')->placeholder('Biaya bawaan')->searchable()->columnSpan(['default' => 2, 'sm' => 2])->hidden(fn (Get $get) => filled($get('purchase_order_line_id')))
                    ->options(fn () => Account::usable()->whereIn('type', ['expense', 'cogs', 'asset'])->get()->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all())
                    ->helperText('Tagihan langsung: pilih akun yang dibebani. Baris dari pesanan otomatis ke persediaan.'),
                TextInput::make('description')->label('Deskripsi')->required()->maxLength(255)->columnSpan(['default' => 2, 'sm' => 2]),
                TextInput::make('qty')->label('Jumlah')->numeric()->minValue(0.01)->required()->default(1),
                TextInput::make('unit')->label('Satuan')->default('unit')->required(),
                TextInput::make('unit_price')->label('Harga (Rp)')->numeric()->minValue(0)->required()->live(onBlur: true),
                TextInput::make('discount_pct')->label('Diskon (%)')->numeric()->minValue(0)->maxValue(100)->default(0)->live(onBlur: true),
                TextInput::make('tax_rate')->label('PPN (%)')->numeric()->minValue(0)->maxValue(100)->default(fn () => (float) SalesSettings::get('ppn_rate'))->live(onBlur: true),
            ])->live(onBlur: true),
            Placeholder::make('summary')->label('Ringkasan')->content(fn (Get $get) => self::summary($get))->columnSpanFull(),
            Textarea::make('notes')->label('Catatan')->rows(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['supplier', 'order']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label('Nomor')->searchable()->description(fn (SupplierBill $r) => 'Faktur '.$r->supplier_invoice_no),
                TextColumn::make('supplier.name')->label('Pemasok')->searchable(),
                TextColumn::make('due_date')->label('Jatuh tempo')->date('d M Y')->sortable(),
                TextColumn::make('total')->label('Total')->formatStateUsing(fn ($state) => Money::rp($state))->alignEnd(),
                TextColumn::make('paid_total')->label('Sisa')->state(fn (SupplierBill $r) => $r->outstanding())->formatStateUsing(fn ($state) => $state > 0 ? Money::rp($state) : '—')->alignEnd(),
                TextColumn::make('payment_status')->label('Status')->badge()->state(fn (SupplierBill $r) => $r->paymentStatus())
                    ->color(fn ($state) => match ($state) {
                        'paid' => 'success', 'overdue' => 'danger', 'hold' => 'warning', 'partial' => 'warning', 'draft', 'void' => 'gray', default => 'info'
                    })
                    ->formatStateUsing(fn ($state) => ['draft' => 'Draf', 'hold' => 'Ditahan', 'void' => 'Dibatalkan', 'unpaid' => 'Belum dibayar', 'partial' => 'Dibayar sebagian', 'paid' => 'Lunas', 'overdue' => 'Lewat jatuh tempo'][$state]),
            ])
            ->filters([
                Filter::make('open')->label('Belum lunas')->toggle()->default()->query(fn (Builder $query) => $query->whereIn('status', ['draft', 'open', 'hold'])->where(fn ($w) => $w->where('status', 'draft')->orWhereColumn('paid_total', '<', 'total'))),
                Filter::make('overdue')->label('Lewat jatuh tempo')->toggle()->query(fn (Builder $query) => $query->where('status', 'open')->whereColumn('paid_total', '<', 'total')->whereDate('due_date', '<', today())),
                SelectFilter::make('supplier_id')->label('Pemasok')->searchable()->relationship('supplier', 'name'),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    /** @return list<Action> */
    public static function actions(): array
    {
        $notify = fn (callable $do, string $done) => function (SupplierBill $record, array $data = []) use ($do, $done) {
            try {
                $do($record, $data);
            } catch (DomainException $e) {
                Notification::make()->danger()->title('Tidak bisa diproses')->body($e->getMessage())->persistent()->send();

                return;
            }
            Notification::make()->success()->title($done)->send();
        };

        return [
            Action::make('post')->label('Posting')->icon('heroicon-o-check-circle')->color('success')->requiresConfirmation()
                ->modalDescription('Tagihan dicocokkan dengan barang yang diterima dan harga pesanan, lalu terkunci. Selisih harga di atas toleransi menahan tagihan.')
                ->visible(fn (SupplierBill $r) => $r->status === 'draft' && auth()->user()->can('hutang.kelola'))->action($notify(fn (SupplierBill $r) => $r->post(auth()->user()), 'Tagihan diposting')),
            Action::make('release')->label('Lepas tahanan')->icon('heroicon-o-lock-open')->color('warning')->schema([TextInput::make('note')->label('Alasan melepas')->required()])
                ->visible(fn (SupplierBill $r) => $r->canReleaseBy(auth()->user()))->action($notify(fn (SupplierBill $r, array $d) => $r->release(auth()->user(), $d['note']), 'Tagihan dilepas dan siap dibayar')),
            Action::make('taxNo')->label('No. faktur pajak')->icon('heroicon-o-hashtag')->color('gray')
                ->visible(fn (SupplierBill $r) => in_array($r->status, ['open', 'hold'], true) && auth()->user()->can('hutang.kelola'))
                ->fillForm(fn (SupplierBill $r) => ['tax_invoice_no' => $r->tax_invoice_no])
                ->schema([TextInput::make('tax_invoice_no')->label('No. faktur pajak masukan')])
                ->action(fn (SupplierBill $r, array $data) => $r->update($data)),
            Action::make('void')->label('Batalkan tagihan')->icon('heroicon-o-x-circle')->color('danger')->schema([TextInput::make('reason')->label('Alasan')->required()])
                ->modalDescription('Barang pada tagihan ini bisa ditagih ulang. Tagihan yang sudah dibayar tidak bisa dibatalkan.')
                ->visible(fn (SupplierBill $r) => in_array($r->status, ['open', 'hold'], true) && $r->paid_total <= 0 && auth()->user()->can('hutang.kelola'))
                ->action($notify(fn (SupplierBill $r, array $d) => $r->void($d['reason']), 'Tagihan dibatalkan')),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSupplierBills::route('/'),
            'create' => CreateSupplierBill::route('/create'),
            'view' => ViewSupplierBill::route('/{record}'),
            'edit' => EditSupplierBill::route('/{record}/edit'),
        ];
    }
}
