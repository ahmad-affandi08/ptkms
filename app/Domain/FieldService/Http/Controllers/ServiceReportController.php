<?php

namespace App\Domain\FieldService\Http\Controllers;

use App\Admin\Table;
use App\Domain\FieldService\Http\Requests\ServiceReportMediaRequest;
use App\Domain\FieldService\Http\Requests\ServiceReportRequest;
use App\Domain\FieldService\Models\ServiceReport;
use App\Domain\FieldService\Support\ServiceReportPdf;
use App\Domain\FieldService\Support\ShareLinks;
use App\Http\Controllers\Controller;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class ServiceReportController extends Controller
{
    private const BADGES = ['open' => 'danger', 'progress' => 'warning', 'done' => 'success'];

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $manager = $user->canManageService();

        $table = Table::make(ServiceReport::visibleTo($user)->with('technician:id,name'), $request)
            ->search(['dispatch_no', 'customer_name', 'device_name', 'serial_number'])
            ->sortable(['dispatch_no', 'opened_at', 'customer_name', 'status'])
            ->defaultSort('opened_at', 'desc')
            ->filter('status', fn ($q, $v) => $q->where('status', $v))
            ->filter('opened_from', fn ($q, $v) => $q->whereDate('opened_at', '>=', $v))
            ->filter('opened_to', fn ($q, $v) => $q->whereDate('opened_at', '<=', $v));
        $manager && $table->filter('technician_id', fn ($q, $v) => $q->where('technician_id', $v));

        return Inertia::render('admin/field-service/service-reports/index', [
            'table' => $table->map(fn (ServiceReport $r) => $this->row($r, $manager))->get(),
            'filterOptions' => ['status' => ServiceReport::STATUSES, 'technician' => $manager ? $this->technicians() : []],
            'technicians' => $manager ? $this->technicians() : [],
            'urls' => ['create' => $manager ? route('admin.field-service.service-reports.create') : null, 'recap' => $manager ? route('admin.field-service.service-reports.recap') : null],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/field-service/service-reports/form', [
            'mode' => 'create',
            'report' => null,
            'technicians' => $this->technicians(),
            'options' => $this->options(),
            'urls' => ['index' => route('admin.field-service.service-reports.index'), 'submit' => route('admin.field-service.service-reports.store')],
        ]);
    }

    public function store(ServiceReportRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $assignTo = ($data['assign_to'] ?? null) ? (int) $data['assign_to'] : null;
        unset($data['assign_to']);

        $report = ServiceReport::create($data);
        $technician = $assignTo ? User::technicians()->find($assignTo) : null;
        $technician && $report->assignTo($technician, $this->user($request));

        return redirect()->route('admin.field-service.service-reports.edit', $report->id)->with('success', 'Laporan servis dibuat.');
    }

    public function show(Request $request, int $serviceReport): Response
    {
        $report = $this->find($request, $serviceReport);

        return Inertia::render('admin/field-service/service-reports/show', [
            'report' => $this->detail($report, $this->user($request)),
            'technicians' => $this->user($request)->canManageService() ? $this->technicians() : [],
            'options' => $this->options(),
        ]);
    }

    public function edit(Request $request, int $serviceReport): Response
    {
        $report = $this->editable($request, $serviceReport);
        $user = $this->user($request);

        return Inertia::render('admin/field-service/service-reports/form', [
            'mode' => 'edit',
            'report' => $this->detail($report, $user),
            'technicians' => $user->canManageService() ? $this->technicians() : [],
            'options' => $this->options(),
            'urls' => ['index' => route('admin.field-service.service-reports.index'), 'submit' => route('admin.field-service.service-reports.update', $report->id)],
        ]);
    }

    public function update(ServiceReportRequest $request, int $serviceReport): RedirectResponse
    {
        $report = $this->editable($request, $serviceReport);
        $data = $request->validated();

        // Isian lain di `details` (mis. data permintaan yang tak dikirim teknisi) tidak boleh hilang.
        $data['details'] = array_merge($report->details ?? [], $data['details'] ?? []);
        $report->update($data);

        return redirect()->route('admin.field-service.service-reports.edit', $report->id)->with('success', 'Laporan disimpan.');
    }

    public function destroy(Request $request, int $serviceReport): RedirectResponse
    {
        $report = $this->find($request, $serviceReport);
        $report->status !== 'done' || throw new DomainException('Laporan yang sudah selesai tidak bisa dihapus. Buka kembali dulu.');
        $report->delete();

        return redirect()->route('admin.field-service.service-reports.index')->with('success', 'Laporan dihapus.');
    }

    public function assign(Request $request, int $serviceReport): RedirectResponse
    {
        $report = $this->editable($request, $serviceReport);
        $data = $request->validate([
            'technician_id' => ['required', fn ($attr, $value, $fail) => User::technicians()->whereKey($value)->exists() || $fail('Teknisi tidak valid.')],
        ], [], ['technician_id' => 'teknisi']);

        $report->assignTo(User::technicians()->whereKey($data['technician_id'])->firstOrFail(), $this->user($request));

        return back()->with('success', 'Teknisi ditugaskan.');
    }

    /** Teknisi (atau admin) mengubah status ke Dikerjakan atau Selesai dengan ringkasan; selesai mengunci laporan. */
    public function progress(Request $request, int $serviceReport): RedirectResponse
    {
        $report = $this->editable($request, $serviceReport);
        $request->input('status') === 'done' && $report->ensureSigned();
        $data = $request->validate([
            'status' => ['required', 'in:progress,done'],
            'job_summary' => ['required', 'string', 'max:2000'],
            'action_taken' => ['required', 'string', 'max:5000'],
        ], [], ['status' => 'status', 'job_summary' => 'ringkasan pekerjaan', 'action_taken' => 'tindakan']);

        $report->fill(['action_taken' => $data['action_taken']]);
        $report->moveTo($data['status'], $this->user($request), "Ringkasan: {$data['job_summary']}");

        return back()->with('success', $data['status'] === 'done' ? 'Laporan diselesaikan dan dikunci.' : 'Status diperbarui.');
    }

    /** Hanya pengelola servis (rute): laporan Selesai kembali ke Dikerjakan dengan alasan yang tercatat di riwayat. */
    public function reopen(Request $request, int $serviceReport): RedirectResponse
    {
        $report = $this->find($request, $serviceReport);
        $data = $request->validate(['note' => ['required', 'string', 'max:1000']], [], ['note' => 'alasan']);

        $report->reopen($this->user($request), $data['note']);

        return back()->with('success', 'Laporan dibuka kembali.');
    }

    public function storeMedia(ServiceReportMediaRequest $request, int $serviceReport): RedirectResponse
    {
        $report = $this->editable($request, $serviceReport);
        $collection = (string) $request->validated('collection');

        foreach ((array) $request->file('files') as $file) {
            $report->addMedia($file)->toMediaCollection($collection, ServiceReport::MEDIA_DISK);
        }

        return back()->with('success', 'Berkas diunggah.');
    }

    public function destroyMedia(Request $request, int $serviceReport, int $media): RedirectResponse
    {
        $report = $this->editable($request, $serviceReport);
        $report->media()->whereKey($media)->firstOrFail()->delete();

        return back()->with('success', 'Berkas dihapus.');
    }

    /** QR survei kepuasan pelanggan (gambar statis yang sama dengan di PDF). */
    public function surveyQr(): BinaryFileResponse
    {
        return response()->file(resource_path('report/survey-qr.png'), ['Cache-Control' => 'private, max-age=86400']);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /** Model di luar cakupan pengguna (teknisi: bukan penugasannya) menghasilkan 404. */
    private function find(Request $request, int $id): ServiceReport
    {
        return ServiceReport::visibleTo($this->user($request))->findOrFail($id);
    }

    /** Laporan Selesai terkunci untuk semua orang; admin harus membukanya kembali (tercatat di riwayat). */
    private function editable(Request $request, int $id): ServiceReport
    {
        $report = $this->find($request, $id);
        abort_if($report->status === 'done', 403, 'Laporan sudah selesai dan terkunci.');

        return $report;
    }

    /** @return array<int, string> teknisi aktif untuk pilihan penugasan */
    private function technicians(): array
    {
        return User::technicians()->orderBy('name')->pluck('name', 'id')->all();
    }

    /** @return array<string, mixed> */
    private function options(): array
    {
        return [
            'job_types' => ServiceReport::JOB_TYPES,
            'equipment_status' => ['Warranty' => 'Warranty', 'Contract service' => 'Contract service', 'Non Contract' => 'Non Contract'],
            'statuses' => ServiceReport::STATUSES,
        ];
    }

    /** @return array<string, mixed> */
    private function row(ServiceReport $r, bool $manager): array
    {
        $open = $r->status !== 'done';

        return [
            'id' => $r->id,
            'dispatch_no' => $r->dispatch_no,
            'opened_at' => $r->opened_at->toDateString(),
            'customer_name' => $r->customer_name,
            'device' => trim($r->device_name.($r->serial_number ? " · {$r->serial_number}" : '')),
            'technician' => $r->technician?->name,
            'technician_id' => $r->technician_id,
            'status' => $r->status,
            'url' => route('admin.field-service.service-reports.'.($open ? 'edit' : 'show'), $r->id),
            'assign_url' => $manager && $open ? route('admin.field-service.service-reports.assign', $r->id) : null,
            'progress_url' => $open ? route('admin.field-service.service-reports.progress', $r->id) : null,
            'reopen_url' => $manager && ! $open ? route('admin.field-service.service-reports.reopen', $r->id) : null,
            'pdf_url' => route('service-reports.pdf', ['report' => $r->id]),
            'action_taken' => $r->action_taken,
        ];
    }

    /**
     * Dipakai juga oleh aplikasi mobile (Mobile\ServisController) supaya data laporannya sama persis dengan di desktop.
     *
     * @return array<string, mixed>
     */
    public function detail(ServiceReport $r, User $user): array
    {
        $r->loadMissing(['technician:id,name', 'creator:id,name', 'logs.user:id,name', 'media']);
        $media = fn (string $collection) => $r->getMedia($collection)->map(fn (Media $m) => [
            'id' => $m->id,
            'name' => $m->file_name,
            'mime' => $m->mime_type,
            'size' => $m->size,
            'url' => $this->mediaUrl($m),
            'delete_url' => route('admin.field-service.service-reports.media.destroy', [$r->id, $m->id]),
        ])->values()->all();

        return [
            'id' => $r->id,
            'dispatch_no' => $r->dispatch_no,
            'status' => $r->status,
            'opened_at' => $r->opened_at->format('Y-m-d H:i:s'),
            'completed_at' => $r->completed_at?->format('Y-m-d H:i:s'),
            'customer_name' => $r->customer_name,
            'customer_phone' => $r->customer_phone,
            'customer_address' => $r->customer_address,
            'device_name' => $r->device_name,
            'serial_number' => $r->serial_number,
            'device_location' => $r->device_location,
            'complaint' => $r->complaint,
            'action_taken' => $r->action_taken,
            'technician' => $r->technician?->name,
            'creator' => $r->creator?->name,
            'details' => (object) ($r->details ?? []),
            'media' => ['before' => $media('before'), 'after' => $media('after'), 'problem' => $media('problem'), 'attachments' => $media('attachments')],
            'logs' => $r->logs->map(fn ($l) => ['id' => $l->id, 'at' => $l->created_at->format('Y-m-d H:i:s'), 'by' => $l->user?->name, 'to_status' => $l->to_status, 'note' => $l->note])->values()->all(),
            'share' => [
                'report_whatsapp' => ShareLinks::reportWhatsApp($r),
                'report_email' => ShareLinks::reportEmail($r),
                'survey_whatsapp' => ShareLinks::surveyWhatsApp($r),
                'survey_email' => ShareLinks::surveyEmail($r),
                'survey_url' => ServiceReportPdf::SURVEY_URL,
                'survey_qr' => route('admin.field-service.service-reports.survey-qr'),
            ],
            'can' => [
                'manage' => $user->canManageService(),
                'edit' => $r->status !== 'done',
                'delete' => $r->status !== 'done' && $user->can('servis.hapus'),
                'assign' => $r->status !== 'done' && $user->canManageService(),
                'progress' => $r->status !== 'done',
                'reopen' => $r->status === 'done' && $user->canManageService(),
            ],
            'urls' => [
                'index' => route('admin.field-service.service-reports.index'),
                'show' => route('admin.field-service.service-reports.show', $r->id),
                'edit' => route('admin.field-service.service-reports.edit', $r->id),
                'update' => route('admin.field-service.service-reports.update', $r->id),
                'destroy' => route('admin.field-service.service-reports.destroy', $r->id),
                'assign' => route('admin.field-service.service-reports.assign', $r->id),
                'progress' => route('admin.field-service.service-reports.progress', $r->id),
                'reopen' => route('admin.field-service.service-reports.reopen', $r->id),
                'media' => route('admin.field-service.service-reports.media.store', $r->id),
                'pdf' => route('service-reports.pdf', ['report' => $r->id]),
                'pdf_download' => route('service-reports.pdf', ['report' => $r->id, 'download' => 1]),
            ],
            'status_color' => self::BADGES[$r->status] ?? 'gray',
            'inquiry_url' => $r->inquiry_id && $user->can('konten.kelola') ? route('admin.site.inquiries.show', $r->inquiry_id) : null,
            // Pekerjaan selesai yang perlu ditagih: penawaran baru terisi pelanggan dan judulnya; barang jasa dipilih di formulir.
            'quotation_url' => $r->status === 'done' && $user->can('penjualan.kelola')
                ? route('admin.sales.quotations.create', array_filter(['customer_id' => $r->customer_id, 'subject' => 'Servis '.$r->device_name.' ('.$r->dispatch_no.')']))
                : null,
        ];
    }

    /** Disk privat: tautan bertanda tangan berumur pendek (null bila disk tidak mendukung). */
    private function mediaUrl(Media $media): ?string
    {
        try {
            return $media->getTemporaryUrl(now()->addHour());
        } catch (Throwable) {
            return null;
        }
    }
}
