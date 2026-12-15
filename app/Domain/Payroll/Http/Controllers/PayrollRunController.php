<?php

namespace App\Domain\Payroll\Http\Controllers;

use App\Admin\Table;
use App\Domain\Accounting\Support\Ledger;
use App\Domain\Hr\Models\EmployeeLoan;
use App\Domain\Payroll\Http\Requests\PayrollRunRequest;
use App\Domain\Payroll\Models\Compensation;
use App\Domain\Payroll\Models\PayrollAdjustment;
use App\Domain\Payroll\Models\PayrollComponent;
use App\Domain\Payroll\Models\PayrollRun;
use App\Domain\Payroll\Models\Payslip;
use App\Domain\Payroll\Support\PayrollCalculator;
use App\Domain\Payroll\Support\PayrollSettings;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Bell;
use App\Support\Biz;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Periode gaji: draf → dihitung → disetujui (jurnal) → dibayar (jurnal). Yang menyetujui tidak boleh yang membuat periodenya. */
class PayrollRunController extends Controller
{
    private const BLOCKERS = [
        'saldo_awal' => 'Saldo awal PPh 21 belum diisi (masa pajak terakhir tanpa riwayat)',
        'gaji_negatif' => 'Gaji bersih negatif',
    ];

    public function index(Request $request): Response
    {
        $today = Biz::today();

        return Inertia::render('admin/payroll/runs/index', [
            'table' => Table::make(PayrollRun::query()->with('creator:id,name')->orderByDesc('year')->orderByDesc('month'), $request)
                ->search(['title'])
                ->filter('status', fn ($q, $v) => $q->where('status', $v))
                ->filter('year', fn ($q, $v) => $q->where('year', (int) $v))
                ->map(fn (PayrollRun $r) => [
                    'id' => $r->id, 'period' => $this->periodLabel($r), 'title' => $r->title, 'status' => $r->status, 'employee_count' => $r->employee_count,
                    'total_gross' => $r->total_gross, 'total_pph21' => $r->total_pph21, 'total_net' => $r->total_net, 'creator' => $r->creator?->name,
                    'url' => route('admin.payroll.runs.show', $r),
                ])->get(),
            'filterOptions' => [
                'status' => PayrollRun::STATUSES,
                'year' => PayrollRun::orderByDesc('year')->distinct()->pluck('year')->mapWithKeys(fn ($y) => [(string) $y => (string) $y])->all(),
            ],
            'months' => PayrollRunRequest::MONTHS,
            'defaults' => ['year' => $today->year, 'month' => (string) $today->month],
            'urls' => ['store' => $request->user()->can('gaji.kelola') ? route('admin.payroll.runs.store') : null],
        ]);
    }

    public function store(PayrollRunRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $year = (int) $data['year'];
        $month = (int) $data['month'];
        $payDay = min(max((int) PayrollSettings::get('pay_day'), 1), CarbonImmutable::create($year, $month, 1)->daysInMonth);

        $run = PayrollRun::create([
            'year' => $year, 'month' => $month, 'title' => filled($data['title'] ?? null) ? $data['title'] : 'Gaji '.PayrollRunRequest::MONTHS[$month].' '.$year,
            'pay_date' => CarbonImmutable::create($year, $month, $payDay)->toDateString(), 'created_by' => $request->user()->id,
        ]);

        return redirect()->route('admin.payroll.runs.show', $run)->with('success', 'Periode gaji dibuat. Isi penyesuaian atau THR bila perlu, lalu hitung.');
    }

