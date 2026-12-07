<?php

namespace App\Domain\Hr\Http\Controllers;

use App\Admin\Table;
use App\Domain\Hr\Http\Requests\EmployeeRequest;
use App\Domain\Hr\Models\Department;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\EmployeeContract;
use App\Domain\Hr\Models\WorkLocation;
use App\Domain\Hr\Models\WorkSchedule;
use App\Domain\System\Support\Accounts;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Access;
use App\Support\Biz;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class EmployeeController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        // Seperti panel lama, daftar dibuka pada karyawan aktif; "Semua status" menampilkan yang sudah berhenti juga.
        $request->query->has('filters') || $request->query->set('filters', ['status' => 'active']);

        return Inertia::render('admin/hr/employees/index', [
            'table' => Table::make(Employee::visibleTo($user)->with(['department', 'manager', 'media']), $request)
                ->search(['employee_no', 'full_name'])
                ->sortable(['employee_no', 'full_name', 'join_date'])
                ->defaultSort('full_name')
                ->filter('status', fn (Builder $q, $v) => $v === 'all' ? $q : $q->where('status', $v))
                ->filter('department_id', fn (Builder $q, $v) => $q->where('department_id', $v))
                ->filter('employment_status', fn (Builder $q, $v) => $q->where('employment_status', $v))
                ->map(fn (Employee $e) => [
                    'id' => $e->id, 'employee_no' => $e->employee_no, 'full_name' => $e->full_name, 'job_title' => $e->job_title, 'photo_url' => $e->photoUrl(),
                    'department' => $e->department?->name, 'manager' => $e->manager?->full_name,
                    'employment_status' => $e->employment_status, 'employment_label' => Employee::EMPLOYMENT[$e->employment_status] ?? $e->employment_status,
                    'join_date' => $e->join_date?->toDateString(), 'status' => $e->status, 'status_label' => Employee::STATUSES[$e->status] ?? $e->status,
                    'url' => route('admin.hr.employees.show', $e),
                    'edit_url' => $user->can('karyawan.kelola') ? route('admin.hr.employees.edit', $e) : null,
                ]),
            'filterOptions' => [
                'status' => [...Employee::STATUSES, 'all' => 'Semua status'], 'employment' => Employee::EMPLOYMENT,
                'departments' => Department::orderBy('name')->pluck('name', 'id')->all(),
            ],
            'urls' => ['create' => $user->can('karyawan.kelola') ? route('admin.hr.employees.create') : null],
        ]);
    }

    public function show(Request $request, Employee $employee): Response
    {
        $user = $request->user();
        $employee->load(['department', 'manager', 'schedule', 'location', 'user']);
        $manage = $user->can('karyawan.kelola');
        $sensitive = $user->can('karyawan.data-sensitif');
        $pkwt = EmployeeContract::where('employee_id', $employee->id)->where('type', 'pkwt')->get()->sum(fn (EmployeeContract $c) => $c->end_date ? $c->start_date->diffInDays($c->end_date) : 0);

        return Inertia::render('admin/hr/employees/show', [
            'employee' => [
                ...$employee->only(['id', 'employee_no', 'full_name', 'gender', 'religion', 'birth_place', 'marital_status', 'dependents', 'phone', 'personal_email', 'address',
                    'emergency_name', 'emergency_relation', 'emergency_phone', 'job_title', 'employment_status', 'attendance_mode', 'status', 'end_reason', 'notes']),
                'birth_date' => $employee->birth_date?->toDateString(), 'join_date' => $employee->join_date?->toDateString(),
                'contract_end_date' => $employee->contract_end_date?->toDateString(), 'end_date' => $employee->end_date?->toDateString(),
                'department' => $employee->department?->name, 'manager' => $employee->manager?->full_name, 'schedule' => $employee->schedule?->name,
                'location' => $employee->location?->name, 'account' => $employee->user?->email,
                'employment_label' => Employee::EMPLOYMENT[$employee->employment_status] ?? $employee->employment_status,
                'attendance_label' => Employee::ATTENDANCE_MODES[$employee->attendance_mode] ?? $employee->attendance_mode,
                'status_label' => Employee::STATUSES[$employee->status] ?? $employee->status,
                'marital_label' => Employee::MARITAL[$employee->marital_status] ?? $employee->marital_status,
                'photo_url' => $employee->photoUrl(), 'photo_full_url' => $employee->photoUrl(full: true),
            ],
            'sensitive' => $sensitive ? $employee->only(['nik', 'npwp', 'bpjs_kesehatan_no', 'bpjs_ketenagakerjaan_no', 'bank_name', 'bank_account_no', 'bank_account_name']) : null,
            'contracts' => $employee->contracts->map(fn (EmployeeContract $c) => [
                'id' => $c->id, 'type' => $c->type, 'type_label' => Employee::EMPLOYMENT[$c->type] ?? $c->type, 'number' => $c->number, 'notes' => $c->notes,
                'start_date' => $c->start_date->toDateString(), 'end_date' => $c->end_date?->toDateString(),
                'update_url' => route('admin.hr.contracts.update', $c), 'destroy_url' => route('admin.hr.contracts.destroy', $c),
            ])->values(),
            'contractNote' => $pkwt ? 'Total PKWT: '.round($pkwt / 365, 1).' tahun (batas 5 tahun termasuk perpanjangan). Uang kompensasi PKWT: 1 bulan upah per 12 bulan masa kerja.' : null,
            'documents' => $sensitive ? $this->documents($employee, $manage) : [],
            'can' => ['manage' => $manage, 'account' => $manage && ! $employee->user_id && $employee->status === 'active', 'offboard' => $manage && $employee->status === 'active'],
            'options' => ['employment' => Employee::EMPLOYMENT, 'offboard' => ['resigned' => 'Mengundurkan diri', 'terminated' => 'Diberhentikan']],
            'urls' => [
                'index' => route('admin.hr.employees.index'), 'edit' => $manage ? route('admin.hr.employees.edit', $employee) : null,
                'account' => route('admin.hr.employees.account', $employee), 'offboard' => route('admin.hr.employees.offboard', $employee),
                'contracts' => route('admin.hr.employees.contracts.store', $employee),
            ],
            'defaults' => ['account_email' => $employee->personal_email ?? '', 'today' => Biz::today()->toDateString()],
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request, null);
    }

    public function edit(Request $request, Employee $employee): Response
    {
        return $this->form($request, $employee);
    }

    public function store(EmployeeRequest $request): RedirectResponse
    {
        $employee = Employee::create($request->employeeData());
        $this->attachDocuments($request, $employee);
        $this->syncPhoto($request, $employee);

        return redirect()->route('admin.hr.employees.show', $employee)->with('success', 'Karyawan ditambahkan.');
    }

    public function update(EmployeeRequest $request, Employee $employee): RedirectResponse
    {
        $employee->update($request->employeeData());
        $this->attachDocuments($request, $employee);
        $this->syncPhoto($request, $employee);

        return redirect()->route('admin.hr.employees.show', $employee)->with('success', 'Data karyawan disimpan.');
    }

    /**
     * SDM membuat akun login untuk karyawan. Akun ini tanpa hak akses apa pun (hanya layanan mandiri karyawan), jadi aman
     * dibuat tanpa Admin Sistem; kata sandinya diatur sendiri lewat tautan email.
     */
    public function account(Request $request, Employee $employee): RedirectResponse
    {
        abort_if($employee->user_id || $employee->status !== 'active', 403);
        $data = $request->validate(['email' => ['required', 'email', 'max:190', 'unique:users,email']], [], ['email' => 'email kerja']);

        $user = DB::transaction(function () use ($employee, $data) {
            $user = User::create(['name' => $employee->full_name, 'email' => $data['email'], 'password' => Str::random(40), 'is_active' => true]);
            $user->assignRole(Access::KARYAWAN);
            $employee->update(['user_id' => $user->id]);

            return $user;
        });
        $user->sendPasswordResetNotification(Password::broker()->createToken($user));

        return back()->with('success', "Akun dibuat. Tautan pembuatan kata sandi dikirim ke {$data['email']}.");
    }

    /** Karyawan berhenti: status dan tanggalnya dicatat, akun login langsung dinonaktifkan. */
    public function offboard(Request $request, Employee $employee): RedirectResponse
    {
        abort_if($employee->status !== 'active', 403);
        $data = $request->validate([
            'status' => ['required', 'in:resigned,terminated'], 'end_date' => ['required', 'date'], 'end_reason' => ['nullable', 'string', 'max:255'],
        ], [], ['status' => 'jenis', 'end_date' => 'tanggal berhenti', 'end_reason' => 'alasan']);

        // Akun Direktur, pemegang pengguna.kelola, dan Direktur aktif terakhir tidak boleh dimatikan oleh SDM lewat offboard.
        $account = $employee->user;
        $account && ! Accounts::offboardable($request->user() ?? abort(403), $account)
            && throw new DomainException('Akun login karyawan ini adalah akun pengelola tertinggi (Direktur atau pengelola pengguna). Minta Admin Sistem atau Direktur menanganinya.');

        $employee->update($data);
        $account?->update(['is_active' => false]);

        return back()->with('success', 'Karyawan dinonaktifkan.'.($employee->user ? ' Akun login juga dinonaktifkan.' : ''));
    }

    /** Foto profil dari disk privat; `?size=full` untuk aslinya. Karyawan yang tak terlihat pengguna ini sudah 404 lewat pengikat rute. */
    public function photo(Request $request, Employee $employee): BinaryFileResponse
    {
        $media = $employee->getFirstMedia('photo');
        if ($media === null) {
            abort(404);
        }
        $path = $request->query('size') !== 'full' && $media->hasGeneratedConversion('thumb') ? $media->getPath('thumb') : $media->getPath();

        return response()->file($path, ['Cache-Control' => 'private, max-age=86400']);
    }

    public function document(Employee $employee, int $document): BinaryFileResponse
    {
        $media = $employee->media()->where('collection_name', 'documents')->findOrFail($document);

        return response()->file($media->getPath(), ['Content-Disposition' => 'inline; filename="'.addslashes($media->file_name).'"']);
    }

    public function destroyDocument(Employee $employee, int $document): RedirectResponse
    {
        $employee->media()->where('collection_name', 'documents')->findOrFail($document)->delete();

        return back()->with('success', 'Berkas dihapus.');
    }

    private function attachDocuments(EmployeeRequest $request, Employee $employee): void
    {
        foreach ($request->file('documents', []) as $file) {
            $employee->addMedia($file)->toMediaCollection('documents');
        }
    }

    private function syncPhoto(EmployeeRequest $request, Employee $employee): void
    {
        if ($request->hasFile('photo')) {
            $employee->addMediaFromRequest('photo')->toMediaCollection('photo');
        } elseif ($request->boolean('remove_photo')) {
            $employee->clearMediaCollection('photo');
        }
    }

    /** @return list<array<string, mixed>> */
    private function documents(Employee $employee, bool $manage): array
    {
        return array_values($employee->getMedia('documents')->map(fn (Media $m) => [
            'id' => $m->id, 'name' => $m->file_name, 'size' => $m->size,
            'url' => route('admin.hr.employees.documents.show', [$employee, $m->id]),
            'destroy_url' => $manage ? route('admin.hr.employees.documents.destroy', [$employee, $m->id]) : null,
        ])->all());
    }

    private function form(Request $request, ?Employee $employee): Response
    {
        $sensitive = $request->user()->can('karyawan.data-sensitif');
        $dates = fn (?Employee $e, string ...$fields) => collect($fields)->mapWithKeys(fn ($f) => [$f => ($e->{$f} ?? null)?->toDateString() ?? ''])->all();
        $text = fn (?Employee $e, string ...$fields) => collect($fields)->mapWithKeys(fn ($f) => [$f => (string) ($e->{$f} ?? '')])->all();
        $id = fn (?Employee $e, string ...$fields) => collect($fields)->mapWithKeys(fn ($f) => [$f => (string) ($e->{$f} ?? '')])->all();

        return Inertia::render('admin/hr/employees/form', [
            'employee' => $employee ? ['id' => $employee->id, 'full_name' => $employee->full_name, 'user_id' => $employee->user_id, 'photo_url' => $employee->photoUrl(), 'documents' => $request->user()?->can('karyawan.data-sensitif') ? $this->documents($employee, true) : []] : null,
            'values' => [
                ...$text($employee, 'full_name', 'gender', 'religion', 'birth_place', 'marital_status', 'phone', 'personal_email', 'address', 'emergency_name', 'emergency_relation',
                    'emergency_phone', 'employee_no', 'job_title', 'end_reason', 'notes'),
                ...$dates($employee, 'birth_date', 'join_date', 'contract_end_date', 'end_date'),
                ...$id($employee, 'user_id', 'department_id', 'manager_id', 'work_schedule_id', 'work_location_id'),
                'dependents' => $employee->dependents ?? 0,
                'employment_status' => $employee->employment_status ?? 'pkwtt', 'attendance_mode' => $employee->attendance_mode ?? 'office', 'status' => $employee->status ?? 'active',
                'documents' => [], 'photo' => null, 'remove_photo' => false,
                ...($sensitive ? $text($employee, 'nik', 'npwp', 'bpjs_kesehatan_no', 'bpjs_ketenagakerjaan_no', 'bank_name', 'bank_account_no', 'bank_account_name') : []),
            ],
            'options' => [
                'gender' => ['L' => 'Laki-laki', 'P' => 'Perempuan'], 'religion' => Employee::RELIGIONS, 'marital' => Employee::MARITAL,
                'employment' => Employee::EMPLOYMENT, 'attendance_modes' => Employee::ATTENDANCE_MODES, 'statuses' => Employee::STATUSES,
                'users' => User::whereDoesntHave('employee')->when($employee?->user_id, fn ($q, $uid) => $q->orWhere('id', $uid))->orderBy('name')->pluck('name', 'id')->all(),
                'departments' => Department::orderBy('name')->pluck('name', 'id')->all(),
                'managers' => Employee::active()->when($employee, fn ($q) => $q->whereKeyNot($employee->id))->orderBy('full_name')->pluck('full_name', 'id')->all(),
                'schedules' => WorkSchedule::orderBy('name')->pluck('name', 'id')->all(),
                'locations' => WorkLocation::where('is_active', true)->when($employee?->work_location_id, fn ($q, $lid) => $q->orWhere('id', $lid))->orderBy('name')->pluck('name', 'id')->all(),
            ],
            'canSensitive' => $sensitive,
            'urls' => [
                'index' => route('admin.hr.employees.index'),
                'submit' => $employee ? route('admin.hr.employees.update', $employee) : route('admin.hr.employees.store'),
                'cancel' => $employee ? route('admin.hr.employees.show', $employee) : route('admin.hr.employees.index'),
            ],
        ]);
    }
}
