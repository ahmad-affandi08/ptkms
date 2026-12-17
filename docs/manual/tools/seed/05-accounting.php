<?php

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\Budget;
use App\Domain\Accounting\Models\FixedAsset;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Support\Chart;
use App\Domain\Accounting\Support\Depreciation;

Chart::ensure();
$acc = fn (string $code) => Account::where('code', $code)->firstOrFail();

// --- Saldo awal (jurnal manual 1 September): kas, bank, satu aset lama ---------------------------------------------------
at('2026-09-01 09:30');
as_($U['keuangan']);
$opening = Journal::record(d('2026-09-01'), 'Saldo awal pembukuan 1 September 2026 (contoh)', [
    ['account' => $acc('1100'), 'debit' => 1200000000, 'memo' => 'Saldo bank'],
    ['account' => $acc('1000'), 'debit' => 25000000, 'memo' => 'Saldo kas kecil'],
    ['account' => $acc('1500'), 'debit' => 6000000, 'memo' => 'Printer multifungsi (aset lama)'],
    ['account' => $acc('1590'), 'credit' => 3875000, 'memo' => 'Akumulasi penyusutan printer'],
    ['account' => $acc('3900'), 'credit' => 1227125000, 'memo' => 'Saldo awal modal'],
], ['kind' => 'manual', 'by' => $U['keuangan']]);
$ID['jurnal_saldo_awal'] = $opening->id;

// --- Aset tetap ---------------------------------------------------------------------------------------------------------
$asset = function (string $name, string $cat, string $acq, string $start, float $cost, float $residual, int $life, ?Account $pay, string $location, ?string $serial = null, float $opening = 0): FixedAsset {
    as_($GLOBALS['U']['keuangan']);
    $a = FixedAsset::create(['code' => FixedAsset::nextCode(), 'name' => $name, 'category' => $cat, 'serial_number' => $serial, 'location' => $location, 'acquired_on' => $acq, 'depreciation_start' => $start,
        'cost' => $cost, 'residual_value' => $residual, 'useful_life_months' => $life, 'accumulated_opening' => $opening, 'accumulated_depreciation' => $opening, 'status' => 'active']);
    $a->recordAcquisition($pay, $GLOBALS['U']['keuangan']);

    return $a;
};
at('2026-09-03 10:00');
$car = $asset('Mobil operasional servis (minibus)', 'vehicle', '2026-09-03', '2026-10-01', 285000000, 35000000, 96, $acc('1100'), 'Kantor Pusat', 'B 1234 KMS');
at('2026-09-10 10:00');
$laptop = $asset('Laptop kantor (3 unit)', 'computer', '2026-09-10', '2026-10-01', 54000000, 0, 48, $acc('1100'), 'Kantor Pusat');
at('2026-09-15 10:00');
$analyzer = $asset('Electrical safety analyzer', 'equipment', '2026-09-15', '2026-10-01', 62000000, 6000000, 96, $acc('1100'), 'Gudang Servis', 'ESA-26-0041');
$printer = $asset('Printer multifungsi (aset lama)', 'furniture', '2024-02-05', '2026-10-01', 6000000, 0, 48, null, 'Kantor Pusat', null, 3875000);
$ID += ['aset_mobil' => $car->id, 'aset_laptop' => $laptop->id, 'aset_analyzer' => $analyzer->id, 'aset_printer_dilepas' => $printer->id];

// Penyusutan Oktober dan November dijurnalkan; Desember belum (rencana penyusutan tampil di layar).
at('2026-10-31 17:00');
as_($U['keuangan']);
$depOct = Depreciation::run(d('2026-10-01'), $U['keuangan']);
at('2026-11-30 17:00');
as_($U['keuangan']);
$depNov = Depreciation::run(d('2026-11-01'), $U['keuangan']);
at('2026-12-10 10:00');
as_($U['keuangan']);
$printer->refresh()->dispose(today(), 1500000, $acc('1100'), $U['keuangan']);
$ID += ['jurnal_penyusutan_okt' => $depOct->id, 'jurnal_penyusutan_nov' => $depNov->id];

// --- Jurnal manual bulanan: biaya bank, sewa ------------------------------------------------------------------------------
foreach ([['2026-09-30', 'September', 350000], ['2026-10-31', 'Oktober', 420000], ['2026-11-30', 'November', 465000]] as [$date, $m, $amt]) {
    at("$date 16:30");
    Journal::record(d($date), "Biaya administrasi bank $m 2026", [['account' => $acc('6700'), 'debit' => $amt], ['account' => $acc('1100'), 'credit' => $amt]], ['kind' => 'manual', 'by' => $U['keuangan']]);
}
foreach ([['2026-09-01', 'September'], ['2026-10-01', 'Oktober'], ['2026-11-01', 'November'], ['2026-12-01', 'Desember']] as [$date, $m]) {
    at("$date 11:00");
    $rent = Journal::record(d($date), "Sewa kantor dan gudang $m 2026", [['account' => $acc('6100'), 'debit' => 12000000], ['account' => $acc('1100'), 'credit' => 12000000]], ['kind' => 'manual', 'by' => $U['keuangan']]);
}
$ID['jurnal_sewa_des'] = $rent->id;

// --- Anggaran 2026 ----------------------------------------------------------------------------------------------------------
at('2026-09-02 15:00');
$budget = Budget::create(['year' => 2026, 'name' => 'Anggaran Operasional 2026', 'notes' => 'Anggaran contoh untuk buku panduan.', 'created_by' => $U['keuangan']->id]);
$flat = fn (float $v) => array_fill(0, 12, $v);
$budget->replaceLines([
    ['account_id' => $acc('4000')->id, 'months' => [150e6, 150e6, 160e6, 160e6, 170e6, 170e6, 180e6, 180e6, 200e6, 200e6, 210e6, 220e6]],
    ['account_id' => $acc('5000')->id, 'months' => $flat(110e6)],
    ['account_id' => $acc('6000')->id, 'months' => $flat(55e6)],
    ['account_id' => $acc('6100')->id, 'months' => $flat(12e6)],
    ['account_id' => $acc('6200')->id, 'months' => $flat(5e6)],
    ['account_id' => $acc('6300')->id, 'months' => $flat(8e6)],
    ['account_id' => $acc('6500')->id, 'months' => $flat(10e6)],
    ['account_id' => $acc('6600')->id, 'months' => $flat(3.5e6)],
    ['account_id' => $acc('6700')->id, 'months' => $flat(0.5e6)],
]);
$ID['anggaran_2026'] = $budget->id;