    public function show(Request $request, PayrollRun $run): Response
    {
        $user = $request->user();
        $run->load(['creator:id,name', 'approver:id,name']);
        $payer = $run->paid_by ? User::find($run->paid_by)?->name : null;
        $slips = $run->payslips()->orderBy('employee_name')->get();
        $stale = $this->staleReason($run);
        $blockers = $slips->filter(fn (Payslip $s) => ! empty($s->details['blocker']));
        $own = $run->created_by !== null && $run->created_by === $user->id;
        $manage = $user->can('gaji.kelola') && $run->isEditable();
        $approve = $user->can('gaji.setujui') && $run->status === 'calculated';
        $firstDay = CarbonImmutable::create($run->year, $run->month, 1);

        // Alasan persetujuan belum bisa dilakukan (hanya untuk yang berhak menyetujui), supaya tombolnya tidak membingungkan.
        $approveNote = match (true) {
            ! $approve => null,
            $own => 'Anda yang membuat periode ini, jadi persetujuannya harus dari pengguna lain (Keuangan atau Direktur).',
            $blockers->isNotEmpty() => 'Ada '.$blockers->count().' slip yang harus diperbaiki dulu (lihat peringatan di atas).',
            $stale !== null => $stale,
            default => null,
        };

        return Inertia::render('admin/payroll/runs/show', [
            'run' => [
                'id' => $run->id, 'title' => $run->title, 'period' => $this->periodLabel($run), 'status' => $run->status, 'pay_date' => $run->pay_date?->toDateString(),
                'thr_reference' => $run->thr_reference?->toDateString(), 'employee_count' => $run->employee_count, 'total_gross' => $run->total_gross,
                'total_employer_bpjs' => $run->total_employer_bpjs, 'total_pph21' => $run->total_pph21, 'total_net' => $run->total_net,
                'creator' => $run->creator?->name, 'approver' => $run->approver?->name, 'payer' => $payer, 'calculated_at' => $run->calculated_at?->toDateTimeString(),
                'approved_at' => $run->approved_at?->toDateTimeString(), 'paid_at' => $run->paid_at?->toDateTimeString(), 'has_slips' => $slips->isNotEmpty(),
                'stale' => $run->status === 'draft' && $run->calculated_at ? 'Penyesuaian atau THR berubah sejak dihitung. Hitung ulang agar slip di bawah terbarui.' : ($run->status === 'calculated' ? $stale : null),
            ],
            'slips' => $slips->map(fn (Payslip $s) => [
                'id' => $s->id, 'employee' => $s->employee_name, 'employee_no' => $s->employee_no, 'department' => $s->department, 'gross_cash' => $s->gross_cash,
                'bpjs_employee' => (float) $s->kes_employee + (float) $s->jht_employee + (float) $s->jp_employee, 'pph21' => $s->pph21, 'deductions_other' => $s->deductions_other,
                'net_pay' => $s->net_pay, 'blocker' => $s->details['blocker'] ?? null, 'warnings' => $s->details['warnings'] ?? [], 'url' => route('admin.payroll.payslips.show', $s),
            ])->values()->all(),
            'totals' => [
                'gross_cash' => $slips->sum(fn (Payslip $s) => (float) $s->gross_cash),
                'bpjs_employee' => $slips->sum(fn (Payslip $s) => (float) $s->kes_employee + (float) $s->jht_employee + (float) $s->jp_employee),
                'pph21' => $slips->sum(fn (Payslip $s) => (float) $s->pph21), 'deductions_other' => $slips->sum(fn (Payslip $s) => (float) $s->deductions_other),
                'net_pay' => $slips->sum(fn (Payslip $s) => (float) $s->net_pay),
            ],
            'blocker_labels' => self::BLOCKERS,
            'adjustments' => $run->adjustments()->with('employee:id,full_name')->orderBy('id')->get()->map(fn (PayrollAdjustment $a) => [
                'id' => $a->id, 'employee' => $a->employee->full_name, 'kind' => $a->kind, 'type' => PayrollAdjustment::TYPES[$a->type] ?? $a->type, 'label' => $a->label,
                'amount' => $a->amount, 'taxable' => $a->kind === 'earning' ? $a->taxable : null,
                'delete_url' => $manage && ! $a->employee_loan_id ? route('admin.payroll.runs.adjustments.destroy', [$run, $a]) : null,
            ])->all(),
            'adjustmentOptions' => [
                'employees' => $manage ? AdjustmentController::employeesFor($run)->map(fn ($e) => ['value' => (string) $e->id, 'label' => $e->full_name])->all() : [],
                'earning_types' => ['bonus' => 'Bonus', 'thr' => 'THR', 'other' => 'Lainnya'],
                'deduction_types' => ['kasbon' => 'Kasbon / cicilan pinjaman', 'potongan' => 'Potongan lain', 'other' => 'Lainnya'],
            ],
            'can' => [
                'calculate' => $manage, 'thr' => $manage, 'adjust' => $manage, 'delete' => $manage,
                'approve' => $approve && $approveNote === null, 'approve_note' => $approveNote,
                'pay' => $user->can('gaji.setujui') && $run->status === 'approved',
                'bank_csv' => $user->can('gaji.setujui') && $run->isPublished(), 'recap_csv' => $slips->isNotEmpty(),
            ],
            'defaults' => ['thr_reference' => ($run->thr_reference ?? Biz::today())->toDateString(), 'pay_date' => max(Biz::today(), $firstDay)->toDateString(), 'pay_min' => $firstDay->toDateString()],
            'urls' => [
                'index' => route('admin.payroll.runs.index'), 'calculate' => route('admin.payroll.runs.calculate', $run), 'thr' => route('admin.payroll.runs.thr', $run),
                'approve' => route('admin.payroll.runs.approve', $run), 'pay' => route('admin.payroll.runs.pay', $run), 'destroy' => route('admin.payroll.runs.destroy', $run),
                'adjustments' => route('admin.payroll.runs.adjustments.store', $run), 'recap_csv' => route('admin.payroll.runs.recap-csv', $run), 'bank_csv' => route('admin.payroll.runs.bank-csv', $run),
            ],
        ]);
    }

    public function destroy(PayrollRun $run): RedirectResponse
    {
        DB::transaction(function () use ($run) {
            PayrollRun::lockEditable($run, 'Periode yang sudah disetujui tidak bisa dihapus.')->delete(); // slip, baris slip, dan penyesuaian ikut terhapus (cascade)
        });

        return redirect()->route('admin.payroll.runs.index')->with('success', 'Periode gaji dihapus.');
    }

