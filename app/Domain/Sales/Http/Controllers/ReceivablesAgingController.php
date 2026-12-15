<?php

namespace App\Domain\Sales\Http\Controllers;

use App\Domain\Sales\Models\Invoice;
use App\Support\Aging;
use App\Support\Biz;
use App\Support\ReportDownload;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Umur piutang per pelanggan: belum jatuh tempo, 1-30, 31-60, 61-90, dan lebih dari 90 hari. */
class ReceivablesAgingController extends SalesController
{
    public function __invoke(Request $request): Response|HttpResponse
    {
        $rows = Aging::rows(Invoice::visibleTo($request->user())->open()->with('customer')->get(), fn (Invoice $i) => [$i->customer_id, $i->customer->name]);

        $note = 'Hanya faktur yang masih punya sisa tagihan. Umur dihitung dari tanggal jatuh tempo.';
        if ($format = ReportDownload::wants($request)) {
            return ReportDownload::send(Aging::report('Umur Piutang Usaha', 'Pelanggan', $rows, $note), $format, 'umur-piutang-'.Biz::today()->toDateString());
        }

        return Inertia::render('admin/sales/receivables-aging/index', Aging::viewData($rows) + [
            'buckets' => Aging::BUCKETS, 'party' => 'Pelanggan', 'note' => $note, 'export' => route('admin.sales.receivables-aging.index'),
        ]);
    }
}
