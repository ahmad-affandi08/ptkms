# Penggajian (Fase 5): aturan, data, dan kontrak layar

Penggajian karyawan tetap di Indonesia: gaji, tunjangan, lembur, THR, potongan, BPJS, PPh 21, slip, jurnal, dan laporan.
Semua aturan di bawah dari peraturan yang berlaku; **sumbernya dicatat di sini supaya konsultan pajak bisa memeriksa**.

## 1. Aturan yang dipakai dan seberapa pasti

| Aturan | Angka | Sumber | Status |
|---|---|---|---|
| PPh 21 bulanan (Jan s.d. bulan sebelum masa pajak terakhir) | Tarif Efektif Rata-rata (TER) kategori A, B, C atas penghasilan bruto sebulan | PP 58/2023 Lampiran A-C, PMK 168/2023 | **Terverifikasi**: tabel disalin dari salinan resmi jdih.kemenkeu.go.id dan diuji terhadap contoh di Lampiran PMK 168/2023 (`tests/Unit/PayrollEngineTest`) |
| Kategori TER | A: TK/0, TK/1, K/0; B: TK/2, TK/3, K/1, K/2; C: K/3 | PP 58/2023 Pasal 2 ayat (4) | Terverifikasi |
| Masa pajak terakhir (Desember, atau bulan berhenti) | Hitung ulang setahun dengan tarif Pasal 17, dikurangi yang sudah dipotong | PMK 168/2023 Bagian Pertama I.2 dan contohnya | Terverifikasi (contoh Tuan A, B, D lulus persis) |
| Tarif Pasal 17 | 5% s.d. 60 jt; 15% s.d. 250 jt; 25% s.d. 500 jt; 30% s.d. 5 M; 35% di atasnya | UU PPh Pasal 17 (UU 7/2021) | Tiga lapisan pertama dikonfirmasi contoh PMK; 30% dan 35% dari UU HPP |
| PTKP | TK/0 Rp54 jt; +Rp4,5 jt untuk kawin dan tiap tanggungan (maks. 3) | UU PPh Pasal 7; contoh PMK 168 | Terverifikasi untuk Rp54 jt dan Rp4,5 jt; **cek ke PMK terbaru bila ada perubahan 2026** (tidak ditemukan) |
| Biaya jabatan | 5% penghasilan bruto, maks. Rp500.000/bulan (Rp6 jt/tahun) | PMK 168/2023 Pasal 10 | Terverifikasi (berlaku per Des 2025 menurut DJP) |
| Penghasilan bruto | Gaji, tunjangan, lembur, bonus, THR **+ iuran JKK, JKM, dan BPJS Kesehatan yang dibayar perusahaan**; iuran JHT/JP perusahaan bukan penghasilan | PMK 168/2023 Pasal 5 ayat (3) dan contoh Tuan A | Terverifikasi |
| Pengurang | Iuran JHT dan JP bagian pegawai (hanya di perhitungan Desember) | PMK 168/2023 Pasal 10 | Terverifikasi |
| Tanpa NPWP/NIK | PPh 21 dikali 120% | UU PPh Pasal 21 ayat (5) | Dari UU; belum diuji dengan contoh |
| BPJS Kesehatan | 4% perusahaan + 1% pegawai, upah maks. Rp12 jt | Perpres 59/2024; BPJS Kesehatan | **Belum diverifikasi** ke sumber resmi (situs tidak terbaca); angka bisa diubah di Aturan Penggajian |
| BPJS Ketenagakerjaan | JHT 3,7% + 2%; JP 2% + 1% (batas upah Rp10.547.400 sejak Mar 2025); JKK 0,24%; JKM 0,30% | PP 44/2015, PP 45/2015, surat BPJS TK | **Belum diverifikasi**; **batas upah JP naik tiap Maret: perbarui dari surat BPJS TK**; JKK memakai kelompok risiko terendah (0,24%), ubah per karyawan bila perlu |
| THR | Masa kerja ≥12 bln: 1 bulan upah; 1 sampai <12 bln: masa kerja/12 × 1 bulan upah | Permenaker 6/2016 | **Belum diverifikasi**; pembulatan sisa hari belum jelas, jadi bawaannya tidak dibulatkan (bisa diatur) |
| Lembur | Upah sejam = 1/173 upah sebulan; pengali hari kerja 1,5 lalu 2; libur 2, 3, 4 | PP 35/2021, Kepmenakertrans 102/2004 | Sudah dipakai di modul Lembur (Fase 1); pembagi 173 bisa diatur |

**Tidak didukung (sengaja, sebut ke konsultan bila dibutuhkan):** karyawan asing (subjek pajak luar negeri), pegawai harian lepas dan TER harian, status K/I (penghasilan istri digabung; diperlakukan sebagai K), zakat wajib lewat perusahaan, pesangon/uang pensiun/JHT yang dicairkan (tarif final), PPh 21 DTP (insentif pemerintah: PMK 105/2025 hanya untuk industri tertentu dan PMK 6/2026 untuk peserta magang; tidak berlaku bagi perusahaan ini), pindah cabang, penghasilan dari dua pemberi kerja, kompensasi PKWT, dan pelaporan e-Bupot/Coretax (laporan di sini memberi data untuk diisikan, bukan berkas unggah resmi).

## 2. Cara hitung (ringkas)

