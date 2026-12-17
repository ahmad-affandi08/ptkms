<?php

use App\Domain\Accounting\Models\Account;
use App\Domain\Inventory\Models\StockSerial;
use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Purchasing\Models\SupplierPayment;

/** Pesanan pembelian dengan baris-barisnya. $lines: [kunciBarang => [qty, harga]]. */
$po = function (string $supplier, string $when, string $subject, array $lines, string $expected, string $note = '') use ($S, $W, $items, $U): PurchaseOrder {
    at($when);
    $order = PurchaseOrder::create(['supplier_id' => $S[$supplier]->id, 'warehouse_id' => $W['utama']->id, 'order_date' => today(), 'expected_date' => $expected, 'subject' => $subject, 'notes' => $note, 'created_by' => $U['gudang']->id]);
    foreach (array_values($lines) as $i => [$k, $qty, $price]) {
        $order->lines()->create(['item_id' => $items[$k]->id, 'description' => $items[$k]->name, 'qty' => $qty, 'unit' => $items[$k]->unit, 'unit_price' => $price, 'discount_pct' => 0, 'tax_rate' => 11, 'sort' => $i]);
    }

    return $order->refresh();
};

/** Terima sebagian/seluruh pesanan: $take = [kunciBarang => [qty, serial[]|null, batch|null, kedaluwarsa|null]]. */
$receive = function (PurchaseOrder $order, string $when, string $docNo, array $take) use ($items, $U): App\Domain\Inventory\Models\StockReceipt {
    at($when);
    as_($U['gudang']);
    $receipt = $order->fresh()->receive();
    $receipt->update(['supplier_doc_no' => $docNo]);
    $byId = array_flip(array_map(fn ($i) => $i->id, $items));
    foreach ($receipt->lines as $line) {
        $key = $byId[$line->item_id] ?? null;
        if (! isset($take[$key])) {
            $line->delete();

            continue;
        }
        [$qty, $serials, $batch, $expiry] = $take[$key] + [1 => null, 2 => null, 3 => null];
        $line->update(['qty' => $qty, 'serials' => $serials, 'batch_no' => $batch, 'expiry_date' => $expiry]);
    }
    $receipt->post($U['gudang']);

    return $receipt;
};
$serials = fn (string $prefix, int $from, int $n) => array_map(fn ($i) => sprintf('%s-%05d', $prefix, $i), range($from, $from + $n - 1));
$bank = Account::where('code', '1100')->first() ?? (function () { App\Domain\Accounting\Support\Chart::ensure(); return Account::where('code', '1100')->first(); })();

/** Tagihan dari pesanan (barang yang sudah diterima). */
$bill = function (PurchaseOrder $order, string $when, string $invoiceNo, ?string $taxNo, ?array $priceFactor = null) use ($U): SupplierBill {
    at($when);
    as_($U['keuangan']);
    $b = SupplierBill::fromOrder($order->fresh(), $invoiceNo, $U['keuangan']);
    $b->update(['tax_invoice_no' => $taxNo]);
    if ($priceFactor) {
        foreach ($b->lines as $line) {
            $line->update(['unit_price' => round($line->unit_price * $priceFactor[0], 2)]);
        }
    }
    $b->post($U['keuangan']);

    return $b->refresh();
};

$pay = function (SupplierBill|array $bills, string $when, string $ref, ?array $amounts = null, bool $approve = true, string $method = 'transfer') use ($U, $S): SupplierPayment {
    $bills = is_array($bills) ? $bills : [$bills];
    at($when);
    as_($U['keuangan']);
    $p = SupplierPayment::create(['supplier_id' => $bills[0]->supplier_id, 'paid_on' => today(), 'method' => $method, 'reference' => $ref, 'currency' => 'IDR', 'exchange_rate' => 1, 'created_by' => $U['keuangan']->id]);
    foreach ($bills as $i => $b) {
        $p->allocations()->create(['supplier_bill_id' => $b->id, 'amount' => $amounts[$i] ?? $b->outstanding()]);
    }
    $p->refresh()->refreshTotal();
    $p->notifyApprovers();
    if ($approve) {
        at(today()->addDay()->setTime(10, 0)->toDateTimeString());
        $p->approve($U['direktur']);
    }

    return $p->refresh();
};

