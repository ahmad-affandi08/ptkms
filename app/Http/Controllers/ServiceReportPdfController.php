<?php

namespace App\Http\Controllers;

use App\Domain\FieldService\Models\ServiceReport;
use App\Domain\FieldService\Support\ServiceReportPdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

class ServiceReportPdfController extends Controller
{
    public function __invoke(Request $request, int $report): Response
    {
        $user = $request->user();
        abort_unless($user->canAny(['servis.kelola', 'servis.kerjakan']), 403);

        // Teknisi hanya bisa mencetak laporan yang ditugaskan kepadanya (selain itu 404).
        $report = ServiceReport::visibleTo($user)->findOrFail($report);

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
