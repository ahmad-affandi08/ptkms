<?php

namespace App\Filament\Resources;

use App\Filament\Resources\FinanceVoucherResource\Pages;
use App\Filament\Resources\FinanceVoucherResource\RelationManagers\LogsRelationManager;
use App\Models\FinanceVoucher;
use App\Models\ServiceReport;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class FinanceVoucherResource extends Resource
{
    protected static ?string $model = FinanceVoucher::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Keuangan';

    protected static ?string $modelLabel = 'Voucher Pembayaran';

    protected static ?string $pluralModelLabel = 'Voucher Pembayaran';

    protected static ?string $recordTitleAttribute = 'voucher_no';

    private const QR_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    private static function user(): User
    {
        return auth()->user();
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->canViewFinance();
    }

    public static function canCreate(): bool
    {
        return self::user()->role === User::ROLE_FINANCE_MAKER;
    }

    public static function canEdit(Model $record): bool
    {
        return $record instanceof FinanceVoucher && $record->canEditBy(self::user());
    }

    // Voucher adalah catatan keuangan: tidak ada yang bisa menghapusnya (aplikasi lama juga tidak punya fitur hapus).
    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    /** Maker hanya melihat voucher buatannya; checker, signer dan admin melihat semuanya. */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        return self::user()->role === User::ROLE_FINANCE_MAKER ? $query->where('maker_id', self::user()->id) : $query;
    }

    public static function getNavigationBadge(): ?string
    {
        $user = self::user();
        $status = match ($user->role) {
            User::ROLE_FINANCE_CHECKER => 'submitted',
            User::ROLE_FINANCE_SIGNER => 'approved',
            default => null,
        };
        $count = $status ? static::getEloquentQuery()->where('status', $status)->count() : 0;

        return $count ? (string) $count : null;
    }

    public static function form(Schema $schema): Schema
    {
        $cols = ['default' => 1, 'sm' => 2];
        $rupiah = fn (float $value) => 'Rp '.number_format($value, 0, ',', '.');

        return $schema->columns(1)->components([
            Section::make('Bank Payment Voucher')->description(FinanceVoucher::COMPANY_NAME.' · '.FinanceVoucher::COMPANY_ADDRESS)
                ->columns($cols)->schema([
                    TextInput::make('voucher_no')->label('No. voucher')->maxLength(64)->unique(ignoreRecord: true)
                        ->placeholder('Dibuat otomatis bila kosong'),
                    DatePicker::make('voucher_date')->label('Tanggal')->default(today())->required(),
                    TextInput::make('pay_to')->label('Dibayarkan kepada (Pay To)')->required()->maxLength(160),
                    TextInput::make('bank_name')->label('Bank')->maxLength(120),
                    Textarea::make('amount_in_words')->label('Terbilang (In Words)')->rows(2)->columnSpanFull(),
                ]),

            Section::make('Rincian')->schema([
                Repeater::make('items')->label('Line items')->relationship()->minItems(1)->defaultItems(1)->columns(['default' => 1, 'md' => 4])
                    ->addActionLabel('Tambah baris')->live(onBlur: true)->schema([
                        TextInput::make('acc_no')->label('Acc No')->required()->maxLength(32),
                        TextInput::make('account_name')->label('Account Name')->required()->maxLength(160),
                        TextInput::make('description')->label('Description')->maxLength(255),
                        TextInput::make('amount')->label('Amount (Rp)')->numeric()->minValue(0.01)->required(),
                    ]),
                // Total tidak diketik: dihitung dari baris item saat disimpan.
                Placeholder::make('total')->label('Total')
                    ->content(fn (Get $get) => $rupiah(array_sum(array_map(fn ($i) => (float) ($i['amount'] ?? 0), (array) $get('items'))))),
                Textarea::make('note')->label('Catatan')->rows(2),
            ]),

            Section::make('Tanda tangan / QR')->description('File QR tiap pihak (JPG, PNG, WEBP atau PDF). Checker dan signer mengunggahnya saat menyetujui/menandatangani.')
                ->columns(['default' => 1, 'md' => 3])->schema([
                    SpatieMediaLibraryFileUpload::make('processed')->label(FinanceVoucher::QR_COLLECTIONS['processed'])->collection('processed')
                        ->disk(ServiceReport::MEDIA_DISK)->visibility('private')->acceptedFileTypes(self::QR_TYPES)->maxSize(4096)
                        ->downloadable()->openable(),
                    SpatieMediaLibraryFileUpload::make('approved')->label(FinanceVoucher::QR_COLLECTIONS['approved'])->collection('approved')
                        ->disk(ServiceReport::MEDIA_DISK)->visibility('private')->disabled()->dehydrated(false)->downloadable()->openable(),
                    SpatieMediaLibraryFileUpload::make('received')->label(FinanceVoucher::QR_COLLECTIONS['received'])->collection('received')
                        ->disk(ServiceReport::MEDIA_DISK)->visibility('private')->disabled()->dehydrated(false)->downloadable()->openable(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('voucher_no')->label('No. voucher')->searchable()->copyable(),
                TextColumn::make('voucher_date')->label('Tanggal')->date('d M Y')->sortable()->visibleFrom('md'),
                TextColumn::make('pay_to')->label('Pay To')->searchable(),
                TextColumn::make('total_amount')->label('Jumlah')->money('IDR', locale: 'id', decimalPlaces: 0)->sortable()->alignEnd(),
                TextColumn::make('maker.name')->label('Maker')->visibleFrom('lg')->visible(fn () => self::user()->role !== User::ROLE_FINANCE_MAKER),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => FinanceVoucher::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => ['draft' => 'gray', 'submitted' => 'warning', 'approved' => 'info', 'rejected' => 'danger', 'signed' => 'success'][$state] ?? 'gray'),
            ])
            ->filters([SelectFilter::make('status')->options(FinanceVoucher::STATUSES)])
            ->recordActions([self::submitAction()->iconButton(), self::approveAction()->iconButton(), self::rejectAction()->iconButton(), self::signAction()->iconButton()]);
    }

    public static function submitAction(): Action
    {
        return Action::make('submit')->label('Ajukan')->tooltip('Ajukan')->icon(Heroicon::OutlinedPaperAirplane)
            ->visible(fn (FinanceVoucher $record) => $record->canSubmitBy(self::user()))
            ->requiresConfirmation()->modalDescription('Setelah diajukan, voucher tidak bisa diubah sampai ditolak checker.')
            ->action(fn (FinanceVoucher $record) => $record->submit(self::user()));
    }

    public static function approveAction(): Action
    {
        return Action::make('approve')->label('Setujui')->tooltip('Setujui')->icon(Heroicon::OutlinedCheckCircle)->color('success')
            ->visible(fn (FinanceVoucher $record) => $record->canReviewBy(self::user()))
            ->schema([self::qrUpload('QR checker (opsional)')->required(false)])
            ->action(fn (FinanceVoucher $record, array $data) => $record->approve(self::user(), $data['qr'] ?? null));
    }

    public static function rejectAction(): Action
    {
        return Action::make('reject')->label('Tolak')->tooltip('Tolak')->icon(Heroicon::OutlinedXCircle)->color('danger')
            ->visible(fn (FinanceVoucher $record) => $record->canReviewBy(self::user()))
            ->schema([Textarea::make('note')->label('Alasan penolakan')->required()->rows(3)])
            ->action(fn (FinanceVoucher $record, array $data) => $record->reject(self::user(), $data['note']));
    }

    public static function signAction(): Action
    {
        return Action::make('sign')->label('Tandatangani')->tooltip('Tandatangani')->icon(Heroicon::OutlinedPencilSquare)->color('success')
            ->visible(fn (FinanceVoucher $record) => $record->canSignBy(self::user()))
            ->schema([self::qrUpload('QR signer (bukti diterima)')])
            ->action(fn (FinanceVoucher $record, array $data) => $record->sign(self::user(), $data['qr']));
    }

    /** File tidak disimpan oleh Filament; model yang memasukkannya ke media library (disk privat). */
    private static function qrUpload(string $label): FileUpload
    {
        return FileUpload::make('qr')->label($label)->storeFiles(false)->required()->acceptedFileTypes(self::QR_TYPES)->maxSize(4096);
    }

    public static function getRelations(): array
    {
        return [LogsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListFinanceVouchers::route('/'),
            'create' => Pages\CreateFinanceVoucher::route('/create'),
            'view' => Pages\ViewFinanceVoucher::route('/{record}'),
            'edit' => Pages\EditFinanceVoucher::route('/{record}/edit'),
        ];
    }
}
