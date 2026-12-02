<?php

namespace App\Filament\Pages;

use App\Models\Invoice;
use App\Models\User;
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

    public const BUCKETS = ['current' => 'Belum jatuh tempo', 'd30' => '1–30 hari', 'd60' => '31–60 hari', 'd90' => '61–90 hari', 'over' => '> 90 hari'];

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->canAny(['faktur.kelola', 'penjualan.lihat-semua']);
    }

    /** @return array<int, array<string, mixed>> */
    public static function rows(): array
    {
        $rows = [];
        foreach (Invoice::open()->with('customer')->get() as $invoice) {
            $late = $invoice->due_date->lt(today()) ? (int) $invoice->due_date->diffInDays(today()) : 0;
            $bucket = match (true) {
                $late === 0 => 'current', $late <= 30 => 'd30', $late <= 60 => 'd60', $late <= 90 => 'd90', default => 'over',
            };
            $row = &$rows[$invoice->customer_id];
            $row ??= ['customer' => $invoice->customer->name, ...array_fill_keys(array_keys(self::BUCKETS), 0.0), 'total' => 0.0];
            $row[$bucket] += $invoice->outstanding();
            $row['total'] += $invoice->outstanding();
            unset($row);
        }

        return array_values(collect($rows)->sortByDesc('total')->all());
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $rows = self::rows();

        return ['rows' => $rows, 'totals' => collect(array_keys(self::BUCKETS))->mapWithKeys(fn ($key) => [$key => array_sum(array_column($rows, $key))])->all(), 'grand' => array_sum(array_column($rows, 'total'))];
    }
}
