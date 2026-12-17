<?php

use App\Domain\Inventory\Models\StockBatch;
use App\Domain\Sales\Models\CrmActivity;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\DeliveryOrder;
use App\Domain\Sales\Models\Invoice;
use App\Domain\Sales\Models\Opportunity;
use App\Domain\Sales\Models\Quotation;
use App\Domain\Sales\Models\SalesOrder;
use App\Domain\Sales\Models\SalesReturn;
use App\Models\Setting;
use Illuminate\Support\Carbon;

// --- Aturan Penjualan: rekening dan rentang nomor seri faktur pajak -------------------------------------------------
at('2026-09-01 09:00');
Setting::put([
    'ppn_rate' => 11, 'discount_sales_max' => 5, 'discount_manager_max' => 10, 'quote_valid_days' => 30,
    'payment_info' => "Pembayaran ke rekening BCA 000-000-0000 a.n. PT Kanda Medical Solutions Indonesia (contoh).\nCantumkan nomor faktur pada berita transfer.",
    'tax_serial_prefix' => '010.000-26.', 'tax_serial_start' => 101, 'tax_serial_end' => 200,
], 'sales');

// --- Pelanggan dan kontak -------------------------------------------------------------------------------------------
$C = [];
$cust = function (string $key, string $name, string $type, string $city, string $prov, string $owner, int $terms, ?float $limit, string $status, array $contacts) use (&$C, $U, $ID) {
    $n = count($C) + 1;
    $c = Customer::create(['name' => $name, 'name_key' => Customer::key($name), 'type' => $type, 'address' => 'Jl. Contoh Sehat No. '.(10 + $n * 3), 'city' => $city, 'province_code' => $prov, 'postal_code' => '1'.sprintf('%04d', 4000 + $n),
        'phone' => '021-555'.sprintf('%04d', 1000 + $n), 'email' => "info@{$key}.contoh.test", 'npwp' => '02.000.000.0-000.'.sprintf('%03d', $n), 'payment_terms_days' => $terms, 'credit_limit' => $limit,
        'owner_id' => $U[$owner]->id, 'status' => $status, 'notes' => null]);
    foreach ($contacts as $i => [$cn, $pos, $phone]) {
        $c->contacts()->create(['name' => $cn, 'position' => $pos, 'phone' => $phone, 'email' => strtolower(explode(' ', $cn)[0]).".$key@contoh.test", 'is_primary' => $i === 0]);
    }

    return $C[$key] = $c;
};
at('2026-09-02 10:00');
$cust('harapansentosa', 'RS Harapan Sentosa', 'hospital', 'Jakarta Selatan', '31', 'sales', 30, 500000000, 'active', [['Dr. Hendarto Wijaya', 'Kepala Instalasi ICU', '0812-1000-0001'], ['Sri Mulyani', 'Kepala Pengadaan', '0812-1000-0002']]);
$cust('mitrabahagia', 'RSU Mitra Bahagia', 'hospital', 'Bekasi', '32', 'sales', 30, 400000000, 'active', [['Drs. Teguh Santoso', 'Direktur Penunjang', '0812-1000-0003'], ['Anita Permata', 'Staf Logistik', '0812-1000-0004']]);
$cust('sehatsejahtera', 'Klinik Pratama Sehat Sejahtera', 'clinic', 'Depok', '32', 'sales', 14, 50000000, 'active', [['dr. Maya Puspita', 'Dokter Penanggung Jawab', '0812-1000-0005']]);
$cust('kasihbunda', 'RS Ibu dan Anak Kasih Bunda', 'hospital', 'Tangerang', '36', 'manajer', 30, 300000000, 'active', [['Rina Andriani', 'Manajer Umum', '0812-1000-0006']]);
$cust('sukamaju', 'Puskesmas Kecamatan Sukamaju', 'puskesmas', 'Bogor', '32', 'sales', 45, null, 'active', [['Bambang Suryanto', 'Bendahara BLUD', '0812-1000-0007']]);
$cust('primamedika', 'Laboratorium Klinik Prima Medika', 'lab', 'Bandung', '32', 'sales', 30, 100000000, 'active', [['Yuliani Hartati', 'Kepala Laboratorium', '0812-1000-0008'], ['Rendra Gunadi', 'Teknisi Lab', '0812-1000-0009']]);
$cust('tirtawangi', 'RSUD Kabupaten Tirta Wangi', 'government', 'Cirebon', '32', 'manajer', 60, 750000000, 'active', [['H. Sutrisno', 'PPK Pengadaan', '0812-1000-0010']]);
$cust('bhaktinusantara', 'RS Bhakti Nusantara', 'hospital', 'Semarang', '33', 'sales', 30, null, 'prospect', [['Lina Marlina', 'Wakil Direktur', '0812-1000-0011']]);
$cust('cahayainsani', 'Klinik Utama Cahaya Insani', 'clinic', 'Surabaya', '35', 'sales', 30, null, 'prospect', [['dr. Fandy Kurniawan', 'Pemilik Klinik', '0812-1000-0012']]);
foreach ($C as $k => $c) {
    $ID['pelanggan_'.$k] = $c->id;
}

