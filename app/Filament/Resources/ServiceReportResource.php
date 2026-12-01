<?php

namespace App\Filament\Resources;

use App\Filament\Forms\SignaturePad;
use App\Filament\Resources\ServiceReportResource\Pages;
use App\Filament\Resources\ServiceReportResource\RelationManagers\LogsRelationManager;
use App\Models\ServiceReport;
use App\Models\User;
use App\Support\ServiceReportPdf;
use App\Support\ShareLinks;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class ServiceReportResource extends Resource
{
    protected static ?string $model = ServiceReport::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedWrenchScrewdriver;

    protected static string|UnitEnum|null $navigationGroup = 'Servis';

    protected static ?string $modelLabel = 'Laporan Servis';

    protected static ?string $pluralModelLabel = 'Laporan Servis';

    protected static ?string $recordTitleAttribute = 'dispatch_no';

    private static function user(): User
    {
        return auth()->user();
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->canManageService() || $user->isTechnician());
    }

    public static function canCreate(): bool
    {
        return self::user()->canManageService();
    }

    /** Laporan Selesai terkunci untuk semua orang; admin harus membukanya kembali (tercatat di riwayat). */
    public static function canEdit(Model $record): bool
    {
        return $record instanceof ServiceReport && $record->status !== 'done';
    }

    public static function canDelete(Model $record): bool
    {
        return self::user()->isAdmin();
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        // Teknisi hanya melihat laporan yang ditugaskan kepadanya; peran lain melihat semuanya.
        return self::user()->isTechnician() ? $query->where('technician_id', self::user()->id) : $query;
    }

    public static function getNavigationBadge(): ?string
    {
        $user = self::user();
        $open = static::getEloquentQuery()->where('status', $user->isTechnician() ? 'progress' : 'open')->count();

        return $open ? (string) $open : null;
    }

    public static function form(Schema $schema): Schema
    {
        // Bagian permintaan diisi admin servis; bagian hasil kerja diisi teknisi (admin juga boleh).
        // Kolom yang disabled tidak ikut tersimpan, jadi teknisi tidak bisa mengubah data permintaan.
        $canManage = fn () => self::user()->canManageService();
        $cols = ['default' => 1, 'sm' => 2]; // satu kolom di HP

        return $schema->columns(1)->components([
            Section::make('Permintaan servis')->columns($cols)->disabled(fn () => ! $canManage())
                // Teknisi sudah tahu data permintaan; lipat supaya isian hasil kerja langsung terlihat di layar HP.
                ->collapsible()->collapsed(fn (string $operation) => $operation === 'edit' && self::user()->isTechnician())->schema([
                    Select::make('assign_to')->label('Tugaskan ke teknisi')->options(fn () => self::technicianOptions())->visibleOn('create')
                        ->helperText('Opsional. Teknisi langsung diberi tahu lewat email dan notifikasi.'),
                    TextInput::make('dispatch_no')->label('No. dispatch')->disabled()->dehydrated(false)->placeholder('Dibuat otomatis'),
                    DateTimePicker::make('opened_at')->label('Tanggal dispatch')->default(now())->seconds(false)->required(),
                    TextInput::make('details.fse_name')->label('FSE Name')->maxLength(120)
                        ->helperText('Nama teknisi lapangan; terisi otomatis dari teknisi yang ditugaskan bila dikosongkan.'),
                    DatePicker::make('details.notif_open')->label('Notif Open'),
                    TextInput::make('customer_name')->label('Pelanggan / RS')->required()->maxLength(120),
                    TextInput::make('details.customer_person')->label('Nama kontak')->maxLength(120),
                    TextInput::make('details.department')->label('Departemen / unit')->maxLength(120),
                    TextInput::make('customer_phone')->label('Telepon')->tel()->maxLength(40),
                    TextInput::make('details.email')->label('Email')->email(),
                    TextInput::make('customer_address')->label('Alamat')->maxLength(255),
                    TextInput::make('device_name')->label('Alat')->required()->maxLength(100),
                    TextInput::make('serial_number')->label('Serial number')->maxLength(100),
                    TextInput::make('device_location')->label('Lokasi alat')->maxLength(120),
                    Select::make('details.equipment_status')->label('Status alat')
                        ->options(['Warranty' => 'Warranty', 'Contract service' => 'Contract service', 'Non Contract' => 'Non Contract']),
                    CheckboxList::make('details.job_info')->label('Jenis pekerjaan')->options(ServiceReport::JOB_TYPES)->columns(4)->columnSpanFull(),
                    TextInput::make('details.job_other_note')->label('Catatan jenis lain')->columnSpanFull(),
                    Textarea::make('complaint')->label('Keluhan')->required()->rows(3)->columnSpanFull(),
                ]),

            Section::make('Hasil pekerjaan')->hiddenOn('create')->schema([
                Repeater::make('details.device_rows')->label('Alat yang dikerjakan')->columns(['default' => 1, 'md' => 3])->defaultItems(0)->addActionLabel('Tambah alat')->schema([
                    TextInput::make('description')->label('Deskripsi'),
                    TextInput::make('serial_no')->label('Serial number'),
                    TextInput::make('sw_version')->label('Versi SW'),
                    TextInput::make('location')->label('Lokasi'),
                    TimePicker::make('work_start')->label('Mulai')->seconds(false),
                    TimePicker::make('work_finish')->label('Selesai')->seconds(false),
                ]),
                Repeater::make('details.tools')->label('Alat bantu')->columns(['default' => 1, 'md' => 3])->defaultItems(0)->addActionLabel('Tambah alat bantu')->schema([
                    TextInput::make('code')->label('Kode'),
                    TextInput::make('description')->label('Deskripsi'),
                    TextInput::make('usable_limit')->label('Batas pakai'),
                ]),
                Repeater::make('details.spareparts')->label('Sparepart')->columns(['default' => 2, 'md' => 4])->defaultItems(0)->addActionLabel('Tambah sparepart')->schema([
                    TextInput::make('qty')->label('Qty'),
                    TextInput::make('part_no')->label('No. part'),
                    TextInput::make('description')->label('Deskripsi')->required(),
                    Select::make('status')->options(['Implemented' => 'Implemented', 'Recommendation' => 'Recommendation']),
                ]),
                Textarea::make('details.service_description')->label('Uraian servis')->rows(4),
                Textarea::make('action_taken')->label('Tindakan')->rows(3),
                Textarea::make('details.conclusion')->label('Kesimpulan')->rows(3),
                Textarea::make('details.recommendation')->label('Rekomendasi')->rows(3),
                Textarea::make('details.changed_note')->label('Catatan perubahan')->rows(2),
            ]),

            Section::make('Waktu')->hiddenOn('create')->columns(['default' => 1, 'sm' => 2, 'lg' => 3])->collapsible()->schema([
                DateTimePicker::make('details.travel_start')->label('Berangkat')->seconds(false),
                DateTimePicker::make('details.travel_finish')->label('Tiba')->seconds(false),
                DateTimePicker::make('details.waiting_start')->label('Mulai menunggu')->seconds(false),
                DateTimePicker::make('details.waiting_finish')->label('Selesai menunggu')->seconds(false),
                DateTimePicker::make('details.return_start')->label('Mulai pulang')->seconds(false),
                DateTimePicker::make('details.return_finish')->label('Tiba kembali')->seconds(false),
            ]),

            Section::make('Foto & lampiran')->hiddenOn('create')->columns($cols)->schema([
                self::photos('before', 'Foto sebelum (maks. 6)', 6),
                self::photos('after', 'Foto sesudah (maks. 6)', 6),
                self::photos('problem', 'Foto masalah (maks. 4)'),
                self::upload('attachments', 'Lampiran (PDF/dokumen)')->acceptedFileTypes([
                    'application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                ]),
            ]),

            Section::make('Pengesahan')->hiddenOn('create')->columns($cols)->schema([
                TextInput::make('details.carried_by')->label('Dikerjakan oleh (engineer)'),
                TextInput::make('details.approved_by')->label('Disetujui oleh (pelanggan)'),
                DatePicker::make('details.carried_date')->label('Tanggal engineer'),
                DatePicker::make('details.approved_date')->label('Tanggal pelanggan'),
                SignaturePad::make('details.carried_signature')->label('Tanda tangan engineer'),
                SignaturePad::make('details.approved_signature')->label('Tanda tangan pelanggan'),
            ]),
        ]);
    }

    private static function upload(string $collection, string $label): SpatieMediaLibraryFileUpload
    {
        return SpatieMediaLibraryFileUpload::make($collection)->label($label)->collection($collection)
            ->disk(ServiceReport::MEDIA_DISK)->visibility('private')->multiple()->downloadable()->openable()->maxSize(8192);
    }

    /** Kamera HP menghasilkan 5-12 MB per foto; dikecilkan di browser sebelum diunggah supaya cepat di sinyal lapangan. */
    private static function photos(string $collection, string $label, int $max = 4): SpatieMediaLibraryFileUpload
    {
        return self::upload($collection, $label)->image()->maxFiles($max)
            ->imageResizeMode('contain')->imageResizeTargetWidth('1600')->imageResizeTargetHeight('1600');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('opened_at', 'desc')
            ->columns([
                TextColumn::make('dispatch_no')->label('No. dispatch')->searchable()->copyable()->visibleFrom('md'),
                TextColumn::make('opened_at')->label('Tanggal')->date('d M Y')->sortable()->visibleFrom('md'),
                TextColumn::make('customer_name')->label('Pelanggan')->searchable()
                    ->description(fn (ServiceReport $r) => trim($r->device_name.($r->serial_number ? " · {$r->serial_number}" : ''))),
                TextColumn::make('technician.name')->label('Teknisi')->placeholder('Belum ditugaskan')->visibleFrom('md'),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn ($state) => ServiceReport::STATUSES[$state] ?? $state)
                    ->color(fn ($state) => ['open' => 'danger', 'progress' => 'warning', 'done' => 'success'][$state] ?? 'gray'),
            ])
            ->filters([
                SelectFilter::make('status')->options(ServiceReport::STATUSES),
                Filter::make('opened')->label('Tanggal dispatch')->schema([
                    DatePicker::make('from')->label('Dari tanggal'),
                    DatePicker::make('until')->label('Sampai tanggal'),
                ])->query(fn (Builder $query, array $data) => $query
                    ->when($data['from'] ?? null, fn (Builder $q, $date) => $q->whereDate('opened_at', '>=', $date))
                    ->when($data['until'] ?? null, fn (Builder $q, $date) => $q->whereDate('opened_at', '<=', $date)))
                    ->indicateUsing(fn (array $data) => array_values(array_filter([
                        ($data['from'] ?? null) ? 'Dari '.$data['from'] : null,
                        ($data['until'] ?? null) ? 'Sampai '.$data['until'] : null,
                    ]))),
                SelectFilter::make('technician_id')->label('Teknisi')->relationship('technician', 'name')
                    ->visible(fn () => self::user()->canManageService()),
            ])
            // Baris bisa diketuk untuk membuka laporan; aksi berupa ikon supaya muat di layar HP.
            ->recordActions([self::assignAction()->iconButton(), self::progressAction()->iconButton(), self::reopenAction()->iconButton(), self::pdfAction()->iconButton()]);
    }

    public static function assignAction(): Action
    {
        return Action::make('assign')->label('Tugaskan')->tooltip('Tugaskan')->icon(Heroicon::OutlinedUserPlus)
            ->visible(fn (ServiceReport $record) => $record->status !== 'done' && self::user()->canManageService())
            ->schema([
                Select::make('technician_id')->label('Teknisi')->required()
                    ->options(fn () => self::technicianOptions())
                    ->default(fn (ServiceReport $record) => $record->technician_id),
            ])
            ->action(fn (ServiceReport $record, array $data) => $record->assignTo(
                User::where('role', User::ROLE_TECHNICIAN)->whereKey($data['technician_id'])->firstOrFail(),
                self::user(),
            ));
    }

    /** @return array<int, string> teknisi aktif untuk pilihan penugasan */
    public static function technicianOptions(): array
    {
        return User::where('role', User::ROLE_TECHNICIAN)->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }

    /** Kirim laporan atau survei ke pelanggan lewat WhatsApp/email (membuka aplikasinya; pengguna yang menekan kirim). */
    public static function shareActions(): ActionGroup
    {
        $link = fn (string $name, string $label, string $icon, string $method) => Action::make($name)->label($label)->icon($icon)
            ->visible(fn (ServiceReport $record) => ShareLinks::$method($record) !== null)
            ->url(fn (ServiceReport $record) => ShareLinks::$method($record), shouldOpenInNewTab: true);

        return ActionGroup::make([
            $link('share_report_whatsapp', 'Laporan via WhatsApp', 'heroicon-o-chat-bubble-left-right', 'reportWhatsApp'),
            $link('share_report_email', 'Laporan via Email', 'heroicon-o-envelope', 'reportEmail'),
            $link('share_survey_whatsapp', 'Survei via WhatsApp', 'heroicon-o-chat-bubble-left-ellipsis', 'surveyWhatsApp'),
            $link('share_survey_email', 'Survei via Email', 'heroicon-o-envelope-open', 'surveyEmail'),
            Action::make('survey_qr')->label('Tampilkan QR survei')->icon('heroicon-o-qr-code')
                ->modalHeading('QR survei kepuasan pelanggan')->modalSubmitAction(false)->modalCancelActionLabel('Tutup')
                ->modalContent(fn () => view('filament.service-report.survey-qr', [
                    'qr' => 'data:image/png;base64,'.base64_encode((string) file_get_contents(resource_path('report/survey-qr.png'))),
                    'url' => ServiceReportPdf::SURVEY_URL,
                ])),
        ])->label('Bagikan')->icon(Heroicon::OutlinedShare)->button()->color('gray');
    }

    /** Cetak (buka di tab baru) atau unduh PDF; aksi ini hanya tautan ke route PDF. */
    public static function pdfAction(bool $download = false): Action
    {
        return Action::make($download ? 'download' : 'print')
            ->label($download ? 'Unduh PDF' : 'Cetak PDF')->tooltip($download ? 'Unduh PDF' : 'Cetak PDF')
            ->icon($download ? Heroicon::OutlinedArrowDownTray : Heroicon::OutlinedPrinter)
            ->url(fn (ServiceReport $record) => route('service-reports.pdf', ['report' => $record, 'download' => $download ?: null]), shouldOpenInNewTab: true);
    }

    public static function progressAction(): Action
    {
        return Action::make('progress')->label('Update status')->tooltip('Update status')->icon(Heroicon::OutlinedArrowPath)
            ->visible(fn (ServiceReport $record) => $record->status !== 'done')
            ->schema([
                Select::make('status')->label('Status')->required()->options(['progress' => 'Dikerjakan', 'done' => 'Selesai']),
                Textarea::make('job_summary')->label('Ringkasan pekerjaan')->required()->rows(3),
                Textarea::make('action_taken')->label('Tindakan')->required()->rows(3)
                    ->default(fn (ServiceReport $record) => $record->action_taken),
            ])
            ->action(function (ServiceReport $record, array $data) {
                $record->fill(['action_taken' => $data['action_taken']]);
                $record->moveTo($data['status'], self::user(), "Ringkasan: {$data['job_summary']}");
            });
    }

    /** Hanya admin/admin servis; teknisi tidak bisa membuka kembali laporan yang sudah dinyatakan selesai. */
    public static function reopenAction(): Action
    {
        return Action::make('reopen')->label('Buka kembali')->tooltip('Buka kembali')->icon(Heroicon::OutlinedLockOpen)->color('warning')
            ->visible(fn (ServiceReport $record) => $record->status === 'done' && self::user()->canManageService())
            ->modalDescription('Laporan akan kembali ke status Dikerjakan dan bisa diubah lagi. Alasannya dicatat di riwayat.')
            ->schema([Textarea::make('note')->label('Alasan membuka kembali')->required()->rows(3)])
            ->action(fn (ServiceReport $record, array $data) => $record->reopen(self::user(), $data['note']));
    }

    public static function getRelations(): array
    {
        return [LogsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListServiceReports::route('/'),
            'create' => Pages\CreateServiceReport::route('/create'),
            'view' => Pages\ViewServiceReport::route('/{record}'),
            'edit' => Pages\EditServiceReport::route('/{record}/edit'),
        ];
    }
}
