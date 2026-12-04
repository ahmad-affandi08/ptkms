<?php

namespace App\Filament\Pages;

use App\Domain\Purchasing\Models\SupplierBill;
use App\Models\User;
use App\Support\Aging;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Umur utang usaha per pemasok. Tagihan yang ditahan ikut dihitung: tetap kewajiban. */
class PayablesAging extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Utang Usaha';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Umur Utang';

    protected static ?string $title = 'Umur Utang';

    protected string $view = 'filament.pages.receivables-aging';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->canAny(['hutang.kelola', 'hutang.setujui', 'pembelian.lihat']);
    }

    /** @return array<int, array<string, mixed>> */
    public static function rows(): array
    {
        $bills = SupplierBill::whereIn('status', ['open', 'hold'])->whereColumn('paid_total', '<', 'total')->with('supplier')->get();

        return Aging::rows($bills, fn (SupplierBill $b) => [$b->supplier_id, $b->supplier->name]);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return Aging::viewData(self::rows()) + ['party' => 'Pemasok', 'note' => 'Tagihan pemasok yang belum lunas, termasuk yang ditahan. Umur dihitung dari tanggal jatuh tempo.'];
    }
}
