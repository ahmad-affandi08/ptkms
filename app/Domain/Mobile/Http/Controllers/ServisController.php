<?php

namespace App\Domain\Mobile\Http\Controllers;

use App\Domain\FieldService\Http\Controllers\ServiceReportController;
use App\Domain\FieldService\Http\Requests\ServiceReportRequest;
use App\Domain\FieldService\Models\ServiceReport;
use App\Http\Controllers\Controller;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Servis di ponsel (/m/servis): daftar tugas dan layar laporan berlangkah. Aturan, otorisasi, dan penguncian memakai ulang ServiceReportController. */
class ServisController extends Controller
{
    private const ACTIVE_LIMIT = 50;

    private const DONE_LIMIT = 30;

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $tab = $request->query('tab') === 'selesai' ? 'selesai' : 'aktif';

        $query = ServiceReport::visibleTo($user)->with('technician:id,name');
        $tab === 'selesai'
            ? $query->where('status', 'done')->orderByDesc('completed_at')->orderByDesc('id')->limit(self::DONE_LIMIT)
            : $query->where('status', '!=', 'done')->orderBy('opened_at')->orderBy('id')->limit(self::ACTIVE_LIMIT);
        $reports = $query->get();

        // Paling mendesak: laporan Dikerjakan milik pengguna yang paling lama menunggu.
        $urgent = $tab === 'aktif' ? $reports->first(fn (ServiceReport $r) => $r->status === 'progress' && $r->technician_id === $user->id)?->id : null;

        return Inertia::render('admin/m/servis/index', [
            'tab' => $tab,
            'reports' => $reports->map(fn (ServiceReport $r) => [
                'id' => $r->id,
                'dispatch_no' => $r->dispatch_no,
                'customer_name' => $r->customer_name,
                'device_name' => $r->device_name,
                'serial_number' => $r->serial_number,
                'opened_at' => $r->opened_at->toDateString(),
                'status' => $r->status,
                // Nama teknisi hanya berguna bagi pengelola; teknisi hanya melihat penugasannya sendiri.
                'technician' => $user->canManageService() ? $r->technician?->name : null,
                'urgent' => $r->id === $urgent,
                'maps_url' => $this->mapsUrl($r),
                'url' => route('admin.mobile.servis.show', $r->id),
            ])->values()->all(),
            'counts' => ['aktif' => ServiceReport::visibleTo($user)->where('status', '!=', 'done')->count()],
            'limits' => ['aktif' => self::ACTIVE_LIMIT, 'selesai' => self::DONE_LIMIT],
            'statuses' => ServiceReport::STATUSES,
            'url' => route('admin.mobile.servis.index'),
        ]);
    }

    public function show(Request $request, int $serviceReport): Response
    {
        $user = $this->user($request);
        $report = $this->find($request, $serviceReport);
        $manager = $user->canManageService();

        return Inertia::render('admin/m/servis/show', [
            'report' => [
                ...app(ServiceReportController::class)->detail($report, $user),
                'maps_url' => $this->mapsUrl($report),
                'phone_href' => $report->customer_phone ? 'tel:'.preg_replace('/[^\d+]/', '', $report->customer_phone) : null,
                // ServiceReportRequest mewajibkan data permintaan dari pengelola; dikirim ulang apa adanya supaya validasinya sama.
                'base' => $manager ? [
                    'opened_at' => $report->opened_at->format('Y-m-d H:i:s'),
                    'customer_name' => $report->customer_name,
                    'customer_phone' => $report->customer_phone,
                    'customer_address' => $report->customer_address,
                    'device_name' => $report->device_name,
                    'serial_number' => $report->serial_number,
                    'device_location' => $report->device_location,
                    'complaint' => $report->complaint,
                ] : null,
            ],
            'me' => $user->name,
            'urls' => [
                'index' => route('admin.mobile.servis.index'),
                'update' => route('admin.mobile.servis.update', $report->id),
                'start' => route('admin.mobile.servis.start', $report->id),
                'finish' => route('admin.mobile.servis.finish', $report->id),
            ],
        ]);
    }

    /** Simpan draf isian hasil kerja: validasi, penguncian, dan penggabungan `details` sama dengan di desktop; hanya tujuan redirect yang berbeda. */
    public function update(ServiceReportRequest $request, int $serviceReport): RedirectResponse
    {
        app(ServiceReportController::class)->update($request, $serviceReport);

        return back();
    }

    /** Laporan Baru menjadi Dikerjakan (di desktop dilakukan lewat "Update status" yang mewajibkan ringkasan). */
    public function start(Request $request, int $serviceReport): RedirectResponse
    {
        $report = $this->editable($request, $serviceReport);
        $report->status === 'open' || throw new DomainException('Laporan ini sudah dikerjakan.');

        $report->moveTo('progress', $this->user($request), 'Servis dimulai dari aplikasi mobile.');

        return back()->with('success', 'Servis dimulai.');
    }

    /** Menyelesaikan (mengunci) laporan dari draf yang sudah tersimpan; ringkasan dan tindakan diambil dari draf lalu divalidasi oleh `progress` desktop. */
    public function finish(Request $request, int $serviceReport): RedirectResponse
    {
        $report = $this->editable($request, $serviceReport);
        $d = $report->details ?? [];

        filled($d['approved_signature'] ?? null) && filled($d['approved_by'] ?? null)
            || throw new DomainException('Tanda tangan dan nama pelanggan wajib diisi sebelum laporan diselesaikan.');

        $request->merge([
            'status' => 'done',
            'job_summary' => Str::limit(trim((string) (($d['service_description'] ?? null) ?: ($d['conclusion'] ?? ''))), 2000, ''),
            'action_taken' => $report->action_taken,
        ]);

        return app(ServiceReportController::class)->progress($request, $serviceReport);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /** Di luar cakupan pengguna (teknisi: bukan penugasannya) menghasilkan 404. */
    private function find(Request $request, int $id): ServiceReport
    {
        return ServiceReport::visibleTo($this->user($request))->findOrFail($id);
    }

    /** Laporan Selesai terkunci untuk semua orang; admin harus membukanya kembali lewat desktop. */
    private function editable(Request $request, int $id): ServiceReport
    {
        $report = $this->find($request, $id);
        abort_if($report->status === 'done', 403, 'Laporan sudah selesai dan terkunci.');

        return $report;
    }

    /** Pencarian Google Maps: alamat bila ada, kalau tidak nama pelanggan. */
    private function mapsUrl(ServiceReport $r): string
    {
        return 'https://www.google.com/maps/search/?api=1&query='.rawurlencode(trim((string) ($r->customer_address ?: $r->customer_name)));
    }
}
