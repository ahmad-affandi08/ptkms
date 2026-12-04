<?php

namespace App\Http\Controllers;

use App\Domain\FieldService\Models\ServiceReport;
use App\Domain\FieldService\Support\ServiceReportPdf;
use App\Filament\Resources\ServiceReportResource;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

class ServiceReportPdfController extends Controller
{
    public function __invoke(Request $request, int $report): Response
    {
        abort_unless(ServiceReportResource::canAccess(), 403);

        // Query resource yang sama dengan panel: teknisi hanya bisa mencetak laporan miliknya (selain itu 404).
        $report = ServiceReportResource::getEloquentQuery()->findOrFail($report);
        abort_unless($report instanceof ServiceReport, 404);

        $name = ServiceReportPdf::filename($report);
        $disposition = HeaderUtils::makeDisposition(
            $request->boolean('download') ? HeaderUtils::DISPOSITION_ATTACHMENT : HeaderUtils::DISPOSITION_INLINE,
            $name,
            str_replace('/', '-', $name),
        );

        return response((new ServiceReportPdf($report))->render(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition,
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
