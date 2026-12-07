<?php

namespace App\Domain\Payroll\Http\Controllers;

use App\Admin\Table;
use App\Domain\Hr\Models\Employee;
use App\Domain\Payroll\Http\Requests\CompensationRequest;
use App\Domain\Payroll\Http\Requests\OpeningRequest;
use App\Domain\Payroll\Models\Compensation;
use App\Domain\Payroll\Models\Opening;
use App\Domain\Payroll\Models\PayrollComponent;
use App\Domain\Payroll\Support\Pph21;
use App\Http\Controllers\Controller;
use App\Support\Biz;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Gaji pokok, status PTKP, BPJS, dan tunjangan tetap per karyawan; serta saldo awal pajak tahun berjalan. */
class CompensationController extends Controller
{
    private const BPJS = ['bpjs_kes' => 'kes', 'bpjs_jht' => 'jht', 'bpjs_jp' => 'jp', 'bpjs_jkk' => 'jkk', 'bpjs_jkm' => 'jkm'];

    public function index(Request $request): Response
    {
        $manage = (bool) $request->user()?->can('gaji.kelola');

        // Pemegang gaji.lihat (mis. Keuangan) melihat semua karyawan aktif, tanpa pembatasan baris data karyawan.
        return Inertia::render('admin/payroll/compensations/index', [
            'table' => Table::make(Employee::query()->where('status', 'active')->with(['department', 'compensation.items']), $request)
                ->search(['employee_no', 'full_name'])->sortable(['employee_no', 'full_name'])->defaultSort('full_name', 'asc')
                ->filter('filled', fn (Builder $q, $v) => $v === 'no' ? $q->whereDoesntHave('compensation') : $q->whereHas('compensation'))
                ->map(function (Employee $e) use ($manage) {
                    $c = $e->compensation;

                    return [
                        'id' => $e->id, 'employee_no' => $e->employee_no, 'full_name' => $e->full_name, 'department' => $e->department?->name,
                        'filled' => $c !== null, 'base_salary' => $c?->base_salary,
                        'allowances' => $c?->items->sum(fn ($i) => (float) $i->amount),
                        'tax_status' => $c?->tax_status, 'bpjs' => $c ? array_keys(array_filter(self::BPJS, fn ($k, $f) => $c->{$f}, ARRAY_FILTER_USE_BOTH)) : [],
                        'url' => $manage ? route('admin.payroll.compensations.edit', $e) : null,
                    ];
                }),
            'filterOptions' => ['filled' => ['no' => 'Belum diisi', 'yes' => 'Sudah diisi']],
            'can' => ['manage' => $manage],
        ]);
    }

    public function edit(Employee $employee): Response
    {
        $comp = Compensation::with('items')->firstWhere('employee_id', $employee->id);
        $assigned = $comp?->items->pluck('component_id')->all() ?? [];
        $bpjs = [];
        foreach (array_keys(self::BPJS) as $field) {
            $bpjs[$field] = $comp->{$field} ?? true; // karyawan baru ikut semua program BPJS
        }
        $derived = Pph21::statusFor($employee->marital_status, (int) $employee->dependents);

        return Inertia::render('admin/payroll/compensations/form', [
            'employee' => [
                'id' => $employee->id, 'employee_no' => $employee->employee_no, 'full_name' => $employee->full_name, 'job_title' => $employee->job_title,
                'department' => $employee->department?->name, 'status' => $employee->status, 'status_label' => Employee::STATUSES[$employee->status] ?? $employee->status,
                'marital_label' => Employee::MARITAL[$employee->marital_status] ?? $employee->marital_status, 'dependents' => (int) $employee->dependents,
                // Hanya ada/tidaknya yang dikirim, bukan nilai NIK/NPWP-nya.
                'missing_tax_id' => blank($employee->nik) && blank($employee->npwp),
            ],
            'values' => [
                'base_salary' => $comp ? (float) $comp->base_salary : '',
                'tax_status' => $comp->tax_status ?? $derived, 'tax_borne_by' => $comp->tax_borne_by ?? 'employee',
                ...$bpjs,
                'jkk_rate' => $comp?->jkk_rate !== null ? (float) $comp->jkk_rate : '', 'notes' => $comp->notes ?? '',
                'items' => $comp?->items->map(fn ($i) => ['component_id' => (string) $i->component_id, 'amount' => (float) $i->amount])->values()->all() ?? [],
            ],
            'derivedStatus' => $derived,
            'isNew' => $comp === null,
            'options' => [
                'taxStatus' => array_combine(CompensationRequest::TAX_STATUSES, CompensationRequest::TAX_STATUSES),
                'taxBorne' => Compensation::TAX_BORNE,
                'components' => PayrollComponent::where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $assigned))->orderBy('sort')->orderBy('code')->get()
                    ->map(fn (PayrollComponent $c) => ['value' => (string) $c->id, 'label' => "{$c->code} - {$c->name}".($c->is_active ? '' : ' (nonaktif)')])->all(),
            ],
            'openings' => Opening::where('employee_id', $employee->id)->get()->mapWithKeys(fn (Opening $o) => [$o->year => [
                'months' => $o->months, 'gross' => (float) $o->gross, 'deductions' => (float) $o->deductions, 'pph21' => (float) $o->pph21,
            ]])->all(),
            'year' => (int) Biz::today()->year,
            'urls' => [
                'index' => route('admin.payroll.compensations.index'), 'update' => route('admin.payroll.compensations.update', $employee),
                'opening' => route('admin.payroll.compensations.opening', $employee), 'components' => route('admin.payroll.components.index'),
            ],
        ]);
    }

    public function update(CompensationRequest $request, Employee $employee): RedirectResponse
    {
        $data = $request->validated();
        $items = $data['items'];
        unset($data['items']);
        $data['jkk_rate'] = $data['jkk_rate'] ?? null;

        DB::transaction(function () use ($employee, $data, $items) {
            $comp = Compensation::updateOrCreate(['employee_id' => $employee->id], $data);
            $comp->items()->delete();
            $comp->items()->createMany(array_map(fn ($i) => ['component_id' => $i['component_id'], 'amount' => $i['amount']], $items));
            $comp->touch(); // item tidak bercap waktu; ini yang membuat slip yang sudah dihitung terdeteksi basi
        });

        return redirect()->route('admin.payroll.compensations.index')->with('success', "Gaji {$employee->full_name} disimpan.");
    }

    public function opening(OpeningRequest $request, Employee $employee): RedirectResponse
    {
        $data = $request->validated();
        Opening::updateOrCreate(['employee_id' => $employee->id, 'year' => $data['year']], $data);

        return back()->with('success', "Saldo awal pajak {$data['year']} untuk {$employee->full_name} disimpan.");
    }
}
