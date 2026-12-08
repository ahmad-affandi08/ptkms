<?php

namespace App\Http\Controllers;

use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Sales\Models\DeliveryOrder;
use App\Domain\Sales\Models\Invoice;
use App\Domain\Sales\Models\InvoicePayment;
use App\Domain\Sales\Models\Quotation;
use App\Domain\Sales\Models\SalesReturn;
use App\Domain\Sales\SalesServiceProvider;
use App\Domain\Sales\Support\DocumentPdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

class DocumentPdfController extends Controller
{
    public function __invoke(Request $request, string $type, int $id): Response
    {
        $user = $request->user();
        // Izin umum per jenis dokumen, lalu pembatasan baris lewat scopeVisibleTo milik model (di luar cakupan: 404).
        [$model, $access] = match ($type) {
            'quotation' => [Quotation::class, SalesServiceProvider::QUOTATION_ACCESS],
            'delivery' => [DeliveryOrder::class, SalesServiceProvider::DELIVERY_ACCESS],
            'invoice' => [Invoice::class, SalesServiceProvider::INVOICE_ACCESS],
            'receipt' => [InvoicePayment::class, SalesServiceProvider::INVOICE_ACCESS],
            'bast' => [DeliveryOrder::class, SalesServiceProvider::DELIVERY_ACCESS],
            'purchase' => [PurchaseOrder::class, ['pembelian.lihat', 'pembelian.kelola', 'pembelian.setujui']],
            'sales_return' => [SalesReturn::class, SalesServiceProvider::INVOICE_ACCESS],
            'purchase_return' => [PurchaseReturn::class, ['pembelian.lihat', 'hutang.kelola', 'hutang.setujui']],
            default => abort(404),
        };
        abort_unless($user->canAny($access), 403);

        $doc = $model::visibleTo($user)->findOrFail($id);
        $name = DocumentPdf::filename($doc, $type);
        $disposition = HeaderUtils::makeDisposition($request->boolean('download') ? HeaderUtils::DISPOSITION_ATTACHMENT : HeaderUtils::DISPOSITION_INLINE, $name, str_replace('/', '-', $name));

        return response(DocumentPdf::render($doc, $type), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => $disposition, 'Cache-Control' => 'private, no-store']);
    }
}
