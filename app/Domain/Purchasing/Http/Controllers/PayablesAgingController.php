<?php

namespace App\Domain\Purchasing\Http\Controllers;

use App\Domain\Purchasing\Models\SupplierBill;
use App\Http\Controllers\Controller;
use App\Support\Aging;
use Inertia\Inertia;
use Inertia\Response;

/** Umur utang per pemasok: tagihan terbuka dan ditahan yang belum lunas, dihitung dari jatuh tempo. */
class PayablesAgingController extends Controller
{
    /** @return array<int, array<string, mixed>> */
    public static function rows(): array
    {
        $bills = SupplierBill::whereIn('status', ['open', 'hold'])->whereColumn('paid_total', '<', 'total')->with('supplier')->get();

        return Aging::rows($bills, fn (SupplierBill $b) => [$b->supplier_id, $b->supplier->name]);
    }

    public function __invoke(): Response
    {
        return Inertia::render('admin/purchasing/payables-aging', [
            ...Aging::viewData(self::rows()),
            'buckets' => Aging::BUCKETS,
            'note' => 'Tagihan pemasok yang belum lunas, termasuk yang ditahan. Umur dihitung dari tanggal jatuh tempo.',
        ]);
    }
}
