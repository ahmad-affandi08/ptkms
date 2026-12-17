<?php

use App\Domain\FieldService\Models\PartnerLocation;
use App\Domain\FieldService\Models\ServiceReport;
use App\Domain\Inventory\Models\Item;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\Opportunity;
use App\Domain\Site\Models\Inquiry;
use App\Domain\Site\Models\Project;
use App\Domain\Site\Models\Testimonial;
use Illuminate\Support\Str;

$itemId = fn (string $sku) => Item::where('sku', $sku)->value('id');

// --- Pesan dari situs ---------------------------------------------------------------------------------------------------------------
$inq = function (string $when, string $topic, string $name, ?string $inst, string $email, string $phone, string $message, ?string $sku = null, string $status = 'new', ?string $notes = null) use ($itemId): Inquiry {
    at($when);

    return Inquiry::create(['item_id' => $sku ? $itemId($sku) : null, 'name' => $name, 'institution' => $inst, 'email' => $email, 'phone' => $phone, 'topic' => $topic, 'message' => $message, 'status' => $status, 'notes' => $notes, 'ip' => '203.0.113.'.mt_rand(10, 200)]);
};
$toLead = function (Inquiry $i) use ($U): Opportunity {
    $name = filled($i->institution) ? $i->institution : $i->name;
    $customer = Customer::where('name_key', Customer::key($name))->first() ?? Customer::create(['name' => $name, 'status' => 'prospect', 'type' => 'other', 'phone' => $i->phone, 'email' => $i->email, 'owner_id' => $U['sales']->id]);
    $customer->contacts()->firstOrCreate(['name' => $i->name], ['phone' => $i->phone, 'email' => $i->email, 'is_primary' => true]);
    $o = Opportunity::create(['customer_id' => $customer->id, 'title' => (Inquiry::TOPICS[$i->topic] ?? 'Pesan dari situs').': '.Str::limit((string) $i->message, 80), 'source' => 'website', 'owner_id' => $U['sales']->id, 'inquiry_id' => $i->id]);
    $i->status === 'new' && $i->update(['status' => 'in_progress']);

    return $o;
};
$toService = function (Inquiry $i) {
    $r = ServiceReport::create(['inquiry_id' => $i->id, 'customer_name' => Str::limit(filled($i->institution) ? $i->institution : $i->name, 120, ''), 'customer_phone' => $i->phone,
        'device_name' => Str::limit($i->item->name ?? 'Perlu dipastikan teknisi', 100, ''), 'complaint' => $i->message]);
    $i->status === 'new' && $i->update(['status' => 'in_progress']);

    return $r;
};

as_($U['admin']);
$q1 = $inq('2026-11-10 09:12', 'quotation', 'dr. Siska Anggraeni', 'RS Medika Utama Contoh', 'siska@contoh.test', '0812-3300-1101', 'Kami membutuhkan 4 unit patient monitor untuk ruang ICU baru. Mohon penawaran dan estimasi pengiriman ke Tangerang.', 'PM-KM800', 'new');
$o1 = $toLead($q1);
at('2026-11-11 10:00'); $q1->update(['notes' => 'Sudah dihubungi sales; menunggu spesifikasi ruang ICU.']);
$q2 = $inq('2026-11-18 14:40', 'service', 'Bpk. Hari Setiawan', 'Klinik Utama Cahaya Insani', 'hari@contoh.test', '0813-4400-2202', 'Mesin anestesi kami muncul alarm tekanan rendah dan tidak bisa dipakai operasi. Mohon dikirim teknisi.', 'AN-AX5', 'new');
$sr1 = $toService($q2);
$q3 = $inq('2026-10-27 08:05', 'service', 'Ns. Dewi Lestari', 'RS Ibu dan Anak Kasih Bunda', 'dewi@contoh.test', '0821-5500-3303', 'Syringe pump di NICU sering error occlusion. Mohon dicek.', 'SP-20', 'new');
$sr2 = $toService($q3);
$q4 = $inq('2026-12-02 11:25', 'consultation', 'Ibu Marlina', 'Puskesmas Kecamatan Sukamaju', 'marlina@contoh.test', '0857-6600-4404', 'Apakah KMS PACS bisa dipasang di komputer yang ada di puskesmas kami? Kami hanya punya satu unit USG.', 'WEB-KMS-PACS', 'new');
$q5 = $inq('2026-12-09 16:10', 'quotation', 'Bpk. Reza Pahlevi', 'Laboratorium Klinik Prima Medika', 'reza@contoh.test', '0878-7700-5505', 'Minta penawaran gel ultrasound 5 liter sebanyak 40 jerigen dan elektroda EKG 20 boks.', 'CS-GEL5L', 'new');
$q6 = $inq('2026-10-20 13:00', 'other', 'Sdri. Ayu Kartika', null, 'ayu@contoh.test', '0896-8800-6606', 'Apakah perusahaan membuka lowongan teknisi elektromedis? Saya lulusan D3 Teknik Elektromedik.', null, 'done', 'Sudah dibalas: lowongan dibuka November lewat situs.');
$q7 = $inq('2026-12-12 10:35', 'quotation', 'dr. Hendro Wibowo', 'RSUD Kabupaten Tirta Wangi', 'hendro@contoh.test', '0811-9900-7707', 'Rencana pengadaan 2 lampu operasi LED untuk kamar bedah baru; mohon brosur dan harga.', 'OL-LED700', 'new');
$o7 = $toLead($q7);
$q8 = $inq('2026-12-16 07:50', 'service', 'Bpk. Anwar Hasibuan', 'RS Bhakti Nusantara', 'anwar@contoh.test', '0822-1010-8808', 'Patient monitor bed 3 layarnya berkedip. Masih garansi, nomor seri KM800-00002.', 'PM-KM800', 'new');
$q9 = $inq('2026-12-17 08:20', 'other', 'Sdr. Fikri Maulana', 'CV Mitra Medika Contoh', 'fikri@contoh.test', '0838-1212-9909', 'Kami distributor di Lampung, apakah ada program kemitraan penjualan?', null, 'new');

