<?php

namespace App\Filament\Resources\HolidayResource\Pages;

use App\Domain\Hr\Models\Holiday;
use App\Filament\Resources\HolidayResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageHolidays extends ManageRecords
{
    protected static string $resource = HolidayResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
            Action::make('paste')->label('Tempel daftar')->icon('heroicon-o-clipboard-document-list')->color('gray')
                ->modalDescription('Tempel daftar dari SKB 3 Menteri, satu hari per baris: 2027-03-10; Hari Raya Idul Fitri 1448 H; nasional. Jenis: nasional, bersama, atau perusahaan. Tanggal yang sudah ada dilewati.')
                ->schema([Textarea::make('list')->label('Daftar')->rows(10)->required()->placeholder("2027-01-01; Tahun Baru Masehi; nasional\n2027-03-09; Cuti Bersama Idul Fitri; bersama")])
                ->action(function (array $data) {
                    [$rows, $errors] = Holiday::parse($data['list']);
                    $added = collect($rows)->filter(fn ($row) => Holiday::firstOrCreate(['date' => $row['date']], $row)->wasRecentlyCreated)->count();
                    $notice = Notification::make()->title("$added hari libur ditambahkan")->body($errors ? implode('
', $errors) : null);
                    $errors ? $notice->warning()->persistent() : $notice->success();
                    $notice->send();
                }),
            Action::make('fixed')->label('Isi libur tetap')->icon('heroicon-o-sparkles')->color('gray')
                ->modalDescription('Menambah libur nasional yang tanggalnya tetap setiap tahun. Libur keagamaan dan cuti bersama berubah tiap tahun: isi manual sesuai SKB 3 Menteri.')
                ->schema([Select::make('year')->label('Tahun')->options(fn () => collect(range(now()->year, now()->year + 2))->mapWithKeys(fn ($y) => [$y => $y])->all())->default(now()->year)->required()])
                ->action(function (array $data) {
                    foreach (['01-01' => 'Tahun Baru Masehi', '05-01' => 'Hari Buruh Internasional', '06-01' => 'Hari Lahir Pancasila', '08-17' => 'Hari Kemerdekaan RI', '12-25' => 'Hari Raya Natal'] as $day => $name) {
                        Holiday::firstOrCreate(['date' => "{$data['year']}-$day"], ['name' => $name, 'type' => 'national']);
                    }
                    Notification::make()->success()->title('Libur tetap ditambahkan')->send();
                }),
        ];
    }
}
