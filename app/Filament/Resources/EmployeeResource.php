<?php

namespace App\Filament\Resources;

use App\Domain\Hr\Models\Employee;
use App\Filament\Resources\EmployeeResource\Pages\CreateEmployee;
use App\Filament\Resources\EmployeeResource\Pages\EditEmployee;
use App\Filament\Resources\EmployeeResource\Pages\ListEmployees;
use App\Filament\Resources\EmployeeResource\Pages\ViewEmployee;
use App\Filament\Resources\EmployeeResource\RelationManagers\ContractsRelationManager;
use App\Models\User;
use App\Support\Access;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use UnitEnum;

class EmployeeResource extends Resource
{
    protected static ?string $model = Employee::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static string|UnitEnum|null $navigationGroup = 'SDM';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'Karyawan';

    protected static ?string $pluralModelLabel = 'Karyawan';

    protected static ?string $recordTitleAttribute = 'full_name';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->canAny(['karyawan.lihat', 'karyawan.kelola']);
    }

    public static function canCreate(): bool
    {
        return auth()->user()->can('karyawan.kelola');
    }

    public static function canEdit(Model $record): bool
    {
        return auth()->user()->can('karyawan.kelola');
    }

    // Karyawan tidak dihapus (riwayat absensi, cuti, dan gaji bergantung padanya): ubah statusnya menjadi berhenti.
    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    private static function sensitive(): bool
    {
        return auth()->user()->can('karyawan.data-sensitif');
    }

    public static function form(Schema $schema): Schema
    {
        // Tanda baca (titik, strip) boleh diketik; yang dihitung dan disimpan hanya angkanya.
        $digits = fn (string $label, string $field, int $min, ?int $max = null) => TextInput::make($field)->label($label)->placeholder('Angka saja')
            ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) use ($label, $min, $max) {
                $length = strlen((string) preg_replace('/\D/', '', (string) $value));
                ($length < $min || $length > ($max ?? $min)) && $fail($label.' harus '.($max ? "{$min}–{$max}" : $min).' digit.');
            })
            ->dehydrateStateUsing(fn ($state) => filled($state) ? preg_replace('/\D/', '', (string) $state) : null);

        return $schema->columns(1)->components([
            Tabs::make()->persistTabInQueryString()->tabs([
                Tab::make('Data pribadi')->columns(['default' => 1, 'sm' => 2])->schema([
                    TextInput::make('full_name')->label('Nama lengkap (sesuai KTP)')->required()->maxLength(150)->columnSpanFull(),
                    Select::make('gender')->label('Jenis kelamin')->options(['L' => 'Laki-laki', 'P' => 'Perempuan'])->required(),
                    Select::make('religion')->label('Agama')->options(array_combine(Employee::RELIGIONS, Employee::RELIGIONS)),
                    TextInput::make('birth_place')->label('Tempat lahir'),
                    DatePicker::make('birth_date')->label('Tanggal lahir')->maxDate(now()->subYears(15)),
                    Select::make('marital_status')->label('Status perkawinan')->options(Employee::MARITAL)->helperText('Dipakai untuk status PTKP pada penggajian.'),
                    TextInput::make('dependents')->label('Jumlah tanggungan')->numeric()->minValue(0)->maxValue(3)->default(0)->helperText('Anak/keluarga sedarah yang ditanggung, paling banyak 3 untuk PTKP.'),
                    TextInput::make('phone')->label('No. HP / WhatsApp')->tel(),
                    TextInput::make('personal_email')->label('Email pribadi')->email(),
                    Textarea::make('address')->label('Alamat domisili')->rows(2)->columnSpanFull(),
                    Section::make('Kontak darurat')->columns(3)->columnSpanFull()->compact()->schema([
                        TextInput::make('emergency_name')->label('Nama'),
                        TextInput::make('emergency_relation')->label('Hubungan'),
                        TextInput::make('emergency_phone')->label('No. HP')->tel(),
                    ]),
                ]),
                Tab::make('Kepegawaian')->columns(['default' => 1, 'sm' => 2])->schema([
                    TextInput::make('employee_no')->label('NIK karyawan (nomor induk)')->maxLength(32)->unique(ignoreRecord: true)->placeholder('Otomatis bila kosong'),
                    Select::make('user_id')->label('Akun login')->searchable()->preload()->unique(ignoreRecord: true)
                        ->options(fn (?Employee $record) => User::whereDoesntHave('employee')->when($record?->user_id, fn ($q, $id) => $q->orWhere('id', $id))->orderBy('name')->pluck('name', 'id')->all())
                        ->helperText('Karyawan dengan akun bisa absen, mengajukan cuti, dan lembur sendiri. Akun dibuat oleh Admin Sistem.'),
                    Select::make('department_id')->label('Departemen')->relationship('department', 'name')->searchable()->preload(),
                    TextInput::make('job_title')->label('Jabatan'),
                    Select::make('manager_id')->label('Atasan langsung')->searchable()->preload()
                        ->options(fn (?Employee $record) => Employee::active()->when($record, fn ($q) => $q->whereKeyNot($record->id))->orderBy('full_name')->pluck('full_name', 'id')->all())
                        ->helperText('Atasan menyetujui cuti, lembur, dan koreksi absen karyawan ini.'),
                    Select::make('employment_status')->label('Status kepegawaian')->options(Employee::EMPLOYMENT)->required()->live(),
                    DatePicker::make('join_date')->label('Tanggal masuk')->helperText('Dasar hak cuti tahunan (setelah 12 bulan).'),
                    DatePicker::make('contract_end_date')->label('Kontrak berakhir')->visible(fn (Get $get) => in_array($get('employment_status'), ['probation', 'pkwt', 'magang'], true))
                        ->helperText('Diperbarui otomatis dari riwayat kontrak.'),
                    Select::make('work_schedule_id')->label('Jadwal kerja')->relationship('schedule', 'name')->preload(),
                    Select::make('work_location_id')->label('Lokasi kerja')->relationship('location', 'name', fn ($query) => $query->where('is_active', true))->preload()
                        ->helperText('Wajib untuk tipe absen Kantor.')->requiredIf('attendance_mode', 'office'),
                    Select::make('attendance_mode')->label('Tipe absen')->options(Employee::ATTENDANCE_MODES)->required()->default('office')->live(),
                    Select::make('status')->label('Status')->options(Employee::STATUSES)->required()->default('active')->live(),
                    DatePicker::make('end_date')->label('Tanggal berhenti')->visible(fn (Get $get) => $get('status') !== 'active'),
                    TextInput::make('end_reason')->label('Alasan berhenti')->visible(fn (Get $get) => $get('status') !== 'active'),
                ]),
                Tab::make('Data sensitif')->visible(fn () => self::sensitive())->columns(['default' => 1, 'sm' => 2])->schema([
                    Section::make()->columns(['default' => 1, 'sm' => 2])->columnSpanFull()->description('Disimpan terenkripsi dan tidak dicatat di log audit.')->schema([
                        $digits('NIK (KTP)', 'nik', 16),
                        $digits('NPWP', 'npwp', 15, 16),
                        $digits('No. BPJS Kesehatan', 'bpjs_kesehatan_no', 10, 13),
                        $digits('No. BPJS Ketenagakerjaan', 'bpjs_ketenagakerjaan_no', 10, 13),
                        TextInput::make('bank_name')->label('Bank'),
                        $digits('No. rekening', 'bank_account_no', 6, 20),
                        TextInput::make('bank_account_name')->label('Nama pemilik rekening'),
                    ]),
                ]),
                Tab::make('Dokumen')->schema([
                    SpatieMediaLibraryFileUpload::make('documents')->label('Berkas (KTP, KK, ijazah, kontrak, dsb.)')->collection('documents')
                        ->disk('local')->visibility('private')->multiple()->downloadable()->openable()->maxSize(8192)->reorderable(),
                    Textarea::make('notes')->label('Catatan internal')->rows(3),
                ]),
            ])->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['department', 'manager']))
            ->defaultSort('full_name')
            ->columns([
                TextColumn::make('employee_no')->label('NIK Karyawan')->searchable()->toggleable(),
                TextColumn::make('full_name')->label('Nama')->searchable()->sortable()->description(fn (Employee $r) => $r->job_title),
                TextColumn::make('department.name')->label('Departemen')->placeholder('—')->toggleable(),
                TextColumn::make('employment_status')->label('Status kerja')->badge()->formatStateUsing(fn ($state) => Employee::EMPLOYMENT[$state] ?? $state)->toggleable(),
                TextColumn::make('manager.full_name')->label('Atasan')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('join_date')->label('Masuk')->date('d M Y')->placeholder('Belum diisi')->sortable()->toggleable(),
                TextColumn::make('status')->label('Status')->badge()->color(fn ($state) => $state === 'active' ? 'success' : 'gray')->formatStateUsing(fn ($state) => Employee::STATUSES[$state] ?? $state),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(Employee::STATUSES)->default('active'),
                SelectFilter::make('department_id')->label('Departemen')->relationship('department', 'name'),
                SelectFilter::make('employment_status')->label('Status kerja')->options(Employee::EMPLOYMENT),
            ])
            ->recordActions([ViewAction::make(), EditAction::make(), self::accountAction(), self::offboardAction()]);
    }

    /**
     * SDM membuat akun login untuk karyawan baru. Akun ini tanpa hak akses apa pun (hanya layanan mandiri karyawan), jadi aman
     * dibuat tanpa Admin Sistem; kata sandinya diatur sendiri lewat tautan email.
     */
    public static function accountAction(): Action
    {
        return Action::make('account')->label('Buat akun')->icon('heroicon-o-key')->color('gray')
            ->visible(fn (Employee $record) => ! $record->user_id && $record->status === 'active' && auth()->user()->can('karyawan.kelola'))
            ->modalDescription('Karyawan menerima email berisi tautan untuk membuat kata sandi, lalu bisa absen dan mengajukan cuti. Hak akses lain diberikan Admin Sistem.')
            ->schema([TextInput::make('email')->label('Email kerja')->email()->required()->rule('unique:users,email')->default(fn (Employee $record) => $record->personal_email)])
            ->action(function (Employee $record, array $data) {
                $user = DB::transaction(function () use ($record, $data) {
                    $user = User::create(['name' => $record->full_name, 'email' => $data['email'], 'password' => Str::random(40), 'is_active' => true]);
                    $user->assignRole(Access::KARYAWAN);
                    $record->update(['user_id' => $user->id]);

                    return $user;
                });

                $token = Password::broker(Filament::getAuthPasswordBroker())->createToken($user);
                $mail = app(ResetPasswordNotification::class, ['token' => $token]);
                $mail->url = Filament::getResetPasswordUrl($token, $user);
                $user->notify($mail);

                Notification::make()->success()->title('Akun dibuat')->body("Tautan pembuatan kata sandi dikirim ke {$data['email']}.")->send();
            });
    }

    /** Karyawan berhenti: status dan tanggalnya dicatat, akun login langsung dinonaktifkan. */
    public static function offboardAction(): Action
    {
        return Action::make('offboard')->label('Berhenti')->icon('heroicon-o-arrow-right-start-on-rectangle')->color('danger')
            ->visible(fn (Employee $record) => $record->status === 'active' && auth()->user()->can('karyawan.kelola'))
            ->modalDescription('Akun login karyawan ini akan dinonaktifkan segera. Riwayat absensi dan cuti tetap tersimpan.')
            ->schema([
                Select::make('status')->label('Jenis')->options(['resigned' => 'Mengundurkan diri', 'terminated' => 'Diberhentikan'])->required(),
                DatePicker::make('end_date')->label('Tanggal berhenti')->required()->default(now()),
                TextInput::make('end_reason')->label('Alasan'),
            ])
            ->action(function (Employee $record, array $data) {
                $record->update($data);
                $record->user?->update(['is_active' => false]);
                Notification::make()->success()->title('Karyawan dinonaktifkan')->body($record->user ? 'Akun login juga dinonaktifkan.' : null)->send();
            });
    }

    public static function getRelations(): array
    {
        return [ContractsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEmployees::route('/'),
            'create' => CreateEmployee::route('/create'),
            'view' => ViewEmployee::route('/{record}'),
            'edit' => EditEmployee::route('/{record}/edit'),
        ];
    }
}