    public function calculate(PayrollRun $run): RedirectResponse
    {
        $run = PayrollCalculator::calculate($run);
        $blocked = $run->payslips()->get()->filter(fn (Payslip $s) => ! empty($s->details['blocker']))->count();
        $back = back()->with('success', "Slip dihitung untuk {$run->employee_count} karyawan.");

        return $blocked > 0 ? $back->with('warning', "{$blocked} slip perlu diperbaiki sebelum periode bisa disetujui.") : $back;
    }

    public function thr(Request $request, PayrollRun $run): RedirectResponse
    {
        $data = $request->validate(['reference' => ['required', 'date']], [], ['reference' => 'tanggal hari raya']);
        $count = PayrollCalculator::fillThr($run, CarbonImmutable::parse($data['reference']));
        $run->status === 'calculated' && $run->update(['status' => 'draft']);

        return $count > 0
            ? back()->with('success', "THR diisi untuk {$count} karyawan. Hitung ulang periode agar slip memuatnya.")
            : back()->with('warning', 'Tidak ada karyawan yang berhak THR pada tanggal itu (masa kerja kurang dari satu bulan).');
    }

    public function approve(Request $request, PayrollRun $run): RedirectResponse
    {
        DB::transaction(function () use ($request, $run) {
            $run = PayrollRun::lockForUpdate()->findOrFail($run->id);
            $run->status === 'calculated' || throw new DomainException('Hanya periode yang sudah dihitung yang bisa disetujui.');
            $run->created_by !== null && $run->created_by === $request->user()->id && throw new DomainException('Anda yang membuat periode ini, jadi tidak bisa menyetujuinya. Minta Keuangan atau Direktur lain menyetujui.');

            $blocked = $run->payslips()->get()->filter(fn (Payslip $s) => ! empty($s->details['blocker']));
            if ($blocked->isNotEmpty()) {
                $names = [];
                foreach ($blocked as $slip) {
                    $names[(string) $slip->details['blocker']][] = $slip->employee_name;
                }
                $reasons = [];
                foreach ($names as $code => $who) {
                    $reasons[] = (self::BLOCKERS[$code] ?? $code).': '.implode(', ', $who);
                }
                throw new DomainException("Ada {$blocked->count()} slip yang harus diperbaiki sebelum disetujui. ".implode('; ', $reasons).'.');
            }
            ($stale = $this->staleReason($run)) && throw new DomainException($stale);

            Ledger::payroll($run);
            EmployeeLoan::recordRepayments($run);
            $run->update(['status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now()]);
        });

        // Karyawan diberi tahu (lonceng + push) bahwa slipnya terbit; satu pemberitahuan per slip.
        $run->payslips()->with('employee.user')->get()->each(fn (Payslip $s) => Bell::send($s->employee?->user, 'Slip gaji terbit', "Slip {$run->title} sudah bisa dibuka.", route('admin.mobile.slip'), 'Buka slip', route('admin.mobile.slip', absolute: false)));

        return back()->with('success', 'Periode gaji disetujui dan dijurnalkan. Slip kini terlihat oleh karyawan.');
    }

    public function pay(Request $request, PayrollRun $run): RedirectResponse
    {
        $min = CarbonImmutable::create($run->year, $run->month, 1)->toDateString();
        $data = $request->validate(['pay_date' => ['required', 'date', "after_or_equal:{$min}"]], ['pay_date.after_or_equal' => 'Tanggal bayar tidak boleh sebelum bulan periode gaji.'], ['pay_date' => 'tanggal bayar']);

        DB::transaction(function () use ($request, $run, $data) {
            $run = PayrollRun::lockForUpdate()->findOrFail($run->id);
            $run->status === 'approved' || throw new DomainException('Hanya periode yang sudah disetujui yang bisa ditandai dibayar.');

            $run->update(['pay_date' => $data['pay_date']]);
            Ledger::payrollPayment($run);
            $run->update(['status' => 'paid', 'paid_by' => $request->user()->id, 'paid_at' => now()]);
        });

        return back()->with('success', 'Periode gaji ditandai sudah dibayar dan jurnal pembayaran dicatat.');
    }

    private function periodLabel(PayrollRun $run): string
    {
        return PayrollRunRequest::MONTHS[$run->month].' '.$run->year;
    }

    /**
     * Alasan slip periode ini basi (dihitung sebelum data sumbernya berubah), atau null. Yang dibandingkan: penyesuaian, gaji karyawan, dan komponen gaji
     * terhadap waktu hitung. Item gaji tidak punya cap waktu sendiri, jadi perubahannya hanya terdeteksi bila gaji karyawannya ikut diperbarui.
     */
    private function staleReason(PayrollRun $run): ?string
    {
        $at = $run->calculated_at;
        if (! $at) {
            return null;
        }
        $newer = fn ($q) => $q->where('updated_at', '>', $at)->orWhere('created_at', '>', $at);
        $changed = $run->adjustments()->where($newer)->exists() || Compensation::where($newer)->exists() || PayrollComponent::where($newer)->exists();

        return $changed ? 'Penyesuaian atau data gaji karyawan berubah setelah periode dihitung. Hitung ulang dulu.' : null;
    }
}
