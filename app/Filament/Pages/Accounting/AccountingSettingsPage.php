<?php

namespace App\Filament\Pages\Accounting;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Support\AccountingSettings;
use App\Domain\Accounting\Support\Chart;
use App\Models\Setting;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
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
class AccountingSettingsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Akuntansi';

    protected static ?int $navigationSort = 9;

    protected static ?string $navigationLabel = 'Aturan Akuntansi';

    protected static ?string $title = 'Aturan Akuntansi';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->can('akuntansi.pengaturan');
    }

    public function mount(): void
    {
        Chart::ensure();
        $saved = Setting::get('accounting');
        $this->form->fill([...array_map(fn ($a) => $a[0], AccountingSettings::ACCOUNTS), ...$saved]);
    }

    public function form(Schema $schema): Schema
    {
        $accounts = fn () => Account::usable()->get()->mapWithKeys(fn (Account $a) => [$a->code => $a->label()])->all();
        $fields = [];
        foreach (AccountingSettings::ACCOUNTS as $key => [$default, $label]) {
            $fields[] = Select::make($key)->label($label)->options($accounts)->searchable()->required();
        }

        return $schema->statePath('data')->components([
            Section::make('Periode')->columns(2)->schema([
                DatePicker::make('start_date')->label('Mulai dicatat di sistem ini')->helperText('Dokumen bertanggal sebelum ini tidak dijurnalkan; saldonya dimasukkan sebagai jurnal saldo awal. Kosong = semua dokumen dijurnalkan.'),
                DatePicker::make('locked_until')->label('Buku ditutup sampai')->helperText('Jurnal bertanggal sampai tanggal ini ditolak, termasuk dari dokumen. Isi akhir bulan yang sudah dikunci.'),
            ]),
            Section::make('Akun untuk jurnal otomatis')->description('Akun yang dipakai tiap jurnal yang dibuat dari faktur, tagihan, pembayaran, stok, dan voucher. Bagan akun diubah di Akuntansi › Bagan Akun.')->columns(2)->schema($fields),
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
        Setting::put($this->form->getState(), 'accounting');

        Notification::make()->success()->title('Aturan tersimpan')->send();
    }
}
