<?php

namespace App\Support;

use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Sales\Models\Invoice;

/** Umur piutang atau utang per pihak: belum jatuh tempo, 1-30, 31-60, 61-90, dan lebih dari 90 hari terlambat. */
final class Aging
{
    public const BUCKETS = ['current' => 'Belum jatuh tempo', 'd30' => '1–30 hari', 'd60' => '31–60 hari', 'd90' => '61–90 hari', 'over' => '> 90 hari'];

    /**
     * @template T of Invoice|SupplierBill
     *
     * @param  iterable<T>  $documents
     * @param  callable(T): array{0: int, 1: string}  $party  [id, nama] pihak yang ditagih atau menagih
     * @return array<int, array<string, mixed>>
     */
    public static function rows(iterable $documents, callable $party): array
    {
        $rows = [];
        foreach ($documents as $doc) {
            [$id, $name] = $party($doc);
            $late = $doc->due_date->lt(Biz::today()) ? (int) $doc->due_date->diffInDays(Biz::today()) : 0;
            $bucket = match (true) {
                $late === 0 => 'current', $late <= 30 => 'd30', $late <= 60 => 'd60', $late <= 90 => 'd90', default => 'over',
            };
            $row = &$rows[$id];
            $row ??= ['name' => $name, ...array_fill_keys(array_keys(self::BUCKETS), 0.0), 'total' => 0.0];
            $row[$bucket] += $doc->outstandingBase();
            $row['total'] += $doc->outstandingBase();
            unset($row);
        }

        return array_values(collect($rows)->sortByDesc('total')->all());
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    public static function viewData(array $rows): array
    {
        return ['rows' => $rows, 'totals' => collect(array_keys(self::BUCKETS))->mapWithKeys(fn ($key) => [$key => array_sum(array_column($rows, $key))])->all(), 'grand' => array_sum(array_column($rows, 'total'))];
    }
}
