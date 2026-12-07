<?php

namespace App\Domain\Accounting\Http\Controllers;

use App\Domain\Accounting\Support\Vat;
use App\Http\Controllers\Controller;
use App\Support\Biz;
use App\Support\Csv;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Rekap PPN masukan dan keluaran per masa pajak. Izin `akuntansi.lihat` ditegakkan middleware rute. */
class VatReportController extends Controller
{
    public function index(Request $request): Response
    {
        $month = $this->month($request);

        return Inertia::render('admin/accounting/vat/index', [
            'month' => $month->format('Y-m'),
            ...Vat::month($month),
            'urls' => ['index' => route('admin.accounting.vat.index'), 'csv' => route('admin.accounting.vat.csv', ['month' => $month->format('Y-m')])],
        ]);
    }

    public function csv(Request $request): StreamedResponse
    {
        $month = $this->month($request);
        $data = Vat::month($month);
        $rows = [];
        foreach (['Keluaran' => $data['output'], 'Masukan' => $data['input']] as $kind => $list) {
            foreach ($list as $r) {
                $rows[] = [$kind, $r['date'], $r['number'], $r['tax_invoice_no'], $r['party'], $r['npwp'], $r['base'], $r['vat']];
            }
        }
        $rows[] = ['Total keluaran', '', '', '', '', '', $data['totals']['output_base'], $data['totals']['output_vat']];
        $rows[] = ['Total masukan', '', '', '', '', '', $data['totals']['input_base'], $data['totals']['input_vat']];
        $rows[] = ['PPN kurang (lebih) bayar', '', '', '', '', '', '', $data['totals']['payable']];

        return Csv::download('rekap-ppn-'.$month->format('Y-m').'.csv', 'Rekap PPN', 'Masa '.$month->format('m/Y'), ['Jenis', 'Tanggal', 'Nomor dokumen', 'Nomor faktur pajak', 'Lawan transaksi', 'NPWP', 'DPP', 'PPN'], $rows);
    }

    private function month(Request $request): CarbonImmutable
    {
        $value = $request->query('month');
        $parsed = is_string($value) && preg_match('/^\d{4}-\d{2}$/', $value) ? CarbonImmutable::createFromFormat('!Y-m', $value) : null;

        return CarbonImmutable::parse(($parsed ?: Biz::today()->subMonthNoOverflow())->toDateString())->startOfMonth();
    }
}