// --- PO-A: 6 patient monitor dari Kardia (disetujui Direktur, diterima dua kali, dua tagihan) -------------------------
$poA = $po('kardia', '2026-09-08 09:30', 'Pengadaan 6 patient monitor KM-800', ['monitor' => ['monitor', 6, 21000000]], '2026-09-20');
as_($U['gudang']);
$poA->submit($U['gudang']);
at('2026-09-08 14:00');
$poA->refresh()->approve($U['direktur']);
$rA1 = $receive($poA, '2026-09-15 10:00', 'SJ-KRD-0931', ['monitor' => [4, $serials('KM800', 1, 4)]]);
$billA1 = $bill($poA, '2026-09-16 11:00', 'INV-KRD-26-0931', '010.000-26.00001231');
$rA2 = $receive($poA->refresh(), '2026-09-29 10:00', 'SJ-KRD-0958', ['monitor' => [2, $serials('KM800', 5, 2)]]);
$billA2 = $bill($poA->refresh(), '2026-09-30 11:00', 'INV-KRD-26-0958', '010.000-26.00001302');

// --- PO-B: 2 mesin anestesi dari Aeromed; harga tagihan lebih mahal 4% sehingga ditahan --------------------------------
$poB = $po('aero', '2026-09-10 13:00', 'Pengadaan 2 mesin anestesi AX-5', ['anestesi' => ['anestesi', 2, 140000000]], '2026-10-10');
as_($U['gudang']);
$poB->submit($U['gudang']);
at('2026-09-10 16:00');
$poB->refresh()->approve($U['direktur']);
$rB = $receive($poB, '2026-10-06 09:30', 'SJ-AER-5521', ['anestesi' => [2, $serials('AX5', 1, 2)]]);
$billB = $bill($poB->refresh(), '2026-10-08 10:00', 'AER/2026/00871', '010.000-26.00000877', [1.04]);

// --- PO-C: pompa infus dan syringe dari Nusa; tagihan lewat jatuh tempo --------------------------------------------
$poC = $po('nusa', '2026-10-01 09:00', 'Pengadaan syringe pump dan infus pump', ['syringe' => ['syringe', 6, 6600000], 'infus' => ['infus', 6, 7500000]], '2026-10-15');
as_($U['gudang']);
$poC->submit($U['gudang']);
at('2026-10-01 15:00');
$poC->refresh()->approve($U['direktur']);
$rC = $receive($poC, '2026-10-12 10:00', 'SJ-NUS-3310', ['syringe' => [6, $serials('SP20', 1, 6)], 'infus' => [6, $serials('IP300', 1, 6)]]);
$billC = $bill($poC->refresh(), '2026-10-14 09:00', 'NB-26-1120', '010.000-26.00000555');

// --- PO-D: 2 lampu operasi dari Sinar (lunas sebagian) -----------------------------------------------------------
$poD = $po('sinar', '2026-10-20 10:00', 'Pengadaan 2 lampu operasi OL-700', ['lampu' => ['lampu', 2, 42000000]], '2026-11-05');
as_($U['gudang']);
$poD->submit($U['gudang']);
at('2026-10-20 15:30');
$poD->refresh()->approve($U['direktur']);
$rD = $receive($poD, '2026-11-03 10:00', 'SJ-SEM-7712', ['lampu' => [2, $serials('OL700', 1, 2)]]);
$billD = $bill($poD->refresh(), '2026-11-04 09:30', 'SEM-INV-2611-004', '010.000-26.00000990');

// --- PO-E: barang habis pakai (kecil, langsung disetujui, belum diterima) ----------------------------------------------
$poE = $po('sinar', '2026-11-20 09:00', 'Elektroda dan gel (stok akhir tahun)', ['elektroda' => ['elektroda', 60, 88000], 'gel' => ['gel', 10, 112000]], '2026-12-30');
as_($U['gudang']);
$poE->submit($U['gudang']);

// PO-F draf, PO-G menunggu persetujuan, PO-H dibatalkan.
$poF = $po('kardia', '2026-12-10 10:00', 'Sensor SpO2 (draf)', ['spo2' => ['spo2', 40, 520000]], '2027-01-15');
$poG = $po('kardia', '2026-12-14 11:00', 'Baterai patient monitor', ['baterai' => ['baterai', 20, 1650000]], '2027-01-10', 'Stok baterai tinggal sedikit.');
as_($U['gudang']);
$poG->submit($U['gudang']);
$poH = $po('kardia', '2026-12-02 10:00', 'Kabel EKG (batal)', ['ekg' => ['ekg', 10, 780000]], '2026-12-20');
$poH->cancel();
$ID += ['po_a' => $poA->id, 'po_b' => $poB->id, 'po_c' => $poC->id, 'po_d' => $poD->id, 'po_e_disetujui' => $poE->id, 'po_f_draf' => $poF->id, 'po_g_menunggu' => $poG->id, 'po_h_batal' => $poH->id];

