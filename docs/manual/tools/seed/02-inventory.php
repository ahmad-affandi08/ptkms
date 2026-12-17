<?php

use App\Domain\FieldService\Models\Partner;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Models\StockReceipt;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Site\Models\ProductCategory;
use App\Support\DocumentNumber;

at('2026-09-02 09:00');
as_($U['gudang']);

// --- Brand (prinsipal), kategori, gudang -------------------------------------------------------------------------
$brand = [];
foreach (['kardia' => 'Kardia Meditech', 'nusa' => 'Nusa Biomedis', 'aero' => 'Aeromed Systems', 'luminar' => 'Luminar Optik'] as $k => $name) {
    $brand[$k] = Partner::create(['type' => 'brand', 'name' => $name, 'url' => 'https://contoh.test/'.$k, 'sort' => count($brand), 'is_published' => true]);
}
$cat = [];
foreach (['monitor' => ['Monitor pasien', 'Patient monitors'], 'anestesi' => ['Anestesi dan ventilasi', 'Anaesthesia and ventilation'], 'ok' => ['Kamar operasi', 'Operating room'], 'infus' => ['Pompa infus dan syringe', 'Infusion and syringe pumps'], 'habis' => ['Habis pakai dan suku cadang', 'Consumables and spare parts']] as $k => [$id, $en]) {
    $cat[$k] = ProductCategory::create(['name' => ['id' => $id, 'en' => $en], 'sort' => count($cat)]);
}
$W = [
    'utama' => Warehouse::create(['code' => 'GUD-01', 'name' => 'Gudang Utama', 'address' => 'Kantor Pusat, Kabupaten Bogor', 'is_default' => true]),
    'servis' => Warehouse::create(['code' => 'GUD-02', 'name' => 'Gudang Servis', 'address' => 'Bengkel Servis, Kabupaten Bogor', 'is_default' => false]),
];
$ID['gudang_utama'] = $W['utama']->id;
$ID['gudang_servis'] = $W['servis']->id;

