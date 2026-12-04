<?php

namespace App\Filament\Resources;

use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Purchasing\Support\PurchaseSettings;
use App\Domain\Sales\Support\SalesSettings;
use App\Filament\Resources\PurchaseOrderResource\Pages\CreatePurchaseOrder;
use App\Filament\Resources\PurchaseOrderResource\Pages\EditPurchaseOrder;
use App\Filament\Resources\PurchaseOrderResource\Pages\ListPurchaseOrders;
use App\Filament\Resources\PurchaseOrderResource\Pages\ViewPurchaseOrder;
use App\Models\User;
use App\Support\Money;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use UnitEnum;

class PurchaseOrderResource extends Resource
{
    protected static ?string $model = PurchaseOrder::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = 'Pembelian';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'Pesanan Pembelian';

    protected static ?string $pluralModelLabel = 'Pesanan Pembelian';

    protected static ?string $recordTitleAttribute = 'number';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->canAny(['pembelian.lihat', 'pembelian.kelola', 'pembelian.setujui']);
    }

    public static function canCreate(): bool
    {
        return auth()->user()->can('pembelian.kelola');
    }

    public static function canEdit(Model $record): bool
    {
        return $record->getAttribute('status') === 'draft' && auth()->user()->can('pembelian.kelola');
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $user = auth()->user();
        $count = PurchaseOrder::where('status', 'pending_approval')->get()->filter(fn (PurchaseOrder $o) => $o->canDecideBy($user))->count();

        return $count ? (string) $count : null;
    }

    private static function summary(Get $get): Htmlable
    {
        $lines = collect((array) ($get('lines') ?? []));
        $net = $lines->sum(fn ($l) => (float) ($l['qty'] ?? 0) * (float) ($l['unit_price'] ?? 0) * (1 - (float) ($l['discount_pct'] ?? 0) / 100));
        $tax = $lines->sum(fn ($l) => (float) ($l['qty'] ?? 0) * (float) ($l['unit_price'] ?? 0) * (1 - (float) ($l['discount_pct'] ?? 0) / 100) * (float) ($l['tax_rate'] ?? 0) / 100);
        $html = e('Jumlah '.Money::rp($net).' · PPN '.Money::rp($tax)).'<br><strong>Total '.e(Money::rp($net + $tax)).'</strong>';
        $limit = (float) PurchaseSettings::get('po_approval_threshold');
        $net + $tax > $limit && $html .= '<br><span style="color:#b45309">'.e('Di atas '.Money::rp($limit).': perlu persetujuan.').'</span>';

        return new HtmlString($html);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            Select::make('supplier_id')->label('Pemasok')->required()->searchable()->preload()
                ->options(fn () => Supplier::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
            Select::make('warehouse_id')->label('Kirim ke gudang')->required()->options(fn () => Warehouse::orderBy('name')->pluck('name', 'id')->all())->default(fn () => Warehouse::default()?->id),
            TextInput::make('subject')->label('Perihal')->maxLength(200)->columnSpanFull(),
            DatePicker::make('order_date')->label('Tanggal pesanan')->default(now())->required(),
            DatePicker::make('expected_date')->label('Perkiraan tiba')->afterOrEqual('order_date'),
            Repeater::make('lines')->relationship()->label('Barang dipesan')->columnSpanFull()->defaultItems(1)->addActionLabel('Tambah baris')->orderColumn('sort')->columns(['default' => 2, 'sm' => 6])->schema([
                Select::make('item_id')->label('Barang')->required()->searchable()->live()->columnSpan(['default' => 2, 'sm' => 2])
                    ->options(fn () => Item::where('is_active', true)->where('kind', '!=', 'service')->orderBy('name')->pluck('name', 'id')->all())
                    ->afterStateUpdated(function (Set $set, ?string $state) {
                        $item = $state ? Item::find($state) : null;
                        if ($item) {
                            $set('description', trim($item->name.' '.$item->brand.' '.$item->model));
                            $set('unit', $item->unit);
                            $set('unit_price', (float) $item->avg_cost);
                            $set('tax_rate', $item->tax_exempt ? 0 : (float) SalesSettings::get('ppn_rate'));
                        }
                    }),
                TextInput::make('description')->label('Deskripsi')->required()->maxLength(255)->columnSpan(['default' => 2, 'sm' => 4]),
                TextInput::make('qty')->label('Jumlah')->numeric()->minValue(0.01)->required()->default(1),
                TextInput::make('unit')->label('Satuan')->default('unit')->required(),
                TextInput::make('unit_price')->label('Harga beli (Rp)')->numeric()->minValue(0)->required()->live(onBlur: true),
                TextInput::make('discount_pct')->label('Diskon (%)')->numeric()->minValue(0)->maxValue(100)->default(0)->live(onBlur: true),
                TextInput::make('tax_rate')->label('PPN (%)')->numeric()->minValue(0)->maxValue(100)->default(fn () => (float) SalesSettings::get('ppn_rate'))->live(onBlur: true),
            ])->live(onBlur: true),
            Placeholder::make('summary')->label('Ringkasan')->content(fn (Get $get) => self::summary($get))->columnSpanFull(),
            Textarea::make('terms')->label('Syarat pembelian')->rows(4)->default(fn () => PurchaseSettings::get('terms'))->columnSpanFull(),
            Textarea::make('notes')->label('Catatan internal')->rows(2)->columnSpanFull()->helperText('Tidak tampil di PDF.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('supplier'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label('Nomor')->searchable()->description(fn (PurchaseOrder $r) => $r->subject),
                TextColumn::make('supplier.name')->label('Pemasok')->searchable(),
                TextColumn::make('order_date')->label('Tanggal')->date('d M Y')->sortable(),
                TextColumn::make('expected_date')->label('Perkiraan tiba')->date('d M Y')->placeholder('—')->toggleable()
                    ->color(fn (PurchaseOrder $r) => in_array($r->status, ['approved', 'partial'], true) && $r->expected_date?->lt(today()) ? 'danger' : null),
                TextColumn::make('total')->label('Total')->formatStateUsing(fn ($state) => Money::rp($state))->alignEnd()->sortable(),
                TextColumn::make('status')->label('Status')->badge()->color(fn ($state) => match ($state) {
                    'received' => 'success', 'approved', 'partial' => 'info', 'pending_approval' => 'warning', 'cancelled', 'closed' => 'danger', default => 'gray'
                })->formatStateUsing(fn ($state) => PurchaseOrder::STATUSES[$state] ?? $state),
            ])
            ->filters([SelectFilter::make('status')->label('Status')->options(PurchaseOrder::STATUSES), SelectFilter::make('supplier_id')->label('Pemasok')->searchable()->relationship('supplier', 'name')])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    /** @return list<Action> */
    public static function actions(): array
    {
        $notify = fn (callable $do, string $done) => function (PurchaseOrder $record, array $data = []) use ($do, $done) {
            try {
                $do($record, $data);
            } catch (DomainException $e) {
                Notification::make()->danger()->title('Tidak bisa diproses')->body($e->getMessage())->persistent()->send();

                return;
            }
            Notification::make()->success()->title($done)->send();
        };
        $manage = fn () => auth()->user()->can('pembelian.kelola');

        return [
            Action::make('pdf')->label('PDF')->icon('heroicon-o-printer')->color('gray')->visible(fn (PurchaseOrder $r) => $r->status !== 'draft')
                ->url(fn (PurchaseOrder $r) => route('documents.pdf', ['type' => 'purchase', 'id' => $r->id]), shouldOpenInNewTab: true),
            Action::make('submit')->label('Ajukan')->icon('heroicon-o-paper-airplane')->requiresConfirmation()
                ->modalDescription(fn (PurchaseOrder $r) => $r->needsApproval() ? 'Nilai di atas batas: pesanan menunggu persetujuan, kecuali Anda berwenang menyetujuinya.' : 'Nilai di bawah batas persetujuan: pesanan langsung disetujui.')
                ->visible(fn (PurchaseOrder $r) => $r->status === 'draft' && $manage())->action($notify(fn (PurchaseOrder $r) => $r->submit(auth()->user()), 'Pesanan diajukan')),
            Action::make('approve')->label('Setujui')->icon('heroicon-o-check')->color('success')->schema([TextInput::make('note')->label('Catatan (opsional)')])
                ->visible(fn (PurchaseOrder $r) => $r->canDecideBy(auth()->user()))->action($notify(fn (PurchaseOrder $r, array $d) => $r->approve(auth()->user(), $d['note'] ?? null), 'Pesanan disetujui')),
            Action::make('sendBack')->label('Kembalikan')->icon('heroicon-o-arrow-uturn-left')->color('danger')->schema([TextInput::make('note')->label('Alasan')->required()])
                ->visible(fn (PurchaseOrder $r) => $r->canDecideBy(auth()->user()))->action($notify(fn (PurchaseOrder $r, array $d) => $r->sendBack(auth()->user(), $d['note']), 'Dikembalikan ke pembuat')),
            Action::make('receive')->label('Terima barang')->icon('heroicon-o-arrow-down-tray')->color('success')
                ->visible(fn (PurchaseOrder $r) => in_array($r->status, ['approved', 'partial'], true) && $manage())
                ->modalDescription('Membuat draf Penerimaan Barang berisi sisa pesanan. Atur jumlah, batch, dan nomor seri, lalu posting.')->requiresConfirmation()
                ->action(function (PurchaseOrder $r) {
                    try {
                        $receipt = $r->receive();
                    } catch (DomainException $e) {
                        Notification::make()->danger()->title('Tidak bisa diproses')->body($e->getMessage())->persistent()->send();

                        return null;
                    }

                    return redirect(StockReceiptResource::getUrl('edit', ['record' => $receipt]));
                }),
            Action::make('bill')->label('Catat tagihan pemasok')->icon('heroicon-o-banknotes')->color('info')
                ->visible(fn (PurchaseOrder $r) => in_array($r->status, ['partial', 'received', 'closed'], true) && auth()->user()->can('hutang.kelola'))
                ->schema([TextInput::make('supplier_invoice_no')->label('No. faktur pemasok')->required()->maxLength(80)])
                ->action(function (PurchaseOrder $r, array $data) {
                    if (SupplierBill::where('supplier_id', $r->supplier_id)->where('supplier_invoice_no', $data['supplier_invoice_no'])->exists()) {
                        Notification::make()->danger()->title('Nomor faktur ini sudah dicatat untuk pemasok yang sama.')->persistent()->send();

                        return null;
                    }
                    try {
                        $bill = SupplierBill::fromOrder($r, $data['supplier_invoice_no'], auth()->user());
                    } catch (DomainException $e) {
                        Notification::make()->danger()->title('Tidak bisa diproses')->body($e->getMessage())->persistent()->send();

                        return null;
                    }

                    return redirect(SupplierBillResource::getUrl('edit', ['record' => $bill]));
                }),
            Action::make('close')->label('Tutup pesanan')->icon('heroicon-o-lock-closed')->color('gray')->requiresConfirmation()
                ->modalDescription('Sisa barang yang belum datang dianggap tidak akan dikirim pemasok.')
                ->visible(fn (PurchaseOrder $r) => $r->status === 'partial' && $manage())->action($notify(fn (PurchaseOrder $r) => $r->close(), 'Pesanan ditutup')),
            Action::make('cancel')->label('Batalkan')->color('gray')->requiresConfirmation()
                ->visible(fn (PurchaseOrder $r) => in_array($r->status, ['draft', 'pending_approval', 'approved'], true) && $manage())->action($notify(fn (PurchaseOrder $r) => $r->cancel(), 'Pesanan dibatalkan')),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPurchaseOrders::route('/'),
            'create' => CreatePurchaseOrder::route('/create'),
            'view' => ViewPurchaseOrder::route('/{record}'),
            'edit' => EditPurchaseOrder::route('/{record}/edit'),
        ];
    }
}
