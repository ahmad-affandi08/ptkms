<?php

namespace App\Filament\Resources\HolidayResource\Pages;

use App\Filament\Resources\HolidayResource;
use App\Models\Holiday;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageHolidays extends ManageRecords
{
    protected static string $resource = HolidayResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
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
