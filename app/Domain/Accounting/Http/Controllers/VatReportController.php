<?php

namespace App\Domain\Accounting\Http\Controllers;

use App\Domain\Accounting\Support\Vat;
use App\Http\Controllers\Controller;
use App\Support\Biz;
use App\Support\ReportDownload;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Rekap PPN masukan dan keluaran per masa pajak. Izin `akuntansi.lihat` ditegakkan middleware rute. */
class VatReportController extends Controller
{
    public function index(Request $request): Response
    {
        $month = $this->month($request);

        return Inertia::render('admin/accounting/vat/index', [
            'month' => $month->format('Y-m'),
            ...Vat::month($month),
            'urls' => ['index' => route('admin.accounting.vat.index'), 'export' => route('admin.accounting.vat.export', ['month' => $month->format('Y-m')])],
        ]);
    }

    public function export(Request $request): HttpResponse
    {
        $month = $this->month($request);
        $data = Vat::month($month);
        $lines = [];
        foreach ([['Pajak keluaran', 'Total keluaran', $data['output'], 'output'], ['Pajak masukan', 'Total masukan', $data['input'], 'input']] as [$label, $totalLabel, $list, $key]) {
            $lines[] = ['type' => 'group', 'cells' => [$label]];
            foreach ($list as $r) {
                $lines[] = ['cells' => [$r['date'], $r['number'].($r['note'] ? " ({$r['note']})" : ''), $r['tax_invoice_no'], $r['party'], $r['npwp'], $r['base'], $r['vat']]];
            }
            $lines[] = ['type' => 'total', 'cells' => ['', '', '', $totalLabel, '', $data['totals'][$key.'_base'], $data['totals'][$key.'_vat']]];
        }
        $lines[] = ['type' => 'grand', 'cells' => ['', '', '', 'PPN kurang (lebih) bayar', '', '', $data['totals']['payable']]];

        return ReportDownload::send([
            'title' => 'Rekap PPN', 'meta' => ['Masa pajak' => $month->translatedFormat('F Y'), 'Mata uang' => 'Rupiah (IDR)'], 'landscape' => true,
            'columns' => [['Tanggal', 'left', 13, 9], ['Nomor dokumen', 'left', 22, 16], ['Nomor faktur pajak', 'left', 24, 17], ['Lawan transaksi', 'left', 34, 24], ['NPWP', 'left', 22, 14], ['DPP', 'right', 18, 10], ['PPN', 'right', 18, 10]],
            'rows' => $lines,
        ], ReportDownload::wants($request) ?? 'xlsx', 'rekap-ppn-'.$month->format('Y-m'));
    }

    private function month(Request $request): CarbonImmutable
    {
        $value = $request->query('month');
        $parsed = is_string($value) && preg_match('/^\d{4}-\d{2}$/', $value) ? CarbonImmutable::createFromFormat('!Y-m', $value) : null;

        return CarbonImmutable::parse(($parsed ?: Biz::today()->subMonthNoOverflow())->toDateString())->startOfMonth();
    }
}
