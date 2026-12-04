<?php

namespace App\Http\Controllers;

use App\Domain\Sales\Support\DocumentPdf;
use App\Filament\Resources\DeliveryOrderResource;
use App\Filament\Resources\InvoiceResource;
use App\Filament\Resources\PurchaseOrderResource;
use App\Filament\Resources\QuotationResource;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

class DocumentPdfController extends Controller
{
    public function __invoke(Request $request, string $type, int $id): Response
    {
        $resource = match ($type) {
            'quotation' => QuotationResource::class,
            'delivery' => DeliveryOrderResource::class,
            'invoice' => InvoiceResource::class,
            'purchase' => PurchaseOrderResource::class,
            default => abort(404),
        };
        abort_unless($resource::canAccess(), 403);

        // Query resource yang sama dengan panel: hanya dokumen yang boleh dilihat pengguna ini (selain itu 404).
        $doc = $resource::getEloquentQuery()->findOrFail($id);
        $name = DocumentPdf::filename($doc);
        $disposition = HeaderUtils::makeDisposition($request->boolean('download') ? HeaderUtils::DISPOSITION_ATTACHMENT : HeaderUtils::DISPOSITION_INLINE, $name, str_replace('/', '-', $name));

        return response(DocumentPdf::render($doc), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => $disposition, 'Cache-Control' => 'private, no-store']);
    }
}