// --- Fungsi bantu --------------------------------------------------------------------------------------------------
$opps = [];
$opp = function (string $key, string $cust, string $title, string $stage, float $amount, string $source, string $owner = 'sales', ?string $close = null, ?string $lost = null) use (&$opps, $C, $U): Opportunity {
    $o = Opportunity::create(['customer_id' => $C[$cust]->id, 'title' => $title, 'stage' => 'lead', 'amount' => $amount, 'expected_close' => $close, 'source' => $source, 'owner_id' => $U[$owner]->id]);
    $stage !== 'lead' && $o->moveTo($stage, $lost);

    return $opps[$key] = $o;
};
$act = function (string $cust, string $when, string $type, string $summary, string $by = 'sales', ?string $follow = null, ?string $opp = null) use ($C, $U, &$opps) {
    CrmActivity::create(['customer_id' => $C[$cust]->id, 'opportunity_id' => $opp ? $opps[$opp]->id : null, 'user_id' => $U[$by]->id, 'type' => $type, 'summary' => $summary, 'happened_at' => Carbon::parse($when, 'Asia/Jakarta')->utc(), 'next_follow_up' => $follow]);
};

/** Penawaran draf; $lines: [kunciBarang, qty, ?harga, ?diskon%, ?pajak%]. */
$quote = function (string $cust, string $when, string $subject, array $lines, string $owner = 'sales', ?string $opp = null) use ($C, $U, $items, &$opps): Quotation {
    at($when);
    as_($U[$owner]);
    $contact = $C[$cust]->contacts()->first();
    $q = Quotation::create(['customer_id' => $C[$cust]->id, 'contact_id' => $contact?->id, 'opportunity_id' => $opp ? $opps[$opp]->id : null, 'owner_id' => $U[$owner]->id, 'subject' => $subject]);
    foreach ($lines as $i => $l) {
        [$k, $qty] = $l;
        $q->lines()->create(['item_id' => $items[$k]->id, 'description' => $items[$k]->name, 'qty' => $qty, 'unit' => $items[$k]->unit, 'unit_price' => $l[2] ?? $items[$k]->sell_price, 'discount_pct' => $l[3] ?? 0, 'tax_rate' => $l[4] ?? 11, 'sort' => $i]);
    }

    return $q->refresh();
};
$step = fn (string $when, string $who, callable $fn) => (function () use ($when, $who, $fn, $U) { at($when); as_($U[$who]); return $fn(); })();

