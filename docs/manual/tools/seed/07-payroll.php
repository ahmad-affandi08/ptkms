<?php

use App\Domain\Accounting\Support\Ledger;
use App\Domain\Hr\Models\EmployeeLoan;
use App\Domain\Payroll\Models\Compensation;
use App\Domain\Payroll\Models\PayrollAdjustment;
use App\Domain\Payroll\Models\PayrollComponent;
use App\Domain\Payroll\Models\PayrollRun;
use App\Domain\Payroll\Models\Payslip;
use App\Domain\Payroll\Support\PayrollCalculator;

// --- Komponen dan gaji karyawan ---------------------------------------------------------------------------------------------
at('2026-09-02 10:00');
as_($U['sdm']);
$comp = [];
foreach ([['TUNJ-JABATAN', 'Tunjangan Jabatan', true, true], ['TUNJ-TRANSPORT', 'Tunjangan Transportasi', false, true], ['TUNJ-MAKAN', 'Tunjangan Makan', false, true], ['TUNJ-LAPANGAN', 'Tunjangan Lapangan', false, true]] as $i => [$code, $name, $inWage, $taxable]) {
    $comp[$code] = PayrollComponent::create(['code' => $code, 'name' => $name, 'in_wage' => $inWage, 'taxable' => $taxable, 'is_active' => true, 'sort' => $i]);
}
// kunci => [gaji pokok, status pajak, tunjangan jabatan, transport, makan, lapangan]
$pay = [
    'direktur' => [35000000, 'K/2', 12000000, 1500000, 1200000, 0], 'manajer' => [18000000, 'K/1', 5000000, 1200000, 900000, 0], 'sales' => [9000000, 'K/0', 0, 1000000, 800000, 1500000],
    'teknisi' => [10500000, 'K/2', 1000000, 1000000, 800000, 2000000], 'teknisi2' => [7500000, 'TK/0', 0, 900000, 700000, 1500000], 'gudang' => [6500000, 'TK/0', 0, 700000, 600000, 0],
    'keuangan' => [8000000, 'K/1', 500000, 800000, 700000, 0], 'sdm' => [7500000, 'K/0', 500000, 800000, 700000, 0], 'karyawan' => [5800000, 'TK/0', 0, 600000, 600000, 0],
    'gudang2' => [5200000, 'TK/0', 0, 600000, 500000, 0], 'admin2' => [5500000, 'TK/0', 0, 600000, 500000, 0], 'nadia' => [5000000, 'TK/0', 0, 500000, 500000, 0],
];
$setComp = function (string $key, array $v) use ($E, $comp) {
    [$base, $tax, $jab, $trans, $meal, $field] = $v;
    $c = Compensation::updateOrCreate(['employee_id' => $E[$key]->id], ['base_salary' => $base, 'tax_status' => $tax, 'tax_borne_by' => 'employee', 'bpjs_kes' => true, 'bpjs_jht' => true, 'bpjs_jp' => true, 'bpjs_jkk' => true, 'bpjs_jkm' => true]);
    $c->items()->delete();
    foreach ([['TUNJ-JABATAN', $jab], ['TUNJ-TRANSPORT', $trans], ['TUNJ-MAKAN', $meal], ['TUNJ-LAPANGAN', $field]] as [$code, $amount]) {
        $amount > 0 && $c->items()->create(['component_id' => $comp[$code]->id, 'amount' => $amount]);
    }
    $c->touch();
};
foreach ($pay as $key => $v) {
    $setComp($key, $v);
}

