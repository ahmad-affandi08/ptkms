<?php

namespace App\Filament\Pages;

use App\Domain\Hr\Support\HrSettings;
use App\Models\Setting;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** @property-read Schema $form */
class HrSettingsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan SDM';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Aturan Cuti & Absensi';

    protected static ?string $title = 'Aturan Cuti & Absensi';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->can('sdm.pengaturan');
    }

    public function mount(): void
    {
        $this->form->fill(array_merge(HrSettings::DEFAULTS, Setting::get('hr')));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Cuti tahunan')->columns(2)->schema([
                TextInput::make('annual_days')->label('Hak cuti per tahun (hari kerja)')->numeric()->minValue(12)->maxValue(30)->required()
                    ->helperText('Paling sedikit 12 hari kerja setelah bekerja 12 bulan terus-menerus (UU 13/2003 Pasal 79).'),
                TextInput::make('leave_expiry_months')->label('Hak hangus setelah (bulan)')->numeric()->minValue(0)->maxValue(60)->required()
                    ->helperText('Jumlah bulan sejak hak muncul. 0 = tidak hangus. Atur sesuai peraturan perusahaan.'),
            ]),
            Section::make('Absensi')->columns(2)->schema([
                Toggle::make('require_selfie')->label('Wajib foto selfie saat absen')->columnSpanFull(),
                TextInput::make('max_accuracy_m')->label('Akurasi GPS terburuk yang diterima (meter)')->numeric()->minValue(20)->maxValue(1000)->required(),
                DatePicker::make('attendance_start')->label('Mulai wajib absen sejak')->helperText('Hari sebelum tanggal ini tidak dihitung alfa di rekap. Kosong = tanggal absen pertama yang tercatat.'),
                TextInput::make('correction_window_days')->label('Koreksi absen paling lama (hari setelah kejadian)')->numeric()->minValue(1)->maxValue(90)->required(),
            ]),
            Section::make('Lembur')->columns(2)->schema([
                TextInput::make('overtime_back_days')->label('Lembur boleh diajukan paling lama (hari setelah kejadian)')->numeric()->minValue(0)->maxValue(31)->required()
                    ->helperText('Batas jam lembur (4 jam sehari, 18 jam seminggu) mengikuti PP 35/2021 dan tidak bisa diubah.'),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label('Simpan')->submit('save')->keyBindings(['mod+s'])])->sticky()]),
        ]);
    }

    public function save(): void
    {
        Setting::put($this->form->getState(), 'hr');

        Notification::make()->success()->title('Aturan tersimpan')->send();
    }
}