$delivery = function (SalesOrder $order, string $when, string $wh, array $take, bool $ship = true, string $driver = 'Pak Slamet') use ($W, $U, $items): DeliveryOrder {
    at($when);
    as_($U['gudang']);
    $order = $order->fresh();
    $d = DeliveryOrder::create(['sales_order_id' => $order->id, 'warehouse_id' => $W[$wh]->id, 'delivery_date' => today(), 'carrier' => 'Kurir Perusahaan', 'vehicle_no' => 'B 9012 KMS', 'driver' => $driver, 'received_by' => $ship ? 'Petugas penerima' : null, 'created_by' => $U['gudang']->id]);
    foreach ($take as $k => $spec) {
        $spec = is_array($spec) ? $spec : ['qty' => $spec];
        $line = $order->lines->firstWhere('item_id', $items[$k]->id);
        $d->lines()->create(['sales_order_line_id' => $line->id, 'item_id' => $line->item_id, 'qty' => $spec['qty'], 'batch_id' => $spec['batch'] ?? null, 'serials' => $spec['serials'] ?? null]);
    }
    $ship && $d->ship($U['gudang']);

    return $d->refresh();
};
$invoice = function (DeliveryOrder $d, string $when, bool $tax = true) use ($U): Invoice {
    at($when);
    as_($U['keuangan']);
    $inv = Invoice::fromDelivery($d->fresh(), $U['keuangan']);
    $tax && $inv->tax_total > 0 && $inv->assignTaxNumber();

    return $inv->refresh();
};
$receive = fn (Invoice $inv, string $when, float $amount, string $ref, string $method = 'transfer') => (function () use ($inv, $when, $amount, $ref, $method, $U) {
    at($when);
    as_($U['keuangan']);

    return $inv->fresh()->recordPayment($amount, today(), $method, $ref, $U['keuangan']);
})();

// --- Prospek dan aktivitas -------------------------------------------------------------------------------------------
at('2026-09-05 09:00');
as_($U['sales']);
$opp('icu', 'harapansentosa', 'Pengadaan monitor pasien ICU', 'qualified', 85500000, 'referral', 'sales', '2026-09-30');
$opp('anestesi', 'mitrabahagia', 'Mesin anestesi kamar operasi baru', 'qualified', 200000000, 'tender', 'sales', '2026-10-15');
$opp('lab', 'primamedika', 'Suku cadang dan habis pakai laboratorium', 'lead', 18000000, 'cold_call', 'sales', '2026-10-25');
$opp('lampu', 'kasihbunda', 'Lampu operasi ruang bersalin', 'qualified', 64000000, 'exhibition', 'manajer', '2026-10-30');
$opp('tender', 'tirtawangi', 'Tender pompa infus dan syringe', 'negotiation', 70000000, 'tender', 'manajer', '2026-11-10');
$opp('kontrak', 'sehatsejahtera', 'Kontrak servis berkala', 'lead', 12000000, 'website', 'sales', '2026-12-31');
$opp('pacs', 'harapansentosa', 'KMS PACS untuk instalasi radiologi', 'proposal', 120000000, 'existing', 'sales', '2027-01-31');
$opp('semarang', 'bhaktinusantara', 'Monitor pasien bangsal', 'lead', 57000000, 'cold_call', 'sales', '2027-02-15');
$opp('hilang', 'cahayainsani', 'Syringe pump klinik utama', 'lost', 29400000, 'website', 'sales', '2026-11-15', 'Memilih pemasok lain yang lebih murah.');
$act('harapansentosa', '2026-09-03 10:00', 'visit', 'Kunjungan ke ICU, survei kebutuhan 3 monitor pasien.', 'sales', '2026-09-10', 'icu');
$act('mitrabahagia', '2026-09-08 13:30', 'demo', 'Demo mesin anestesi AX-5 untuk tim anestesi.', 'sales', '2026-09-20', 'anestesi');
$act('primamedika', '2026-10-05 09:30', 'whatsapp', 'Kirim katalog suku cadang dan elektroda.', 'sales', '2026-10-12', 'lab');
$act('tirtawangi', '2026-10-28 11:00', 'call', 'Konfirmasi spesifikasi untuk dokumen tender.', 'manajer', '2026-11-05', 'tender');
$act('bhaktinusantara', '2026-12-10 15:00', 'visit', 'Perkenalan perusahaan dan penawaran awal monitor pasien.', 'sales', '2026-12-22', 'semarang');
$act('sehatsejahtera', '2026-12-14 10:00', 'call', 'Menawarkan kontrak servis berkala tahunan.', 'sales', '2026-12-18', 'kontrak');

