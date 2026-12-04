<?php

namespace App\Filament\Pages;

use App\Domain\Sales\Support\SalesSettings;
use App\Models\Setting;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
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
class SalesSettingsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Penjualan';

    protected static ?int $navigationSort = 9;

    protected static ?string $navigationLabel = 'Aturan Penjualan';

    protected static ?string $title = 'Aturan Penjualan';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->can('penjualan.pengaturan');
    }

    public function mount(): void
    {
        $this->form->fill(array_merge(SalesSettings::DEFAULTS, Setting::get('sales')));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Diskon dan persetujuan')->columns(2)->schema([
                TextInput::make('discount_sales_max')->label('Diskon tertinggi tanpa persetujuan (%)')->numeric()->minValue(0)->maxValue(100)->required()
                    ->helperText('Sales boleh menjanjikan diskon sampai angka ini.'),
                TextInput::make('discount_manager_max')->label('Diskon tertinggi yang bisa disetujui manajer (%)')->numeric()->minValue(0)->maxValue(100)->required()->gte('discount_sales_max')
                    ->helperText('Di atasnya, atau harga di bawah harga pokok, butuh Direktur.'),
            ]),
            Section::make('Pajak dan penawaran')->columns(2)->schema([
                TextInput::make('ppn_rate')->label('PPN bawaan (%)')->numeric()->minValue(0)->maxValue(100)->required()
                    ->helperText('Tarif efektif PPN barang/jasa kena pajak umum 11% (12% x DPP nilai lain 11/12). Barang bebas PPN diatur per barang. Periksa ketentuan terbaru atau tanya konsultan pajak.'),
                TextInput::make('quote_valid_days')->label('Masa berlaku penawaran (hari)')->numeric()->minValue(1)->maxValue(365)->required(),
                TextInput::make('expiry_alert_days')->label('Peringatan kedaluwarsa barang dan izin edar (hari)')->numeric()->minValue(7)->maxValue(365)->required(),
                Textarea::make('terms')->label('Syarat & ketentuan bawaan di penawaran')->rows(5)->columnSpanFull(),
                Textarea::make('payment_info')->label('Informasi pembayaran di faktur')->rows(3)->columnSpanFull()->placeholder("Bank BCA a.n. PT Kanda Medical Solutions Indonesia\nNo. rekening 000 000 0000"),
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
        Setting::put($this->form->getState(), 'sales');

        Notification::make()->success()->title('Aturan tersimpan')->send();
    }
}