// --- Tagihan tanpa pesanan pembelian (listrik, kalibrasi pihak ketiga, satu yang dibatalkan) -----------------------------
$direct = function (string $supplier, string $when, string $invoiceNo, string $desc, float $price, int $tax, string $accountCode, ?string $taxNo = null) use ($S, $U): SupplierBill {
    at($when);
    as_($U['keuangan']);
    $b = SupplierBill::create(['supplier_id' => $S[$supplier]->id, 'supplier_invoice_no' => $invoiceNo, 'tax_invoice_no' => $taxNo, 'notes' => $desc, 'created_by' => $U['keuangan']->id]);
    $b->lines()->create(['description' => $desc, 'qty' => 1, 'unit' => 'paket', 'unit_price' => $price, 'discount_pct' => 0, 'tax_rate' => $tax, 'account_id' => Account::where('code', $accountCode)->value('id'), 'sort' => 0]);
    $b->post($U['keuangan']);

    return $b->refresh();
};
$billL1 = $direct('listrik', '2026-10-28 09:00', 'PLN-10-26-8841', 'Listrik dan air Oktober 2026', 4850000, 0, '6200');
$billL2 = $direct('listrik', '2026-11-28 09:00', 'PLN-11-26-9120', 'Listrik dan air November 2026', 5120000, 0, '6200');
$billK = $direct('sinar', '2026-12-02 10:00', 'SEM-JS-2612-001', 'Kalibrasi pihak ketiga 12 alat (sertifikat)', 9600000, 11, '6500', '010.000-26.00001070');
$billX = $direct('sinar', '2026-12-03 10:00', 'SEM-JS-2612-001B', 'Kalibrasi pihak ketiga (faktur ganda)', 9600000, 11, '6500');
at('2026-12-04 09:00');
$billX->void('Faktur ganda dari pemasok; sudah ada SEM-JS-2612-001.');
$ID += ['tagihan_a1' => $billA1->id, 'tagihan_a2' => $billA2->id, 'tagihan_ditahan' => $billB->id, 'tagihan_jatuh_tempo' => $billC->id, 'tagihan_d' => $billD->id, 'tagihan_listrik_okt' => $billL1->id, 'tagihan_listrik_nov' => $billL2->id, 'tagihan_kalibrasi' => $billK->id, 'tagihan_batal' => $billX->id];

// --- Retur pembelian: 1 monitor dari tagihan A2 dikembalikan ke Kardia sebelum dibayar ------------------------------------
at('2026-10-05 10:00');
$lineA2 = $billA2->lines()->first();
$retA = PurchaseReturn::record($billA2->refresh(), today(), 'Satu unit layar bergaris saat uji fungsi', [$lineA2->id => ['qty' => 1, 'restock' => true, 'serials' => ['KM800-00006']]], $W['utama']->id, $U['gudang']);
$ID['retur_beli_a2'] = $retA->id;

// --- Pembayaran pemasok -------------------------------------------------------------------------------------------
$payA1 = $pay($billA1, '2026-10-09 10:00', 'TRF-0910-KRD');
$payA2 = $pay($billA2->refresh(), '2026-10-30 14:00', 'TRF-3010-KRD');
$billB->refresh()->canReleaseBy($U['direktur']) || throw new RuntimeException('tagihan B tidak bisa dilepas');
$payD = $pay($billD, '2026-11-24 11:00', 'TRF-2411-SEM', [30000000]);   // sebagian
$payL1 = $pay($billL1, '2026-11-05 09:30', 'TRF-0511-PLN', null, true, 'transfer');
$payCancelled = $pay($billL2, '2026-12-05 09:00', 'TRF-0512-PLN', null, false);
at('2026-12-05 11:00');
$payCancelled->cancel($U['keuangan'], 'Salah rekening tujuan, diajukan ulang.');
$payPending = $pay($billC->refresh(), '2026-12-15 09:00', 'TRF-1512-NUS', null, false);
$ID += ['bayar_a1' => $payA1->id, 'bayar_a2' => $payA2->id, 'bayar_d_sebagian' => $payD->id, 'bayar_listrik' => $payL1->id, 'bayar_batal' => $payCancelled->id, 'bayar_menunggu' => $payPending->id];
