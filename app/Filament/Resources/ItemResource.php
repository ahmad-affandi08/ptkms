<?php

namespace App\Filament\Resources;

use App\Domain\Inventory\Models\Item;
use App\Filament\Resources\ItemResource\Pages\CreateItem;
use App\Filament\Resources\ItemResource\Pages\EditItem;
use App\Filament\Resources\ItemResource\Pages\ListItems;
use App\Filament\Resources\ItemResource\RelationManagers\BatchesRelationManager;
use App\Filament\Resources\ItemResource\RelationManagers\MovementsRelationManager;
use App\Filament\Resources\ItemResource\RelationManagers\SerialsRelationManager;
use App\Models\User;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class ItemResource extends Resource
{
    protected static ?string $model = Item::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|UnitEnum|null $navigationGroup = 'Stok & Pengiriman';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'Barang';

    protected static ?string $pluralModelLabel = 'Barang & Stok';

    protected static ?string $recordTitleAttribute = 'name';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->canAny(['stok.lihat', 'stok.kelola', 'penjualan.kelola']);
    }

    public static function canCreate(): bool
    {
        return auth()->user()->can('stok.kelola');
    }

    public static function canEdit(Model $record): bool
    {
        return auth()->user()->can('stok.kelola');
    }

    // Barang tidak dihapus (riwayat stok dan penjualan memakainya): nonaktifkan saja.
    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        $cost = fn () => auth()->user()->can('harga-beli.lihat');

        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            TextInput::make('name')->label('Nama barang')->required()->maxLength(160)->columnSpanFull(),
            TextInput::make('sku')->label('Kode (SKU)')->required()->maxLength(40)->unique(ignoreRecord: true),
            Select::make('kind')->label('Jenis')->options(Item::KINDS)->required()->default('equipment')->live(),
            TextInput::make('brand')->label('Merek'),
            TextInput::make('model')->label('Tipe / model'),
            TextInput::make('category')->label('Kategori')->datalist(fn () => Item::whereNotNull('category')->distinct()->orderBy('category')->pluck('category')->all()),
            TextInput::make('unit')->label('Satuan')->required()->default('unit')->datalist(['unit', 'pcs', 'set', 'box', 'botol', 'lembar']),
            Select::make('tracking')->label('Pelacakan stok')->options(Item::TRACKING)->required()->default('none')->disabled(fn (?Item $record) => $record?->movements()->exists())->dehydrated()
                ->helperText('Alat bernomor seri: tiap unit dicatat (untuk garansi dan servis). Barang habis pakai: batch dan kedaluwarsa. Tidak bisa diubah setelah ada pergerakan stok.'),
            TextInput::make('sell_price')->label('Harga jual (Rp)')->numeric()->minValue(0)->required()->default(0),
            TextInput::make('avg_cost')->label('Harga pokok rata-rata (Rp)')->numeric()->disabled()->dehydrated(false)->visible($cost)->helperText('Dihitung otomatis dari penerimaan barang.'),
            TextInput::make('min_stock')->label('Stok minimum')->numeric()->minValue(0)->default(0)->helperText('Peringatan muncul bila stok di bawah ini.'),
            TextInput::make('warranty_months')->label('Garansi (bulan)')->numeric()->minValue(0)->default(0)->helperText('Dihitung sejak tanggal kirim.'),
            TextInput::make('registration_no')->label('Nomor izin edar (AKL/AKD/PKD)')->maxLength(60)->helperText('Alat kesehatan wajib punya izin edar Kemenkes.'),
            DatePicker::make('registration_expires')->label('Izin edar berlaku sampai'),
            Toggle::make('tax_exempt')->label('Bebas PPN')->helperText('Untuk alat kesehatan tertentu yang dibebaskan PPN; cek ketentuan terbaru.'),
            Toggle::make('is_active')->label('Aktif')->default(true),
            Textarea::make('description')->label('Deskripsi')->rows(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withSum('movements as stock', 'qty'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('sku')->label('Kode')->searchable()->toggleable(),
                TextColumn::make('name')->label('Barang')->searchable()->description(fn (Item $r) => collect([$r->brand, $r->model])->filter()->implode(' ')),
                TextColumn::make('kind')->label('Jenis')->badge()->formatStateUsing(fn ($state) => Item::KINDS[$state] ?? $state)->toggleable(),
                TextColumn::make('stock')->label('Stok')->state(fn (Item $r) => $r->tracksStock() ? (float) ($r->stock ?? 0) : null)->placeholder('—')->alignEnd()
                    ->color(fn (Item $r) => $r->tracksStock() && (float) ($r->stock ?? 0) < $r->min_stock ? 'danger' : null)
                    ->description(fn (Item $r) => $r->tracksStock() && (float) ($r->stock ?? 0) < $r->min_stock ? 'di bawah minimum '.$r->min_stock : null),
                TextColumn::make('sell_price')->label('Harga jual')->formatStateUsing(fn ($state) => Money::rp($state))->alignEnd(),
                TextColumn::make('avg_cost')->label('Harga pokok')->formatStateUsing(fn ($state) => Money::rp($state))->alignEnd()->visible(fn () => auth()->user()->can('harga-beli.lihat'))->toggleable(),
                IconColumn::make('is_active')->label('Aktif')->boolean()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('kind')->label('Jenis')->options(Item::KINDS),
                Filter::make('low')->label('Di bawah stok minimum')->toggle()
                    ->query(fn (Builder $query) => $query->where('kind', '!=', 'service')->whereRaw('COALESCE((select sum(qty) from stock_movements where stock_movements.item_id = items.id), 0) < items.min_stock')),
                Filter::make('active')->label('Hanya yang aktif')->toggle()->default()->query(fn (Builder $query) => $query->where('is_active', true)),
            ])
            ->recordActions([EditAction::make()->label(fn () => auth()->user()->can('stok.kelola') ? 'Ubah' : 'Lihat')]);
    }

    public static function getRelations(): array
    {
        return [SerialsRelationManager::class, BatchesRelationManager::class, MovementsRelationManager::class];
    }

    public static function getPages(): array
    {
        return ['index' => ListItems::route('/'), 'create' => CreateItem::route('/create'), 'edit' => EditItem::route('/{record}/edit')];
    }
}