// --- Laporan servis -------------------------------------------------------------------------------------------------------------------
$sign = fn (string $who) => signature($who);
$fill = function (ServiceReport $r, array $d) {
    $r->update(['details' => [...($r->details ?? []), ...$d]]);
};
$report = function (string $when, string $cust, string $addr, string $phone, string $device, string $serial, string $loc, string $complaint, ?string $inquiry = null) {
    at($when);

    return ServiceReport::create(['customer_name' => $cust, 'customer_address' => $addr, 'customer_phone' => $phone, 'device_name' => $device, 'serial_number' => $serial, 'device_location' => $loc, 'complaint' => $complaint]);
};

at('2026-11-18 15:00');
as_($U['manajer']);
$sr2->update(['serial_number' => 'SP20-00003', 'device_location' => 'NICU']);
at('2026-10-27 09:00'); $sr2->assignTo($U['teknisi2'], $U['manajer']);
at('2026-10-29 13:00');
$fill($sr2->refresh(), ['job_info' => ['inspection', 'repair'], 'equipment_status' => 'Warranty', 'service_description' => 'Sensor oklusi kotor dan sedikit bergeser. Dibersihkan dan dikalibrasi ulang.', 'conclusion' => 'Alat berfungsi normal.', 'recommendation' => 'Bersihkan unit setiap bulan.',
    'device_rows' => [['description' => 'Syringe Pump SP-20', 'serial_no' => 'SP20-00003', 'sw_version' => '2.1', 'location' => 'NICU', 'work_start' => '10:00', 'work_finish' => '12:30']],
    'spareparts' => [['qty' => '1', 'part_no' => 'SP-OCC-01', 'description' => 'Sensor oklusi', 'status' => 'Implemented']],
    'fse_name' => $U['teknisi2']->name, 'approved_by' => 'Ns. Dewi Lestari', 'approved_date' => '2026-10-29', 'approved_signature' => $sign('dewi'), 'carried_by' => $U['teknisi2']->name, 'carried_date' => '2026-10-29', 'carried_signature' => $sign('fajar')]);
$sr2->refresh()->ensureSigned(); $sr2->update(['action_taken' => 'Pembersihan dan kalibrasi sensor oklusi.']);
$sr2->moveTo('done', $U['teknisi2'], 'Selesai dan ditandatangani pelanggan.');

$sr3 = $report('2026-11-04 08:30', 'RS Harapan Sentosa', 'Jl. Raya Bogor No. 12, Kota Bogor', '0251-8300001', 'Patient Monitor KM-800', 'KM800-00001', 'ICU bed 2', 'Pembacaan SpO2 tidak stabil.');
at('2026-11-04 09:00'); $sr3->assignTo($U['teknisi'], $U['manajer']);
at('2026-11-05 14:00');
$fill($sr3->refresh(), ['job_info' => ['repair'], 'equipment_status' => 'Contract service', 'service_description' => 'Sensor SpO2 rusak, diganti baru.', 'conclusion' => 'Pembacaan normal.', 'recommendation' => 'Siapkan sensor cadangan.',
    'device_rows' => [['description' => 'Patient Monitor KM-800', 'serial_no' => 'KM800-00001', 'sw_version' => '3.0.2', 'location' => 'ICU bed 2', 'work_start' => '09:30', 'work_finish' => '11:00']], 'spareparts' => [['qty' => '1', 'part_no' => 'SP-SPO2A', 'description' => 'Sensor SpO2 Dewasa', 'status' => 'Implemented']],
    'approved_by' => 'Sri Mulyani, Amd.Kep', 'approved_date' => '2026-11-05', 'approved_signature' => $sign('sri'), 'carried_by' => $U['teknisi']->name, 'carried_date' => '2026-11-05', 'carried_signature' => $sign('agus')]);
