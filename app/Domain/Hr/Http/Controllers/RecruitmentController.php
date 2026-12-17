<?php

namespace App\Domain\Hr\Http\Controllers;

use App\Admin\Table;
use App\Domain\Hr\Models\Candidate;
use App\Domain\Hr\Models\Department;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\JobOpening;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/** Rekrutmen di back office: lowongan, kandidat per tahap, dan penerimaan yang membuat data karyawan. */
class RecruitmentController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('admin/hr/recruitment/index', [
            'table' => Table::make(JobOpening::query()->with(['department', 'supervisor'])->withCount(['candidates', 'candidates as active_count' => fn ($q) => $q->whereNotIn('stage', ['hired', 'rejected'])]), $request)
                ->search(['title'])->sortable(['id', 'title'])->defaultSort('id', 'desc')
                ->map(fn (JobOpening $o) => [
                    'id' => $o->id, 'title' => $o->title, 'department_id' => $o->department_id, 'department' => $o->department?->name, 'supervisor_id' => $o->supervisor_id, 'supervisor' => $o->supervisor?->full_name, 'headcount' => $o->headcount,
                    'description' => $o->description, 'status' => $o->status, 'candidates' => $o->candidates_count, 'active' => $o->getAttribute('active_count'),
                    'candidates_url' => route('admin.hr.recruitment.candidates.index', $o), 'update_url' => route('admin.hr.recruitment.update', $o), 'toggle_url' => route('admin.hr.recruitment.toggle', $o),
                ]),
            'departments' => Department::orderBy('name')->get(['id', 'name'])->map(fn (Department $d) => ['value' => (string) $d->id, 'label' => $d->name])->all(),
            'supervisors' => Employee::active()->orderBy('full_name')->pluck('full_name', 'id')->map(fn ($name, $id) => ['value' => (string) $id, 'label' => $name])->values()->all(),
            'urls' => ['store' => route('admin.hr.recruitment.store')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        JobOpening::create([...$this->data($request), 'created_by' => $request->user()?->id]);

        return back()->with('success', 'Lowongan dibuka.');
    }

    public function update(Request $request, JobOpening $jobOpening): RedirectResponse
    {
        $jobOpening->update($this->data($request));

        return back()->with('success', 'Lowongan disimpan.');
    }

    public function toggle(JobOpening $jobOpening): RedirectResponse
    {
        $jobOpening->update(['status' => $jobOpening->isOpen() ? 'closed' : 'open']);

        return back()->with('success', $jobOpening->isOpen() ? 'Lowongan dibuka lagi.' : 'Lowongan ditutup.');
    }

    public function candidates(Request $request, JobOpening $jobOpening): Response
    {
        $order = array_keys(Candidate::STAGES);
        $rows = $jobOpening->candidates()->with('employee')->get()->sortBy(fn (Candidate $c) => array_search($c->stage, $order, true) * 100000 + $c->id)->values();

        return Inertia::render('admin/hr/recruitment/candidates', [
            'opening' => ['id' => $jobOpening->id, 'title' => $jobOpening->title, 'status' => $jobOpening->status],
            'stages' => Candidate::STAGES,
            'employment' => Employee::EMPLOYMENT,
            'candidates' => $rows->map(fn (Candidate $c) => [
                'id' => $c->id, 'name' => $c->name, 'phone' => $c->phone, 'email' => $c->email, 'source' => $c->source, 'expected_salary' => $c->expected_salary, 'notes' => $c->notes,
                'stage' => $c->stage, 'rejection_reason' => $c->rejection_reason, 'employee_url' => $c->employee ? route('admin.hr.employees.show', $c->employee) : null,
                'next' => $c->nextStage() ? Candidate::STAGES[$c->nextStage()] : null,
                'advance_url' => $c->nextStage() ? route('admin.hr.recruitment.candidates.advance', $c) : null,
                'reject_url' => $c->isFinal() ? null : route('admin.hr.recruitment.candidates.reject', $c),
                'hire_url' => $c->stage === 'offer' ? route('admin.hr.recruitment.candidates.hire', $c) : null,
            ])->all(),
            'urls' => ['store' => route('admin.hr.recruitment.candidates.store', $jobOpening), 'back' => route('admin.hr.recruitment.index')],
        ]);
    }

    public function storeCandidate(Request $request, JobOpening $jobOpening): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'], 'phone' => ['nullable', 'string', 'max:32'], 'email' => ['nullable', 'email', 'max:150'], 'source' => ['nullable', 'string', 'max:80'],
            'expected_salary' => ['nullable', 'numeric', 'min:0', 'max:1000000000'], 'notes' => ['nullable', 'string', 'max:3000'],
        ], [], ['name' => 'nama', 'phone' => 'telepon', 'source' => 'sumber', 'expected_salary' => 'gaji yang diharapkan', 'notes' => 'catatan']);
        $jobOpening->isOpen() || abort(422, 'Lowongan sudah ditutup.');
        $jobOpening->candidates()->create([...$data, 'stage_changed_at' => now(), 'created_by' => $request->user()?->id]);

        return back()->with('success', 'Kandidat ditambahkan.');
    }

    public function advance(Candidate $candidate): RedirectResponse
    {
        $candidate->advance();

        return back()->with('success', 'Kandidat dimajukan ke tahap '.Candidate::STAGES[$candidate->stage].'.');
    }

    public function reject(Request $request, Candidate $candidate): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => 'alasan penolakan']);
        $candidate->reject($data['reason']);

        return back()->with('success', 'Kandidat ditolak.');
    }

    public function hire(Request $request, Candidate $candidate): RedirectResponse
    {
        $data = $request->validate(['join_date' => ['required', 'date'], 'employment_status' => ['required', 'string']], [], ['join_date' => 'tanggal bergabung', 'employment_status' => 'status kepegawaian']);
        $employee = $candidate->hire($request->user() ?? abort(403), Carbon::parse($data['join_date']), $data['employment_status']);

        return redirect()->route('admin.hr.employees.show', $employee)->with('success', 'Kandidat diterima dan data karyawan dibuat. Lengkapi datanya; daftar onboarding ada di menu Onboarding.');
    }

    /** @return array<string, mixed> */
    private function data(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:150'], 'department_id' => ['nullable', 'integer', 'exists:departments,id'], 'supervisor_id' => ['nullable', 'integer', 'exists:employees,id'], 'headcount' => ['required', 'integer', 'between:1,50'],
            'description' => ['nullable', 'string', 'max:5000'],
        ], [], ['title' => 'nama posisi', 'department_id' => 'departemen', 'supervisor_id' => 'atasan langsung', 'headcount' => 'jumlah dibutuhkan', 'description' => 'deskripsi']);
    }
}
