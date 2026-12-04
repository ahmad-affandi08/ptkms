<?php

namespace App\Filament\Pages;

use App\Domain\Sales\Models\Invoice;
use App\Models\User;
use App\Support\Aging;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Umur piutang per pelanggan: belum jatuh tempo, 1-30, 31-60, 61-90, dan lebih dari 90 hari. */
class ReceivablesAging extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Piutang';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Umur Piutang';

    protected static ?string $title = 'Umur Piutang';

    protected string $view = 'filament.pages.receivables-aging';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->canAny(['faktur.kelola', 'penjualan.lihat-semua']);
    }

    /** @return array<int, array<string, mixed>> */
    public static function rows(): array
    {
        return Aging::rows(Invoice::open()->with('customer')->get(), fn (Invoice $i) => [$i->customer_id, $i->customer->name]);
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return Aging::viewData(self::rows()) + ['party' => 'Pelanggan', 'note' => 'Hanya faktur yang masih punya sisa tagihan. Umur dihitung dari tanggal jatuh tempo.'];
    }
}