// --- Barang (14 termasuk dua software dari katalog bawaan) ---------------------------------------------------------
$items = [];
$item = function (string $key, array $a) use (&$items, $brand, $cat): Item {
    $a = [...['unit' => 'unit', 'kind' => 'equipment', 'tracking' => 'none', 'min_stock' => 0, 'tax_exempt' => false, 'is_active' => true, 'is_published' => false], ...$a];
    $a['brand_id'] = isset($a['brand']) ? $brand[$a['brand']]->id : null;
    $a['product_category_id'] = isset($a['cat']) ? $cat[$a['cat']]->id : null;
    unset($a['brand'], $a['cat']);

    return $items[$key] = Item::create($a);
};
$item('monitor', ['sku' => 'PM-KM800', 'name' => 'Patient Monitor KM-800', 'model' => 'KM-800', 'brand' => 'kardia', 'cat' => 'monitor', 'kind' => 'equipment', 'tracking' => 'serial', 'sell_price' => 28500000, 'min_stock' => 2, 'registration_no' => 'AKL 20000000001', 'registration_expires' => '2029-06-30', 'warranty_months' => 12, 'is_published' => true]);
$item('anestesi', ['sku' => 'AN-AX5', 'name' => 'Mesin Anestesi AX-5', 'model' => 'AX-5', 'brand' => 'aero', 'cat' => 'anestesi', 'tracking' => 'serial', 'sell_price' => 185000000, 'min_stock' => 1, 'registration_no' => 'AKL 20000000002', 'registration_expires' => '2028-11-15', 'warranty_months' => 24]);
$item('lampu', ['sku' => 'OL-LED700', 'name' => 'Lampu Operasi LED OL-700', 'model' => 'OL-700', 'brand' => 'luminar', 'cat' => 'ok', 'tracking' => 'serial', 'sell_price' => 64000000, 'registration_no' => 'AKL 20000000003', 'registration_expires' => '2027-03-31', 'warranty_months' => 18]);
$item('syringe', ['sku' => 'SP-20', 'name' => 'Syringe Pump SP-20', 'model' => 'SP-20', 'brand' => 'nusa', 'cat' => 'infus', 'tracking' => 'serial', 'sell_price' => 9800000, 'min_stock' => 3, 'warranty_months' => 12]);
$item('infus', ['sku' => 'IP-300', 'name' => 'Infus Pump IP-300', 'model' => 'IP-300', 'brand' => 'nusa', 'cat' => 'infus', 'tracking' => 'serial', 'sell_price' => 11500000, 'min_stock' => 3, 'warranty_months' => 12]);
$item('spo2', ['sku' => 'SP-SPO2A', 'name' => 'Sensor SpO2 Dewasa (klip jari)', 'brand' => 'kardia', 'cat' => 'habis', 'kind' => 'spare_part', 'sell_price' => 850000, 'min_stock' => 10]);
$item('ekg', ['sku' => 'SP-EKG5', 'name' => 'Kabel EKG 5-lead', 'brand' => 'kardia', 'cat' => 'habis', 'kind' => 'spare_part', 'sell_price' => 1250000, 'min_stock' => 5]);
$item('baterai', ['sku' => 'SP-BAT800', 'name' => 'Baterai Patient Monitor KM-800', 'brand' => 'kardia', 'cat' => 'habis', 'kind' => 'spare_part', 'sell_price' => 2400000, 'min_stock' => 4]);
$item('elektroda', ['sku' => 'CS-ELK50', 'name' => 'Elektroda EKG Sekali Pakai (isi 50)', 'cat' => 'habis', 'kind' => 'consumable', 'tracking' => 'batch', 'unit' => 'pak', 'sell_price' => 145000, 'min_stock' => 20]);
$item('gel', ['sku' => 'CS-GEL5L', 'name' => 'Gel Ultrasound 5 Liter', 'cat' => 'habis', 'kind' => 'consumable', 'tracking' => 'batch', 'unit' => 'jerigen', 'sell_price' => 185000, 'min_stock' => 6]);
$item('servis', ['sku' => 'JS-SERVIS', 'name' => 'Jasa Servis Berkala Alat Kesehatan', 'kind' => 'service', 'unit' => 'kunjungan', 'sell_price' => 2500000]);
$item('kalibrasi', ['sku' => 'JS-KALIB', 'name' => 'Jasa Kalibrasi Alat', 'kind' => 'service', 'unit' => 'alat', 'sell_price' => 750000]);
$pacs = Item::where('slug', 'kms-pacs')->first();
$pacs->update(['sell_price' => 120000000]);
$omni = Item::where('slug', 'omniscope')->first();
$omni->update(['sell_price' => 45000000]);
$items['pacs'] = $pacs;
$items['omniscope'] = $omni;
foreach ($items as $k => $it) {
    $ID['barang_'.$k] = $it->id;
}

// --- Pemasok -------------------------------------------------------------------------------------------------------
$S = [];
foreach ([
    'kardia' => ['PT Kardia Meditech Indonesia', 'Kawasan Industri Contoh Blok C-4, Cikarang', 'Cikarang', '021-5550101', 'penjualan@kardia.contoh.test', 'Maya Anggraini', 30, 'Bank Mandiri'],
    'aero' => ['PT Aeromed Distribusi', 'Jl. Perdagangan No. 8, Jakarta Utara', 'Jakarta', '021-5550202', 'order@aeromed.contoh.test', 'Rudi Santoso', 45, 'BCA'],
    'nusa' => ['CV Nusa Biomedis', 'Jl. Raya Contoh No. 21, Bandung', 'Bandung', '022-5550303', 'sales@nusabio.contoh.test', 'Dewi Lestari', 14, 'BNI'],
    'sinar' => ['PT Sinar Elektrika Medis', 'Jl. Industri No. 5, Tangerang', 'Tangerang', '021-5550404', 'cs@sinarelektrika.contoh.test', 'Joko Susilo', 30, 'BCA'],
    'listrik' => ['PT Jaringan Listrik Contoh', 'Jl. Utilitas No. 1, Bogor', 'Bogor', '0251-555050', 'tagihan@contoh.test', null, 14, null],
] as $k => [$name, $addr, $city, $phone, $email, $pic, $terms, $bank]) {
    $S[$k] = Supplier::create(['name' => $name, 'name_key' => Str::slug($name), 'npwp' => '01.000.000.0-000.'.sprintf('%03d', count($S)), 'address' => $addr, 'city' => $city, 'phone' => $phone, 'email' => $email,
        'contact_person' => $pic, 'payment_terms_days' => $terms, 'bank_name' => $bank, 'bank_account' => $bank ? '88100'.sprintf('%05d', count($S) + 1) : null, 'bank_holder' => $bank ? $name : null, 'is_active' => true]);
    $ID['pemasok_'.$k] = $S[$k]->id;
}