// --- Q-1: monitor ICU RS Harapan Sentosa: disetujui otomatis, dikirim, diterima, pesanan, kirim, faktur, lunas ------------
$q1 = $quote('harapansentosa', '2026-09-14 10:00', 'Penawaran 3 patient monitor KM-800 untuk ICU', [['monitor', 3], ['kalibrasi', 3]], 'sales', 'icu');
$step('2026-09-14 10:30', 'sales', fn () => $q1->submit($U['sales']));
$step('2026-09-14 14:00', 'sales', fn () => $q1->fresh()->markSent());
$step('2026-09-19 09:00', 'sales', fn () => $q1->fresh()->accept());
$so1 = $step('2026-09-22 09:00', 'sales', fn () => $q1->fresh()->toOrder($U['sales'], 'PO/RSHS/09/2026/117', d('2026-09-21')));
$do1 = $delivery($so1, '2026-09-28 10:00', 'utama', ['monitor' => ['qty' => 3, 'serials' => ['KM800-00001', 'KM800-00002', 'KM800-00003']], 'kalibrasi' => 3]);
$inv1 = $invoice($do1, '2026-09-28 15:00');
$pay1 = $receive($inv1, '2026-10-20 10:00', $inv1->total, 'TRF-RSHS-2010');

// --- Q-2: mesin anestesi RS Mitra Bahagia, diskon 8% disetujui Manajer; faktur dibayar sebagian dan lewat jatuh tempo -------
$q2 = $quote('mitrabahagia', '2026-09-25 11:00', 'Penawaran mesin anestesi AX-5 dan syringe pump', [['anestesi', 1, null, 8], ['syringe', 1, null, 8]], 'sales', 'anestesi');
$step('2026-09-25 11:30', 'sales', fn () => $q2->submit($U['sales']));
$step('2026-09-26 09:30', 'manajer', fn () => $q2->fresh()->approve($U['manajer'], 'Diskon 8% disetujui untuk pembelian paket.'));
$step('2026-09-26 11:00', 'sales', fn () => $q2->fresh()->markSent());
$step('2026-10-04 10:00', 'sales', fn () => $q2->fresh()->accept());
$so2 = $step('2026-10-05 09:00', 'sales', fn () => $q2->fresh()->toOrder($U['sales'], 'SP/MB/X/2026/045', d('2026-10-04')));
$do2 = $delivery($so2, '2026-10-14 10:00', 'utama', ['anestesi' => ['qty' => 1, 'serials' => ['AX5-00001']], 'syringe' => ['qty' => 1, 'serials' => ['SP20-00001']]]);
$inv2 = $invoice($do2, '2026-10-14 16:00');
$pay2 = $receive($inv2, '2026-11-10 11:00', 100000000, 'TRF-RSMB-1011');

// --- Q-3: kebutuhan laboratorium Prima Medika; kirim sebagian; faktur dibatalkan bulan berikutnya lalu diterbitkan ulang -----
$q3 = $quote('primamedika', '2026-10-08 10:00', 'Penawaran suku cadang dan habis pakai laboratorium', [['spo2', 10, null, 3], ['ekg', 5, null, 3], ['elektroda', 40, null, 3], ['gel', 6, null, 3]], 'sales', 'lab');
$step('2026-10-08 10:20', 'sales', fn () => $q3->submit($U['sales']));
$step('2026-10-08 13:00', 'sales', fn () => $q3->fresh()->markSent());
$step('2026-10-16 09:00', 'sales', fn () => $q3->fresh()->accept());
$so3 = $step('2026-10-20 09:00', 'sales', fn () => $q3->fresh()->toOrder($U['sales'], 'PO-LAB-1020-08', d('2026-10-19')));
$batchA = StockBatch::where('batch_no', 'ELK-2511B')->first();
$do3 = $delivery($so3, '2026-10-28 10:30', 'utama', ['spo2' => 10, 'ekg' => 5, 'elektroda' => ['qty' => 40, 'batch' => $batchA->id]]);
$inv3 = $invoice($do3, '2026-10-28 16:00');
$step('2026-11-05 10:00', 'keuangan', fn () => $inv3->fresh()->void('Nama pelanggan pada faktur salah (seharusnya Laboratorium Klinik Prima Medika); diterbitkan ulang.'));
$inv3b = $invoice($do3, '2026-11-06 09:30');
$pay3 = $receive($inv3b, '2026-11-25 14:00', $inv3b->total, 'TRF-PRIMA-2511');

