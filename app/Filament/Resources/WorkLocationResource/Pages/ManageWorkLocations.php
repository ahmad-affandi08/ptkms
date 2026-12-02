<?php

namespace App\Filament\Resources\WorkLocationResource\Pages;

use App\Filament\Resources\WorkLocationResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageWorkLocations extends ManageRecords
{
    protected static string $resource = WorkLocationResource::class;

    /** Dipanggil dari tombol "Tambah dari lokasi saya" setelah browser membaca GPS. */
    public function useHere(float $lat, float $lng): void
    {
        $this->mountAction('create', ['latitude' => round($lat, 7), 'longitude' => round($lng, 7)]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('here')->label('Tambah dari lokasi saya')->icon('heroicon-o-map-pin')->color('gray')
                ->alpineClickHandler("navigator.geolocation ? navigator.geolocation.getCurrentPosition((p) => \$wire.useHere(p.coords.latitude, p.coords.longitude), (e) => alert('Lokasi tidak bisa dibaca: ' + e.message), { enableHighAccuracy: true, timeout: 20000 }) : alert('Browser tidak mendukung lokasi.')"),
            CreateAction::make()->fillForm(fn (array $arguments) => array_filter(['latitude' => $arguments['latitude'] ?? null, 'longitude' => $arguments['longitude'] ?? null, 'radius_m' => 100, 'timezone' => 'Asia/Jakarta', 'is_active' => true], fn ($v) => $v !== null)),
        ];
    }
}
