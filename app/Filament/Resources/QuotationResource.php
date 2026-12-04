<?php

namespace App\Filament\Resources;

use App\Domain\Inventory\Models\Item;
use App\Domain\Sales\Models\CustomerContact;
use App\Domain\Sales\Models\Opportunity;
use App\Domain\Sales\Models\Quotation;
use App\Domain\Sales\Models\SalesOrder;
use App\Domain\Sales\Support\SalesSettings;
use App\Filament\Resources\QuotationResource\Pages\CreateQuotation;
use App\Filament\Resources\QuotationResource\Pages\EditQuotation;
use App\Filament\Resources\QuotationResource\Pages\ListQuotations;
use App\Filament\Resources\QuotationResource\Pages\ViewQuotation;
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
use Filament\Forms\Components\Toggle;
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
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use UnitEnum;

class QuotationResource extends Resource
{
    protected static ?string $model = Quotation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Penjualan';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'Penawaran';

    protected static ?string $pluralModelLabel = 'Penawaran';

    protected static ?string $recordTitleAttribute = 'number';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->canAny(['penjualan.kelola', 'penjualan.lihat-semua', 'penjualan.lihat-tim', 'penjualan.setujui-diskon']);
    }

    public static function canCreate(): bool
    {
        return auth()->user()->can('penjualan.kelola');
    }

    /** Hanya draf, hanya pemiliknya (atau yang melihat semua). Setelah diajukan, ubah lewat salinan baru. */
    public static function canEdit(Model $record): bool
    {
        $user = auth()->user();

        return $record->getAttribute('status') === 'draft' && $user->can('penjualan.kelola') && ($record->getAttribute('owner_id') === $user->id || $user->can('penjualan.lihat-semua'));
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();
        $ids = $user->ownerIdsFor('penjualan.lihat-semua');
        // Pemberi persetujuan melihat penawaran yang menunggu keputusannya, siapa pun pemiliknya.
        $approver = $user->canAny(['penjualan.setujui-diskon', 'penjualan.diskon-bebas']);

        return parent::getEloquentQuery()->when($ids !== null, fn (Builder $q) => $q->where(fn ($w) => $w->whereIn('owner_id', $ids)->when($approver, fn ($w) => $w->orWhere('status', 'pending_approval'))));
    }

    public static function getNavigationBadge(): ?string
    {
        $user = auth()->user();
        $count = Quotation::where('status', 'pending_approval')->get()->filter(fn (Quotation $q) => $q->canDecideBy($user))->count();

        return $count ? (string) $count : null;
    }

    /** Ringkasan angka dan syarat persetujuan, dihitung dari isian form supaya sales tahu sebelum mengajukan. */
    private static function summary(Get $get): Htmlable
    {
        $lines = collect((array) ($get('lines') ?? []));
        $gross = $lines->sum(fn ($l) => (float) ($l['qty'] ?? 0) * (float) ($l['unit_price'] ?? 0));
        $net = $lines->sum(fn ($l) => (float) ($l['qty'] ?? 0) * (float) ($l['unit_price'] ?? 0) * (1 - (float) ($l['discount_pct'] ?? 0) / 100));
        $tax = $lines->sum(fn ($l) => (float) ($l['qty'] ?? 0) * (float) ($l['unit_price'] ?? 0) * (1 - (float) ($l['discount_pct'] ?? 0) / 100) * (float) ($l['tax_rate'] ?? 0) / 100);
        $max = (float) $lines->max(fn ($l) => (float) ($l['discount_pct'] ?? 0));

        $html = e('Subtotal '.Money::rp($gross).' · diskon '.Money::rp($gross - $net).' · PPN '.Money::rp($tax)).'<br><strong>Total '.e(Money::rp($net + $tax)).'</strong>';
        $user = auth()->user();
        if ($user->can('harga-beli.lihat')) {
            $cost = $lines->sum(fn ($l) => (float) ($l['qty'] ?? 0) * (float) (Item::whereKey($l['item_id'] ?? 0)->value('avg_cost') ?? 0));
            $cost > 0 && $net > 0 && $html .= '<br>'.e(sprintf('Margin %.1f%% (harga pokok %s)', ($net - $cost) / $net * 100, Money::rp($cost)));
        }
        $level = match (true) {
            $max > (float) SalesSettings::get('discount_manager_max') => 'Direktur',
            $max > (float) SalesSettings::get('discount_sales_max') => 'manajer',
            default => null,
        };
        $level && $html .= '<br><span style="color:#b45309">'.e("Diskon $max% melewati batas sales ".SalesSettings::get('discount_sales_max')."%: perlu persetujuan $level.").'</span>';

        return new HtmlString($html);
    }

    public static function form(Schema $schema): Schema
    {
        $customers = fn () => CustomerResource::getEloquentQuery()->orderBy('name')->pluck('name', 'id')->all();

        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            Select::make('customer_id')->label('Pelanggan')->required()->searchable()->preload()->live()->options($customers)
                ->default(fn () => request()->integer('customer_id') ?: null)->afterStateUpdated(fn (Set $set) => $set('contact_id', null)),
            Select::make('contact_id')->label('Kontak (Up.)')->options(fn (Get $get) => CustomerContact::where('customer_id', $get('customer_id'))->pluck('name', 'id')->all()),
            TextInput::make('subject')->label('Perihal')->maxLength(200)->placeholder('Penawaran pengadaan USG 4D')->columnSpanFull(),
            Select::make('opportunity_id')->label('Prospek terkait')->options(fn (Get $get) => Opportunity::where('customer_id', $get('customer_id'))->whereNotIn('stage', ['won', 'lost'])->pluck('title', 'id')->all())
                ->default(fn () => request()->integer('opportunity_id') ?: null),
            DatePicker::make('quote_date')->label('Tanggal')->default(now())->required()->live(),
            DatePicker::make('valid_until')->label('Berlaku sampai')->default(fn () => now()->addDays((int) SalesSettings::get('quote_valid_days')))->required()->afterOrEqual('quote_date'),
            Repeater::make('lines')->relationship()->label('Barang & jasa')->columnSpanFull()->defaultItems(1)->addActionLabel('Tambah baris')->orderColumn('sort')->columns(['default' => 2, 'sm' => 6])->schema([
                Select::make('item_id')->label('Barang (opsional)')->searchable()->live()->columnSpan(['default' => 2, 'sm' => 2])
                    ->options(fn () => Item::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                    ->afterStateUpdated(function (Set $set, ?string $state) {
                        $item = $state ? Item::find($state) : null;
                        if ($item) {
                            $set('description', trim($item->name.' '.$item->brand.' '.$item->model));
                            $set('unit', $item->unit);
                            $set('unit_price', $item->sell_price);
                            $set('tax_rate', $item->tax_exempt ? 0 : (float) SalesSettings::get('ppn_rate'));
                        }
                    }),
                TextInput::make('description')->label('Deskripsi')->required()->maxLength(255)->columnSpan(['default' => 2, 'sm' => 4]),
                TextInput::make('qty')->label('Jumlah')->numeric()->minValue(0.01)->required()->default(1),
                TextInput::make('unit')->label('Satuan')->default('unit')->required(),
                TextInput::make('unit_price')->label('Harga satuan (Rp)')->numeric()->minValue(0)->required()->live(onBlur: true),
                TextInput::make('discount_pct')->label('Diskon (%)')->numeric()->minValue(0)->maxValue(100)->default(0)->live(onBlur: true),
                TextInput::make('tax_rate')->label('PPN (%)')->numeric()->minValue(0)->maxValue(100)->default(fn () => (float) SalesSettings::get('ppn_rate'))->live(onBlur: true),
            ])->live(onBlur: true),
            Placeholder::make('summary')->label('Ringkasan')->content(fn (Get $get) => self::summary($get))->columnSpanFull(),
            Textarea::make('terms')->label('Syarat & ketentuan')->rows(5)->default(fn () => SalesSettings::get('terms'))->columnSpanFull(),
            Textarea::make('notes')->label('Catatan internal')->rows(2)->columnSpanFull()->helperText('Tidak tampil di PDF.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'owner']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label('Nomor')->searchable()->description(fn (Quotation $r) => $r->subject),
                TextColumn::make('customer.name')->label('Pelanggan')->searchable(),
                TextColumn::make('total')->label('Total')->formatStateUsing(fn ($state) => Money::rp($state))->alignEnd()->sortable(),
                TextColumn::make('status')->label('Status')->badge()->color(fn ($state) => match ($state) {
                    'accepted' => 'success', 'approved', 'sent' => 'info', 'pending_approval' => 'warning', 'rejected', 'cancelled', 'expired' => 'danger', default => 'gray'
                })
                    ->formatStateUsing(fn ($state) => Quotation::STATUSES[$state] ?? $state)->description(fn (Quotation $r) => $r->status === 'draft' ? $r->approval_note : null),
                TextColumn::make('valid_until')->label('Berlaku s/d')->date('d M Y')->toggleable(),
                TextColumn::make('owner.name')->label('Sales')->placeholder('—')->toggleable(),
            ])
            ->filters([SelectFilter::make('status')->label('Status')->options(Quotation::STATUSES)])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    /** @return list<Action> */
    public static function actions(): array
    {
        $notify = fn (callable $do, string $done) => function (Quotation $record, array $data = []) use ($do, $done) {
            try {
                $do($record, $data);
            } catch (DomainException $e) {
                Notification::make()->danger()->title('Tidak bisa diproses')->body($e->getMessage())->persistent()->send();

                return;
            }
            Notification::make()->success()->title($done)->send();
        };
        $mine = fn (Quotation $r) => auth()->user()->can('penjualan.kelola') && ($r->owner_id === auth()->id() || auth()->user()->can('penjualan.lihat-semua'));

        return [
            Action::make('pdf')->label('PDF')->icon('heroicon-o-printer')->color('gray')->url(fn (Quotation $r) => route('documents.pdf', ['type' => 'quotation', 'id' => $r->id]), shouldOpenInNewTab: true),
            Action::make('submit')->label('Ajukan')->icon('heroicon-o-paper-airplane')->requiresConfirmation()->modalDescription('Diskon diperiksa terhadap batas Anda. Di atas batas, penawaran menunggu persetujuan atasan.')
                ->visible(fn (Quotation $r) => $r->status === 'draft' && $mine($r))->action($notify(fn (Quotation $r) => $r->submit(auth()->user()), 'Penawaran diajukan')),
            Action::make('approve')->label('Setujui')->icon('heroicon-o-check')->color('success')->schema([TextInput::make('note')->label('Catatan (opsional)')])
                ->visible(fn (Quotation $r) => $r->canDecideBy(auth()->user()))->action($notify(fn (Quotation $r, array $d) => $r->approve(auth()->user(), $d['note'] ?? null), 'Penawaran disetujui')),
            Action::make('sendBack')->label('Kembalikan')->icon('heroicon-o-arrow-uturn-left')->color('danger')->schema([TextInput::make('note')->label('Alasan')->required()])
                ->visible(fn (Quotation $r) => $r->canDecideBy(auth()->user()))->action($notify(fn (Quotation $r, array $d) => $r->sendBack(auth()->user(), $d['note']), 'Dikembalikan ke sales')),
            Action::make('sent')->label('Tandai terkirim')->icon('heroicon-o-envelope')->color('info')
                ->visible(fn (Quotation $r) => $r->status === 'approved' && $mine($r))->action($notify(fn (Quotation $r) => $r->markSent(), 'Penawaran ditandai terkirim')),
            Action::make('accept')->label('Diterima pelanggan')->icon('heroicon-o-hand-thumb-up')->color('success')
                ->visible(fn (Quotation $r) => in_array($r->status, ['approved', 'sent'], true) && $mine($r))
                ->schema([
                    Toggle::make('make_order')->label('Buat pesanan penjualan sekarang')->default(true)->live(),
                    TextInput::make('po_no')->label('No. PO pelanggan')->visible(fn (Get $get) => $get('make_order')),
                    DatePicker::make('po_date')->label('Tanggal PO')->visible(fn (Get $get) => $get('make_order')),
                ])
                ->action(function (Quotation $r, array $data) {
                    try {
                        $r->accept();
                        $order = ($data['make_order'] ?? false) ? $r->toOrder(auth()->user(), $data['po_no'] ?? null, isset($data['po_date']) ? Carbon::parse($data['po_date']) : null) : null;
                    } catch (DomainException $e) {
                        Notification::make()->danger()->title('Tidak bisa diproses')->body($e->getMessage())->persistent()->send();

                        return null;
                    }
                    $problem = $order ? SalesOrder::creditProblem($r->customer, $order->total) : null;
                    Notification::make()->success()->title($order ? "Pesanan {$order->number} dibuat" : 'Penawaran diterima')->body($problem)->send();

                    return $order ? redirect(SalesOrderResource::getUrl('view', ['record' => $order])) : null;
                }),
            Action::make('decline')->label('Ditolak pelanggan')->icon('heroicon-o-hand-thumb-down')->color('danger')->schema([TextInput::make('reason')->label('Alasan (opsional)')])
                ->visible(fn (Quotation $r) => in_array($r->status, ['approved', 'sent'], true) && $mine($r))->action($notify(fn (Quotation $r, array $d) => $r->decline($d['reason'] ?? null), 'Dicatat ditolak')),
            Action::make('duplicate')->label('Salin')->icon('heroicon-o-document-duplicate')->color('gray')
                ->visible(fn () => auth()->user()->can('penjualan.kelola'))
                ->action(function (Quotation $r) {
                    $copy = $r->duplicate(auth()->user());

                    return redirect(self::getUrl('edit', ['record' => $copy]));
                }),
            Action::make('cancel')->label('Batalkan')->color('gray')->requiresConfirmation()
                ->visible(fn (Quotation $r) => in_array($r->status, ['draft', 'pending_approval', 'approved', 'sent'], true) && $mine($r))->action($notify(fn (Quotation $r) => $r->cancel(), 'Penawaran dibatalkan')),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListQuotations::route('/'),
            'create' => CreateQuotation::route('/create'),
            'view' => ViewQuotation::route('/{record}'),
            'edit' => EditQuotation::route('/{record}/edit'),
        ];
    }
}