// --- Q-5: lampu operasi RS Kasih Bunda: diskon 12% (butuh Direktur), ditolak pelanggan --------------------------------
$q5 = $quote('kasihbunda', '2026-10-15 11:00', 'Penawaran lampu operasi OL-700', [['lampu', 1, null, 12]], 'manajer', 'lampu');
$step('2026-10-15 11:30', 'manajer', fn () => $q5->submit($U['manajer']));
$step('2026-10-16 09:00', 'direktur', fn () => $q5->fresh()->approve($U['direktur'], 'Disetujui, tetapi jangan di bawah harga pokok.'));
$step('2026-10-16 10:00', 'manajer', fn () => $q5->fresh()->markSent());
$step('2026-10-30 10:00', 'manajer', fn () => $q5->fresh()->decline('Anggaran ditunda ke tahun depan.'));
$opps['lampu']->moveTo('lost', 'Anggaran ditunda ke tahun depan.');

// --- Q-6: tender RSUD Tirta Wangi (pompa), diterima, dikirim dan difakturkan, belum dibayar ------------------------------
$q6 = $quote('tirtawangi', '2026-11-02 09:30', 'Penawaran infus pump dan syringe pump (tender)', [['infus', 4, null, 5], ['syringe', 4, null, 5]], 'manajer', 'tender');
$step('2026-11-02 10:00', 'manajer', fn () => $q6->submit($U['manajer']));
$step('2026-11-02 13:00', 'manajer', fn () => $q6->fresh()->markSent());
$step('2026-11-09 09:00', 'manajer', fn () => $q6->fresh()->accept());
$so4 = $step('2026-11-10 09:00', 'manajer', fn () => $q6->fresh()->toOrder($U['manajer'], 'KONTRAK/RSUD-TW/117/2026', d('2026-11-09')));
$do4 = $delivery($so4, '2026-11-24 10:00', 'utama', ['infus' => ['qty' => 4, 'serials' => ['IP300-00001', 'IP300-00002', 'IP300-00003', 'IP300-00004']], 'syringe' => ['qty' => 4, 'serials' => ['SP20-00002', 'SP20-00003', 'SP20-00004', 'SP20-00005']]]);
$inv4 = $invoice($do4, '2026-11-24 15:00');

// --- Pesanan langsung tanpa penawaran: Puskesmas Sukamaju (barang bergudang), RS Kasih Bunda (jatuh tempo), klinik (jasa tanpa PPN) --
$direct = function (string $cust, string $when, string $owner, string $po, array $lines, string $note = '') use ($C, $U, $items): SalesOrder {
    at($when);
    as_($U[$owner]);
    $so = SalesOrder::create(['customer_id' => $C[$cust]->id, 'owner_id' => $U[$owner]->id, 'customer_po_no' => $po, 'customer_po_date' => today(), 'delivery_address' => $C[$cust]->address, 'notes' => $note]);
    foreach ($lines as $i => $l) {
        [$k, $qty] = $l;
        $so->lines()->create(['item_id' => $items[$k]->id, 'description' => $items[$k]->name, 'qty' => $qty, 'unit' => $items[$k]->unit, 'unit_price' => $l[2] ?? $items[$k]->sell_price, 'discount_pct' => $l[3] ?? 0, 'tax_rate' => $l[4] ?? 11, 'sort' => $i]);
    }

    return $so->refresh();
};
$so8 = $direct('kasihbunda', '2026-10-30 10:00', 'manajer', 'PO-KB-2610-03', [['gel', 10], ['elektroda', 30]], 'Pesanan langsung via telepon.');
$batchB = StockBatch::where('batch_no', 'ELK-2609A')->first();
$do8 = $delivery($so8, '2026-11-05 10:00', 'utama', ['gel' => 10, 'elektroda' => ['qty' => 30, 'batch' => $batchB->id]]);
$inv8 = $invoice($do8, '2026-11-05 14:00');

