<?php

namespace App\Filament\Widgets;

use App\Domain\FieldService\Models\PartnerLocation;
use App\Support\Provinces;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\File;

/** Peta Indonesia rumah sakit mitra per provinsi (pengganti "Partner Map" di dasbor aplikasi lama). */
class PartnerMap extends Widget
{
    // Tanpa lazy: widget ikut dirender di permintaan halaman. Lazy = satu permintaan + boot framework per widget di server 1 core.
    protected static ?bool $isLazyLoaded = false;

    protected string $view = 'filament.widgets.partner-map';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 0;

    public static function canView(): bool
    {
        return auth()->user()?->canManageService() ?? false;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $map = json_decode(File::get(resource_path('data/indonesia-provinces.json')), true);
        $shapes = array_column((array) $map['provinces'], 'path', 'code');

        $byProvince = PartnerLocation::orderBy('hospital_name')->get()->groupBy('province_code')->map(fn ($rows, $code) => [
            'code' => (string) $code,
            'name' => Provinces::name((string) $code) ?? $rows->first()->province_name,
            'count' => $rows->count(),
            'maintenance' => (int) $rows->sum('maintenance_count'),
            'shape' => isset($shapes[(string) $code]),
            'hospitals' => $rows->map(fn ($r) => ['name' => $r->hospital_name, 'address' => $r->address, 'maintenance' => $r->maintenance_count])->values()->all(),
        ]);

        return [
            'width' => $map['width'],
            'height' => $map['height'],
            'shapes' => array_map(fn ($path, $code) => ['code' => (string) $code, 'name' => Provinces::name((string) $code), 'path' => $path], $shapes, array_keys($shapes)),
            'provinces' => $byProvince->sortBy('name')->values()->all(),
            'totals' => ['hospitals' => $byProvince->sum('count'), 'provinces' => $byProvince->count(), 'maintenance' => $byProvince->sum('maintenance')],
        ];
    }
}