Per karyawan per periode (`Support/PayrollCalculator`, aturan pajak di `Support/Pph21`, BPJS di `Support/Bpjs`, THR di `Support/Thr`):

1. **Bagian bulan**: masuk/berhenti di tengah bulan dihitung proporsional menurut hari kerja jadwal (`prorate`).
2. **Penghasilan**: gaji pokok + tunjangan (komponen `in_wage` = upah tetap) + tunjangan tidak tetap + lembur (jam setara upah × upah tetap/173) + penyesuaian (bonus, THR).
3. **Potongan alfa**: upah tetap penuh / hari kerja bulan itu × hari alfa (dari Rekap Absensi); bisa dimatikan.
4. **BPJS** atas upah (gaji pokok + tunjangan tetap), batas upah Kesehatan dan JP dari aturan.
5. **PPh 21**: TER pada bruto sebulan (termasuk premi JKK, JKM, Kesehatan perusahaan); di masa pajak terakhir hitung ulang setahun memakai riwayat (slip bulan-bulan sebelumnya di sistem + **Saldo Awal** bila sebelum sistem ini). Kelebihan potong dikembalikan sebagai penambah gaji bersih.
6. **Pajak ditanggung perusahaan**: tunjangan pajak (gross up) dicari iteratif sampai sama dengan pajaknya.
7. **Gaji bersih** = penghasilan tunai + tunjangan pajak − potongan alfa − BPJS pegawai − PPh 21 − kasbon/potongan lain.
8. **Pengaman**: slip diberi `details.blocker` bila (a) masa pajak terakhir tanpa riwayat (`saldo_awal`: PPh 21 sementara dihitung TER) atau (b) gaji bersih negatif (`gaji_negatif`). **Periode dengan slip berblocker tidak boleh disetujui.** `details.warnings` memuat peringatan lain (NIK/NPWP kosong, status PTKP berbeda dari data karyawan).

## 3. Data (migrasi `2026_12_07_090000_create_payroll_tables`)

`payroll_components` (komponen tunjangan), `employee_compensations` + `employee_compensation_items` (gaji, status PTKP, siapa menanggung pajak, ikut BPJS apa), `payroll_runs` (periode: draft → calculated → approved → paid), `payslips` + `payslip_lines` (slip: salinan angka dan rincian baris), `payroll_adjustments` (bonus, THR, kasbon, potongan sekali), `payroll_openings` (saldo awal pajak tahun berjalan). Model di `Models/`.

## 4. Izin dan alur persetujuan

`gaji.lihat` (periode, slip semua, laporan), `gaji.kelola` (gaji karyawan, komponen, buat/hitung/hapus periode, THR, penyesuaian, saldo awal), `gaji.setujui` (setujui dan tandai dibayar; **tidak boleh menyetujui periode yang dibuatnya sendiri**; unduh berkas transfer bank), `gaji.pengaturan` (aturan penggajian). Bawaan: SDM = lihat + kelola; Keuangan = lihat + setujui; Direktur = semua. Karyawan melihat **slip sendiri** setelah periode disetujui tanpa izin (pengikat rute `payslip` + `Payslip::visibleTo`).

Alur: SDM membuat periode → mengisi THR/penyesuaian → **Hitung** (bisa diulang selama belum disetujui) → Keuangan/Direktur **Setujui** (jurnal otomatis, periode terkunci, slip terlihat karyawan) → **Tandai dibayar** (jurnal pembayaran).

## 5. Jurnal (Akuntansi)

Akun diatur di Akuntansi › Aturan Akuntansi (kunci baru di `AccountingSettings::ACCOUNTS`): `payroll_expense` 6000, `payroll_payable` 2300, `payroll_tax` 2210, `employee_receivable` 1210; `bank` yang sudah ada.
Saat **disetujui** (`Ledger::payroll`): Dr `payroll_expense` = Σ(penghasilan tunai + tunjangan pajak + iuran BPJS perusahaan − potongan alfa − potongan lain non-kasbon); Cr `payroll_payable` = Σ(gaji bersih + BPJS pegawai + BPJS perusahaan); Cr `payroll_tax` = Σ PPh 21 (negatif = Dr); Cr `employee_receivable` = Σ kasbon. Saat **dibayar** (`Ledger::payrollPayment`): Dr `payroll_payable` Σ gaji bersih; Cr `bank`. Setor BPJS dan PPh dicatat lewat Voucher Keuangan seperti biasa.

## 6. Peta rute dan siapa memegang apa

Rute lengkap ada di `app/Domain/Payroll/routes.php` (nama `admin.payroll.*`). Halaman React di `resources/js/pages/admin/payroll/<sumber>/{index,form,show}.tsx`, ikuti kit di `resources/js/admin/components` dan `docs/ARCHITECTURE.md`.

| Irisan | Controller | Halaman |
|---|---|---|
| Data induk | `PayrollComponentController`, `CompensationController`, `PayrollSettingsController` | `components/index`, `compensations/{index,form}`, `settings/form` |
| Periode gaji | `PayrollRunController`, `AdjustmentController` | `runs/{index,show}` |
| Slip dan laporan | `PayslipController`, `MyPayslipController`, `ReportController`, `Support/Dashboard` | `payslips/show`, `my-payslips/index`, `reports/{pph21,bpjs}` |