$sr3->refresh()->ensureSigned(); $sr3->update(['action_taken' => 'Ganti sensor SpO2.']); $sr3->moveTo('done', $U['teknisi'], 'Selesai.');

$sr4 = $report('2026-12-08 10:15', 'RSU Mitra Bahagia', 'Jl. Melati No. 5, Depok', '021-7700123', 'Lampu Operasi LED OL-700', 'OL700-00001', 'Kamar bedah 1', 'Lampu redup di satu sisi.');
at('2026-12-08 11:00'); $sr4->assignTo($U['teknisi'], $U['manajer']);
at('2026-12-10 09:30');
$fill($sr4->refresh(), ['job_info' => ['inspection'], 'equipment_status' => 'Warranty', 'service_description' => 'Modul LED sisi kiri perlu diganti; suku cadang dipesan.', 'recommendation' => 'Jadwalkan penggantian modul LED.',
    'device_rows' => [['description' => 'Lampu Operasi LED OL-700', 'serial_no' => 'OL700-00001', 'location' => 'Kamar bedah 1', 'work_start' => '09:00', 'work_finish' => '10:30']], 'spareparts' => [['qty' => '1', 'part_no' => 'OL-LED-MOD', 'description' => 'Modul LED kiri', 'status' => 'Recommendation']]]);

$sr5 = $report('2026-12-14 13:45', 'RS Ibu dan Anak Kasih Bunda', 'Jl. Kenanga No. 18, Bekasi', '021-8800456', 'Infus Pump IP-300', 'IP300-00002', 'Ruang rawat inap lantai 2', 'Alarm udara berbunyi terus.');
at('2026-12-15 08:00'); $sr5->assignTo($U['teknisi2'], $U['manajer']);

at('2026-12-16 08:00');
$ID += ['servis_permintaan_belum_ditugaskan' => $sr1->id, 'servis_selesai_dari_pesan' => $sr2->id, 'servis_selesai' => $sr3->id, 'servis_dikerjakan' => $sr4->id, 'servis_dikerjakan2' => $sr5->id,
    'pesan_baru_servis_tertaut' => $q2->id, 'pesan_peluang_tertaut' => $q1->id, 'pesan_baru' => $q4->id, 'pesan_selesai' => $q6->id, 'peluang_dari_pesan' => $o1->id, 'peluang_dari_pesan2' => $o7->id];

// --- Isi situs lain yang terkait pelanggan -------------------------------------------------------------------------------------------
at('2026-09-05 10:00');
foreach ([['32', 'Jawa Barat', 'RS Harapan Sentosa', 'Kota Bogor', 14], ['32', 'Jawa Barat', 'RSU Mitra Bahagia', 'Kota Depok', 9], ['32', 'Jawa Barat', 'RS Ibu dan Anak Kasih Bunda', 'Kota Bekasi', 6], ['31', 'DKI Jakarta', 'Laboratorium Klinik Prima Medika', 'Jakarta Selatan', 4], ['36', 'Banten', 'RSUD Kabupaten Tirta Wangi', 'Kabupaten Tangerang', 11]] as [$pc, $pn, $h, $a, $n]) {
    PartnerLocation::create(['province_code' => $pc, 'province_name' => $pn, 'hospital_name' => $h, 'address' => $a, 'maintenance_count' => $n]);
}
Project::create(['slug' => 'instalasi-icu-rs-harapan-sentosa', 'title' => 'Instalasi patient monitor ICU', 'client' => 'RS Harapan Sentosa', 'location' => 'Bogor', 'year' => 2026, 'excerpt' => 'Pengadaan dan instalasi 6 patient monitor beserta pelatihan perawat.', 'body' => 'Enam unit patient monitor KM-800 dipasang di ICU dan HCU, lengkap dengan pelatihan penggunaan dan jadwal servis berkala.', 'is_published' => true, 'sort' => 1]);
Testimonial::create(['name' => 'dr. Andi Prakoso', 'position' => 'Direktur Medik', 'institution' => 'RS Harapan Sentosa', 'quote' => 'Teknisi cepat datang dan laporan servisnya rapi, jadi kami mudah menyusun audit alat.', 'is_published' => true, 'sort' => 1]);
