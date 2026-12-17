<?php

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\BankReconciliation;
use App\Domain\Accounting\Models\FinanceVoucher;
use App\Domain\Hr\Support\LeaveLedger;
use App\Support\Money;
use Illuminate\Support\Carbon;

// --- Voucher dari klaim, pinjaman, dan dinas: diperiksa Manajer, ditandatangani Direktur -------------------------------------------------
$pipeline = function (FinanceVoucher $v, string $submitAt, string $approveAt, ?string $signAt) use ($U) {
    at($submitAt); $v->refresh()->submit($U['keuangan']);
    at($approveAt); $v->refresh()->approve($U['manajer'], fakeImage('QR Disetujui', 'png'));
    if ($signAt) {
        at($signAt);
        $v->refresh()->sign($U['direktur'], fakeImage('QR Diterima', 'png'));
    }
};
$pipeline(FinanceVoucher::findOrFail($k1->refresh()->finance_voucher_id), '2026-10-23 10:30', '2026-10-23 14:00', '2026-10-26 09:00');
$pipeline(FinanceVoucher::findOrFail($loan1->refresh()->finance_voucher_id), '2026-10-07 10:30', '2026-10-07 15:00', '2026-10-08 09:00');
$pipeline(FinanceVoucher::findOrFail($t1->refresh()->finance_voucher_id), '2026-11-02 10:30', '2026-11-03 09:00', '2026-11-04 09:00');
$ID += ['voucher_klaim_selesai' => $k1->finance_voucher_id, 'voucher_pinjaman_selesai' => $loan1->finance_voucher_id, 'voucher_dinas_selesai' => $t1->finance_voucher_id];

// --- Voucher mandiri: satu di tiap status -----------------------------------------------------------------------------------------------
$voucher = function (string $when, string $date, string $payTo, string $bank, string $note, array $rows) use ($U): FinanceVoucher {
    at($when);
    as_($U['keuangan']);
    $total = array_sum(array_column($rows, 2));
    $v = FinanceVoucher::create(['pay_to' => $payTo, 'voucher_date' => $date, 'amount_in_words' => Money::words((int) $total), 'bank_name' => $bank, 'note' => $note, 'maker_id' => $U['keuangan']->id]);
    foreach ($rows as [$acc, $desc, $amount]) {
        $v->items()->create(['acc_no' => $acc, 'account_name' => Account::where('code', $acc)->value('name'), 'description' => $desc, 'amount' => $amount]);
    }
    $v->refresh()->refreshTotal();

    return $v->refresh();
};
$v1 = $voucher('2026-11-27 09:00', '2026-11-27', 'CV Cahaya Kurir Contoh', 'BCA 0000-1234-567', 'Ongkos kirim bulanan', [['6500', 'Jasa kurir dan ekspedisi November 2026', 4350000]]);
$pipeline($v1, '2026-11-27 10:00', '2026-11-27 13:00', '2026-11-30 09:30');                                                       // selesai
$v2 = $voucher('2026-12-10 09:00', '2026-12-10', 'PT Sinar Listrik Nusantara', 'Mandiri 0000-7654-321', 'Listrik kantor dan gudang Desember', [['6200', 'Tagihan listrik Desember 2026', 3120000], ['6200', 'Air dan internet Desember 2026', 1450000]]);
at('2026-12-10 10:00'); as_($U['keuangan']); $v2->submit($U['keuangan']);
at('2026-12-10 14:00'); $v2->refresh()->approve($U['manajer'], fakeImage('QR Disetujui', 'png'));                                // disetujui, menunggu tanda tangan
$v3 = $voucher('2026-12-15 09:00', '2026-12-15', 'Toko Alat Tulis Maju Jaya', 'BRI 0000-5555-888', 'Perlengkapan kantor', [['6500', 'Kertas, tinta, dan map arsip', 1275000]]);
at('2026-12-15 10:00'); as_($U['keuangan']); $v3->submit($U['keuangan']);                                                         // diajukan
$v4 = $voucher('2026-12-11 09:00', '2026-12-11', 'Bengkel Sentral Otomotif', 'BCA 0000-9999-111', 'Servis mobil operasional', [['6900', 'Servis berkala dan ganti ban', 6800000]]);
at('2026-12-11 10:00'); as_($U['keuangan']); $v4->submit($U['keuangan']);
at('2026-12-11 15:00'); $v4->refresh()->reject($U['manajer'], 'Nominal tidak sesuai nota; lampirkan nota bengkel yang sudah diberi cap lunas.');   // ditolak
$v5 = $voucher('2026-12-16 11:00', '2026-12-17', 'Kantor Pelayanan Pajak Pratama Contoh', 'Mandiri 0000-3333-222', 'Setor PPh Pasal 21 November', [['2210', 'Setoran PPh 21 masa November 2026', 14310162]]);   // draf
$ID += ['voucher_mandiri_selesai' => $v1->id, 'voucher_disetujui' => $v2->id, 'voucher_diajukan' => $v3->id, 'voucher_ditolak' => $v4->id, 'voucher_draf' => $v5->id];

// --- Rekonsiliasi bank -------------------------------------------------------------------------------------------------------------------------
$bank = Account::where('code', '1100')->first();
at('2026-11-02 09:00');
as_($U['keuangan']);
$r1 = BankReconciliation::create(['account_id' => $bank->id, 'statement_date' => '2026-10-31', 'statement_balance' => 0, 'opening_balance' => 0, 'created_by' => $U['keuangan']->id]);
$lines = $r1->candidates();
$outstanding = array_pop($lines);                                                      // transaksi terakhir belum muncul di rekening koran
foreach ($lines as $l) {
    $r1->toggle($l['id'], true);
}
$r1->update(['statement_balance' => $r1->refresh()->clearedTotal()]);
at('2026-11-03 10:00');
$r1->refresh()->complete($U['keuangan']);

at('2026-12-02 09:00');
$r2 = BankReconciliation::create(['account_id' => $bank->id, 'statement_date' => '2026-11-30', 'statement_balance' => 0, 'opening_balance' => $r1->statement_balance, 'created_by' => $U['keuangan']->id]);
$cands = $r2->candidates();
array_splice($cands, -2);                                                              // dua transaksi akhir November belum tercatat bank
foreach ($cands as $l) {
    $r2->statementLines()->create(['date' => $l['date'], 'description' => Str::limit($l['description'], 80, ''), 'amount' => $l['amount']]);
}
$r2->statementLines()->create(['date' => '2026-11-30', 'description' => 'Biaya administrasi bulanan', 'amount' => -15000]);       // belum dibukukan: tersisa sebagai selisih
$r2->refresh()->autoMatch();
$r2->update(['statement_balance' => round($r2->opening_balance + array_sum(array_column($cands, 'amount')) - 15000, 2)]);
$ID += ['rekonsiliasi_selesai' => $r1->id, 'rekonsiliasi_draf' => $r2->id];

// --- Penutup ------------------------------------------------------------------------------------------------------------------------------------------
at('2026-12-17 09:00');
foreach (\App\Domain\Hr\Models\Employee::all() as $e) {
    LeaveLedger::ensureGranted($e);
}
Cache::flush();
Carbon::setTestNow();
Auth::logout();

file_put_contents(__DIR__.'/../ids.json', json_encode($ID, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)."\n");
echo "\nID rekaman:\n";
foreach ($ID as $k => $v) {
    echo '  '.str_pad($k, 44).$v."\n";
}