$so5 = $direct('sukamaju', '2026-12-04 09:00', 'sales', 'SP/PKM-SM/XII/2026/12', [['spo2', 10], ['ekg', 4]], 'Pesanan langsung (pengadaan langsung BLUD), tanpa penawaran.');
$do5 = $delivery($so5, '2026-12-08 10:00', 'utama', ['spo2' => 10, 'ekg' => 4]);
$inv5 = $invoice($do5, '2026-12-08 15:00', false);       // PPN tetapi sengaja TANPA nomor faktur pajak: tombol "Ambil nomor faktur pajak" tampil
$pay5 = $receive($inv5, '2026-12-12 10:00', 5000000, 'TRF-PKM-1212');

$so6 = $direct('sehatsejahtera', '2026-12-05 09:00', 'sales', 'PO-KS-1205', [['servis', 2, null, 0, 0], ['kalibrasi', 6, null, 0, 0]], 'Jasa tanpa PPN (perjanjian khusus).');
$do6 = $delivery($so6, '2026-12-09 15:00', 'servis', ['servis' => 2, 'kalibrasi' => 6]);
$inv6 = $invoice($do6, '2026-12-09 16:00');

$so7 = $direct('harapansentosa', '2026-12-15 09:30', 'sales', 'PO-RSHS-1215', [['baterai', 4], ['spo2', 6]], 'Menunggu pengiriman.');
$do7 = $delivery($so7, '2026-12-16 09:00', 'utama', ['baterai' => 4, 'spo2' => 6], false);   // surat jalan draf
$so9 = $direct('mitrabahagia', '2026-12-02 11:00', 'sales', 'PO-MB-1202', [['elektroda', 10]], 'Dibatalkan pelanggan.');
$step('2026-12-03 10:00', 'sales', fn () => $so9->fresh()->cancel());

// --- Retur penjualan: 1 monitor dari faktur Harapan Sentosa kembali ke gudang (muncul sebagai "Retur" di rekap PPN) ---------
at('2026-11-12 10:00');
as_($U['gudang']);
$line1 = $inv1->lines()->whereIn('sales_order_line_id', $so1->lines()->where('item_id', $items['monitor']->id)->pluck('id'))->first();
$ret1 = SalesReturn::record($inv1->fresh(), today(), 'Satu monitor ditukar karena layar bergaris', [$line1->id => ['qty' => 1, 'restock' => true, 'serials' => ['KM800-00003']]], $W['utama']->id, $U['gudang']);

// --- Penawaran lain dalam berbagai status ----------------------------------------------------------------------------------
$q7 = $quote('sukamaju', '2026-09-20 10:00', 'Penawaran patient monitor KM-800', [['monitor', 1]], 'sales');
$step('2026-09-20 10:10', 'sales', fn () => $q7->submit($U['sales']));
$step('2026-09-20 11:00', 'sales', fn () => $q7->fresh()->markSent());                      // kedaluwarsa di bawah

$q4 = $quote('sehatsejahtera', '2026-12-03 10:00', 'Penawaran servis berkala dan baterai', [['servis', 2, null, 0, 0], ['baterai', 2]], 'sales', 'kontrak');
$step('2026-12-03 10:20', 'sales', fn () => $q4->submit($U['sales']));
$step('2026-12-03 14:00', 'sales', fn () => $q4->fresh()->markSent());