// --- Penerimaan barang tanpa pesanan pembelian (stok awal suku cadang dan barang habis pakai) -------------------------
at('2026-09-03 10:00');
$grn = StockReceipt::create(['number' => DocumentNumber::next('GR'), 'warehouse_id' => $W['utama']->id, 'received_on' => today(), 'supplier_name' => $S['kardia']->name, 'supplier_doc_no' => 'SJ-KRD-0912', 'notes' => 'Stok awal suku cadang', 'created_by' => $U['gudang']->id]);
foreach ([['spo2', 30, 520000], ['ekg', 12, 780000], ['baterai', 8, 1650000]] as [$k, $q, $c]) {
    $grn->lines()->create(['item_id' => $items[$k]->id, 'qty' => $q, 'unit_cost' => $c]);
}
$grn->post($U['gudang']);
$ID['penerimaan_stok_awal'] = $grn->id;

at('2026-09-04 11:00');
$grn2 = StockReceipt::create(['number' => DocumentNumber::next('GR'), 'warehouse_id' => $W['utama']->id, 'received_on' => today(), 'supplier_name' => $S['sinar']->name, 'supplier_doc_no' => 'DO-SEM-2201', 'notes' => 'Barang habis pakai', 'created_by' => $U['gudang']->id]);
$grn2->lines()->create(['item_id' => $items['elektroda']->id, 'qty' => 120, 'unit_cost' => 88000, 'batch_no' => 'ELK-2609A', 'expiry_date' => '2028-09-30']);
$grn2->lines()->create(['item_id' => $items['elektroda']->id, 'qty' => 60, 'unit_cost' => 90000, 'batch_no' => 'ELK-2511B', 'expiry_date' => '2027-01-31']);
$grn2->lines()->create(['item_id' => $items['gel']->id, 'qty' => 24, 'unit_cost' => 112000, 'batch_no' => 'GEL-2607', 'expiry_date' => '2027-02-28']);
$grn2->post($U['gudang']);
$ID['penerimaan_habis_pakai'] = $grn2->id;

// Penerimaan berstatus draf (belum diposting) untuk contoh layar daftar.
at('2026-12-15 14:00');
$grnDraft = StockReceipt::create(['number' => DocumentNumber::next('GR'), 'warehouse_id' => $W['servis']->id, 'received_on' => today(), 'supplier_name' => $S['sinar']->name, 'supplier_doc_no' => 'DO-SEM-2288', 'notes' => 'Menunggu dihitung ulang', 'created_by' => $U['gudang']->id]);
$grnDraft->lines()->create(['item_id' => $items['spo2']->id, 'qty' => 10, 'unit_cost' => 530000]);
$ID['penerimaan_draf'] = $grnDraft->id;

// Penyesuaian stok (hasil stok opname): kurangi 2 pak elektroda yang rusak.
at('2026-11-30 16:00');
$adj = StockAdjustment::create(['number' => DocumentNumber::next('ADJ'), 'warehouse_id' => $W['utama']->id, 'adjusted_on' => today(), 'reason' => 'Stok opname akhir November: kemasan rusak', 'created_by' => $U['gudang']->id]);
$batch = App\Domain\Inventory\Models\StockBatch::where('batch_no', 'ELK-2511B')->first();
$adj->lines()->create(['item_id' => $items['elektroda']->id, 'batch_id' => $batch->id, 'qty_diff' => -2]);
$adj->post($U['gudang']);
$ID['penyesuaian_stok'] = $adj->id;