// --- Pinjaman karyawan ------------------------------------------------------------------------------------------------------------
$loan1 = (function () use ($E, $U) {
    at('2026-10-05 09:00');
    $l = EmployeeLoan::file($E['karyawan'], 3000000, 6, 'Biaya sekolah anak.');
    at('2026-10-06 09:30');
    $l->approve($U['sdm'], 'Disetujui; cicilan mulai November.');
    at('2026-10-07 10:00');
    $l->refresh()->createVoucher($U['keuangan']);

    return $l->refresh();
})();
$loan2 = (function () use ($E, $U) {
    at('2026-11-20 09:00');
    $l = EmployeeLoan::file($E['teknisi'], 20000000, 12, 'Renovasi rumah.');
    at('2026-11-21 10:00');
    $l->reject($U['sdm'], 'Melebihi batas tiga kali upah tetap sebulan setelah dikurangi kewajiban lain; ajukan jumlah lebih kecil.');

    return $l->refresh();
})();
$loan3 = (function () use ($E) {
    at('2026-12-12 09:00');

    return EmployeeLoan::file($E['gudang'], 2000000, 4, 'Perbaikan sepeda motor untuk kerja.');
})();
$ID += ['pinjaman_berjalan' => $loan1->id, 'pinjaman_ditolak' => $loan2->id, 'pinjaman_menunggu' => $loan3->id];

// --- Periode gaji -------------------------------------------------------------------------------------------------------------------
$run = function (int $year, int $month, string $created, ?string $approve, ?string $pay, array $extra = []) use ($U, &$ID): PayrollRun {
    at($created);
    as_($U['sdm']);
    $r = PayrollRun::create(['year' => $year, 'month' => $month, 'title' => 'Gaji '.['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'][$month]." $year",
        'pay_date' => sprintf('%d-%02d-25', $year, $month), 'created_by' => $U['sdm']->id]);
    foreach ($extra as [$emp, $kind, $type, $label, $amount]) {
        PayrollAdjustment::create(['payroll_run_id' => $r->id, 'employee_id' => $emp, 'kind' => $kind, 'type' => $type, 'label' => $label, 'amount' => $amount, 'taxable' => $kind === 'earning', 'created_by' => $U['sdm']->id]);
    }
    $r->refresh();
    PayrollCalculator::calculate($r);
    $r->refresh();
    if ($approve) {
        at($approve);
        as_($U['direktur']);
        $r->payslips()->get()->filter(fn (Payslip $s) => ! empty($s->details['blocker']))->each(fn ($s) => throw new RuntimeException("Slip {$s->employee_name} terblokir: {$s->details['blocker']}"));
        Ledger::payroll($r);
        EmployeeLoan::recordRepayments($r);
        $r->update(['status' => 'approved', 'approved_by' => $U['direktur']->id, 'approved_at' => now()]);
    }
    if ($pay) {
        at($pay);
        $r->update(['pay_date' => today()]);
        Ledger::payrollPayment($r);
        $r->update(['status' => 'paid', 'paid_by' => $U['direktur']->id, 'paid_at' => now()]);
    }

    return $r->refresh();
};
$octRun = $run(2026, 10, '2026-10-20 09:00', '2026-10-24 14:00', '2026-10-25 09:30', [[$E['sales']->id, 'earning', 'bonus', 'Bonus penjualan September', 1500000]]);
// Saldo awal pajak Januari–September (perusahaan baru memakai aplikasi ini mulai Oktober): meniru slip Oktober sebanyak 9 bulan.
foreach ($octRun->payslips as $slip) {
    App\Domain\Payroll\Models\Opening::create(['employee_id' => $slip->employee_id, 'year' => 2026, 'months' => 9, 'gross' => 9 * $slip->taxable_gross, 'deductions' => 9 * ($slip->jht_employee + $slip->jp_employee), 'pph21' => 9 * $slip->pph21]);
}
$novRun = $run(2026, 11, '2026-11-20 09:00', '2026-11-24 14:00', '2026-11-25 09:30', [[$E['teknisi']->id, 'earning', 'bonus', 'Bonus penyelesaian instalasi Makassar', 1000000], [$E['gudang']->id, 'deduction', 'potongan', 'Selisih stok gudang', 150000]]);
$decRun = $run(2026, 12, '2026-12-15 09:00', null, null, [[$E['sales']->id, 'earning', 'bonus', 'Bonus target kuartal IV', 2500000]]);
$ID += ['gaji_okt_dibayar' => $octRun->id, 'gaji_nov_dibayar' => $novRun->id, 'gaji_des_dihitung' => $decRun->id];
