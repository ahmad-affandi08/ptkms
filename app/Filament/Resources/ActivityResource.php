<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ActivityResource\Pages\ListActivities;
use App\Models\User;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use UnitEnum;

/** Log audit: hanya dibaca. Tidak ada tombol ubah atau hapus, karena jejak ini tidak boleh bisa diedit dari aplikasi. */
class ActivityResource extends Resource
{
    protected static ?string $model = Activity::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static string|UnitEnum|null $navigationGroup = 'Sistem';

    protected static ?string $modelLabel = 'Log audit';

    protected static ?string $pluralModelLabel = 'Log audit';

    private const EVENTS = [
        'created' => 'Dibuat', 'updated' => 'Diubah', 'deleted' => 'Dihapus', 'attached' => 'Hak diberikan',
        'detached' => 'Hak dicabut', 'login' => 'Masuk', 'login_failed' => 'Gagal masuk',
    ];

    /** Alias morph (activity_log.subject_type) => nama yang dibaca orang. */
    private const SUBJECTS = [
        'user' => 'Pengguna', 'service_report' => 'Laporan servis', 'finance_voucher' => 'Voucher', 'finance_voucher_item' => 'Item voucher',
        'partner_location' => 'Mitra RS', 'setting' => 'Pengaturan', 'role' => 'Peran', 'certificate' => 'Legalitas', 'faq' => 'FAQ',
        'gallery_item' => 'Galeri', 'partner' => 'Brand & klien', 'post' => 'Artikel', 'product' => 'Produk', 'product_category' => 'Kategori produk',
        'project' => 'Proyek', 'service' => 'Layanan', 'testimonial' => 'Testimoni',
    ];

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->can('audit.lihat');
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

    /** Nama yang mudah dikenali dari objeknya (judul konten disimpan per bahasa, ambil yang pertama). */
    private static function subjectName(?Model $subject): ?string
    {
        foreach (['name', 'title', 'dispatch_no', 'voucher_no'] as $field) {
            $value = $subject?->getAttribute($field);
            $value = is_array($value) ? ($value['id'] ?? reset($value)) : $value;
            if (filled($value)) {
                return (string) $value;
            }
        }

        return null;
    }

    /** Ringkasan isi perubahan: "kolom: lama → baru" per baris. */
    private static function changes(Activity $activity): string
    {
        $new = (array) $activity->properties->get('attributes', []);
        $old = (array) $activity->properties->get('old', []);
        $show = fn (mixed $v): string => Str::limit(is_scalar($v) ? (string) $v : (string) json_encode($v, JSON_UNESCAPED_UNICODE), 80);

        if ($new) {
            return implode("\n", array_map(fn ($key, $value) => array_key_exists($key, $old) ? "$key: {$show($old[$key])} → {$show($value)}" : "$key: {$show($value)}", array_keys($new), $new));
        }

        // Peran/izin sudah tertulis lengkap di keterangannya.
        $extra = $activity->log_name === 'akses' ? [] : $activity->properties->except(['attributes', 'old'])->all();

        return implode("\n", array_map(fn ($key, $value) => "$key: ".(is_array($value) ? implode(', ', $value) : $show($value)), array_keys($extra), $extra));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['causer', 'subject']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Waktu')->dateTime('d M Y H:i:s')->sortable(),
                TextColumn::make('causer.name')->label('Oleh')->placeholder('Sistem / pengunjung')->searchable(),
                TextColumn::make('event')->label('Aksi')->badge()->formatStateUsing(fn (?string $state) => self::EVENTS[$state] ?? $state),
                TextColumn::make('subject_type')->label('Objek')
                    ->formatStateUsing(fn (Activity $record) => $record->subject_type ? (self::SUBJECTS[$record->subject_type] ?? Str::headline($record->subject_type)).' #'.$record->subject_id : '—')
                    ->description(fn (Activity $record) => self::subjectName($record->subject)),
                TextColumn::make('description')->label('Keterangan')->wrap()->searchable()
                    ->description(fn (Activity $record) => self::changes($record), position: 'below')
                    ->extraAttributes(['style' => 'white-space: pre-line']),
            ])
            ->filters([
                SelectFilter::make('event')->label('Aksi')->options(self::EVENTS),
                SelectFilter::make('subject_type')->label('Objek')->options(self::SUBJECTS),
                SelectFilter::make('causer_id')->label('Oleh')->options(fn () => User::orderBy('name')->pluck('name', 'id')->all())->searchable(),
                Filter::make('period')->label('Periode')->schema([DatePicker::make('from')->label('Dari'), DatePicker::make('until')->label('Sampai')])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
                        ->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('created_at', '<=', $d))),
            ])
            ->paginated([25, 50, 100]);
    }

    public static function getPages(): array
    {
        return ['index' => ListActivities::route('/')];
    }
}