$q8 = $quote('mitrabahagia', '2026-12-10 09:00', 'Penawaran stok habis pakai tahun 2027', [['elektroda', 60], ['gel', 12]], 'sales');
$step('2026-12-10 09:15', 'sales', fn () => $q8->submit($U['sales']));                       // disetujui otomatis, belum dikirim

$q9 = $quote('mitrabahagia', '2026-12-14 10:00', 'Penawaran 2 monitor tambahan (diskon 9%)', [['monitor', 2, null, 9]], 'sales');
$step('2026-12-14 10:30', 'sales', fn () => $q9->submit($U['sales']));                       // menunggu persetujuan

$q10 = $quote('bhaktinusantara', '2026-12-16 11:00', 'Penawaran monitor pasien bangsal', [['monitor', 2]], 'sales', 'semarang');   // draf

$q11 = $quote('cahayainsani', '2026-11-15 09:30', 'Penawaran syringe pump', [['syringe', 3]], 'sales');
$step('2026-11-15 09:45', 'sales', fn () => $q11->submit($U['sales']));
$step('2026-11-20 10:00', 'sales', fn () => $q11->fresh()->cancel());

$q12 = $quote('harapansentosa', '2026-12-11 09:00', 'Penawaran KMS PACS dan Omniscope', [['pacs', 1, null, 0, 11], ['omniscope', 1, null, 0, 11]], 'sales', 'pacs');
$step('2026-12-11 09:30', 'sales', fn () => $q12->submit($U['sales']));
$step('2026-12-11 14:00', 'sales', fn () => $q12->fresh()->markSent());
$step('2026-12-16 09:00', 'sales', fn () => $q12->fresh()->accept());     // diterima, belum dibuatkan pesanan

at('2026-12-16 18:00');
Quotation::expireOverdue();

$ID += [
    'penawaran_q1_diterima_jadi_pesanan' => $q1->id, 'penawaran_q2_diskon_manajer' => $q2->id, 'penawaran_q3' => $q3->id, 'penawaran_q4_terkirim' => $q4->id, 'penawaran_q5_ditolak_pelanggan' => $q5->id,
    'penawaran_q6_tender' => $q6->id, 'penawaran_q7_kedaluwarsa' => $q7->id, 'penawaran_q8_disetujui' => $q8->id, 'penawaran_q9_menunggu_persetujuan' => $q9->id, 'penawaran_q10_draf' => $q10->id,
    'penawaran_q11_dibatalkan' => $q11->id, 'penawaran_q12_diterima_tanpa_pesanan' => $q12->id,
    'pesanan_so1' => $so1->id, 'pesanan_so2' => $so2->id, 'pesanan_so3_sebagian' => $so3->id, 'pesanan_so4' => $so4->id, 'pesanan_langsung_so5' => $so5->id, 'pesanan_langsung_jasa_so6' => $so6->id,
    'pesanan_so7_menunggu_kirim' => $so7->id, 'pesanan_so8_langsung' => $so8->id, 'pesanan_so9_batal' => $so9->id,
    'sj_do1' => $do1->id, 'sj_do2' => $do2->id, 'sj_do3' => $do3->id, 'sj_do4' => $do4->id, 'sj_do5' => $do5->id, 'sj_do6' => $do6->id, 'sj_do7_draf' => $do7->id, 'sj_do8' => $do8->id,
    'faktur_inv1_lunas' => $inv1->id, 'faktur_inv2_sebagian_jatuh_tempo' => $inv2->id, 'faktur_inv3_dibatalkan_bulan_berikut' => $inv3->id, 'faktur_inv3b_terbit_ulang_lunas' => $inv3b->id,
    'faktur_inv4_belum_dibayar' => $inv4->id, 'faktur_inv5_ppn_tanpa_nomor_faktur_pajak' => $inv5->id, 'faktur_inv6_tanpa_ppn' => $inv6->id, 'faktur_inv8_jatuh_tempo' => $inv8->id,
    'retur_jual_inv1' => $ret1->id,
];
foreach ($opps as $k => $o) {
    $ID['prospek_'.$k] = $o->id;
}
