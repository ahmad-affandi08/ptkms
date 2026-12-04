<?php

namespace App\Filament\Pages;

use App\Domain\Purchasing\Support\PurchaseSettings;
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
class PurchaseSettingsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Pembelian';

    protected static ?int $navigationSort = 9;

    protected static ?string $navigationLabel = 'Aturan Pembelian';

    protected static ?string $title = 'Aturan Pembelian';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->can('pembelian.pengaturan');
    }

    public function mount(): void
    {
        $this->form->fill(array_merge(PurchaseSettings::DEFAULTS, Setting::get('purchasing')));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Persetujuan dan pencocokan')->columns(2)->schema([
                TextInput::make('po_approval_threshold')->label('Pesanan pembelian di atas (Rp) butuh persetujuan')->numeric()->minValue(0)->required()
                    ->helperText('Nilai termasuk PPN. Di bawah angka ini pesanan langsung disetujui saat diajukan.'),
                TextInput::make('bill_tolerance_pct')->label('Toleransi selisih harga tagihan (%)')->numeric()->minValue(0)->maxValue(100)->required()
                    ->helperText('Tagihan yang harganya berbeda dari pesanan lebih dari ini ditahan sampai dilepas pihak berwenang.'),
            ]),
            Section::make('Pesanan pembelian')->schema([
                Textarea::make('terms')->label('Syarat bawaan di pesanan pembelian')->rows(5),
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
        Setting::put($this->form->getState(), 'purchasing');

        Notification::make()->success()->title('Aturan tersimpan')->send();
    }
}
