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
| Slip dan laporan | `PayslipController`, `MyPayslipController`, `ReportController`, `Support/Dashboard` | `payslips/show`, `my-payslips/index`, `reports/{pph21,bpjs,spt-masa}` (lihat bagian 7) |

## 7. Keluaran pajak (Fase 6)

Di Penggajian › Laporan (segmen **PPh 21 / SPT Masa / BPJS**, izin `gaji.lihat`). Semuanya **data untuk mengisi dan memeriksa**, bukan bukti potong atau berkas unggah resmi.

| Keluaran | Rute | Isi |
|---|---|---|
| Ringkasan bukti potong tahunan (PDF A4 hitam putih, satu karyawan) | `payroll-reports/pph21/{karyawan}/a1.pdf?year=` (tautan per baris di Laporan PPh 21) | Pemotong (nama, NPWP dari Pengaturan Situs `company_npwp`), penerima (nama, alamat, jenis kelamin, status PTKP, jabatan; NIK/NPWP hanya bagi `karyawan.data-sensitif`, selain itu "Disamarkan"), penghitungan setahun bernomor baris Formulir 1721-A1 (8, 9, 10, 12, 13, 15, 16, 17, 18, 21, 22a, 23a) |
| Rekap SPT Masa PPh 21 bulanan (layar) | `payroll-reports/spt-masa?year=&month=` | Per penerima pada periode **disetujui/dibayar** bulan itu: NPWP/NIK (data sensitif), nama, status PTKP, bruto kena pajak, metode (TER + tarif, atau Tarif Pasal 17 di masa pajak terakhir), PPh 21 dipotong; ringkasan jumlah penerima, total bruto, total PPh; tenggat "umumnya" |
| CSV rekap SPT Masa | `payroll-reports/spt-masa.csv` | Kop CSV seragam; kolom `NPWP/NIK, Nama, Kode objek pajak, Penghasilan bruto, PPh 21 dipotong` lalu kolom info sistem `Status PTKP, Metode, Tarif TER (%), Catatan`; baris total |

Perilaku: A1 memakai `details.final` dari slip masa pajak terakhir bila ada; bila belum (mis. baru Maret), angka dihitung dengan `Pph21::finalMonth` atas slip yang sudah disetujui + saldo awal dan **diberi tanda PERKIRAAN** (22a = seluruh PPh yang sudah dipotong sampai saat itu, 23a = selisih perkiraan). Periode yang belum disetujui tidak ikut. SPT Masa untuk bulan tanpa periode disetujui: layar menampilkan pesan dan tabel kosong (pilihan bulan tetap bisa dipakai), CSV ditolak dengan pesan. Rute A1 memakai parameter `{recipient}` (bukan `{employee}`) supaya pengikat rute karyawan, yang membatasi daftar karyawan, tidak membuat Keuangan (gaji.lihat tanpa karyawan.lihat) mendapat 404.

### Hasil riset format resmi (dicek 5 Des 2026)

**Terverifikasi dari teks resmi** (PDF PER-2/PJ/2024 dan PER-11/PJ/2025 dibaca langsung; salinannya dari cermin karena berkas di jdih.kemenkeu.go.id dan pajak.go.id memberi 404):
- PER-2/PJ/2024 Lampiran I huruf A angka 4 (gambar formulir) dan huruf B (petunjuk pengisian): Formulir 1721-A1 berbagian A Identitas Penerima (1 NPWP, 2 NIK, 3 nama, 4 alamat, 5 jenis kelamin, 6 status/tanggungan PTKP, 7 nama jabatan, 8 karyawan asing, 9 kode negara), B Rincian Penghasilan dan Penghitungan PPh 21 (kode objek pajak 21-100-01 pegawai tetap / 21-100-02 pensiunan berkala; baris 1 s.d. 7 rincian bruto, 8 jumlah bruto, 9 biaya jabatan/pensiun, 10 iuran pensiun/hari tua, 11 zakat/sumbangan keagamaan wajib, 12 jumlah pengurangan, 13 neto, 14 neto masa sebelumnya, 15 neto setahun/disetahunkan, 16 PTKP, 17 PKP, 18 PPh atas PKP, 19 dan 20 sudah dipotong/DTP masa sebelumnya (pegawai pindahan), 21 PPh terutang, 22a/22b dipotong/DTP selain masa terakhir, 23a/23b kurang/lebih bayar masa terakhir), C Identitas Penandatangan. Dibuat pada masa pajak terakhir (Desember, atau bulan berhenti), diberikan ke penerima paling lama 1 bulan setelah itu; satu bukti untuk satu penerima, satu kode objek pajak, satu tahun pajak atau bagiannya.
- PER-2/PJ/2024 Formulir 1721-I (daftar bukti potong pegawai tetap, lampiran SPT Masa): kolom NPWP/NIK, nama, nomor bukti, tanggal bukti, kode objek pajak, bruto, PPh dipotong, masa perolehan (hanya untuk satu tahun pajak), kode negara, keterangan SKB/DTP.
- PER-11/PJ/2025 (22 Mei 2025, teks pasal): mulai Masa Pajak Januari 2025 bukti potong PPh 21/26 berbentuk dokumen elektronik lewat modul eBupot (Pasal 6 ayat 2); formulir **BPA1** (pegawai tetap/pensiunan berkala), BPA2, BP21, BP26 menggantikan 1721-A1, 1721-VI/VII/VIII (Pasal 6 ayat 1); BPA1 dibuat untuk masa pajak terakhir dan diberikan paling lama 1 bulan sesudahnya (Pasal 7); lampiran SPT Masa **L-IA** (bulanan), **L-IB** (masa terakhir), **L-II** (setahun), L-III (bukan pegawai tetap) (Pasal 11); Pasal 130: masa sampai Desember 2024 masih memakai PER-2/PJ/2024.

**Belum terverifikasi** (jangan dianggap pasti):
- Susunan kolom dan baris **BPA1, L-IA, L-IB, L-II** (lampiran formulir PER-11/PJ/2025 tidak ada pada salinan yang terbaca) dan **templat impor XML/Excel Coretax**. Karena itu A1 di sini memakai nomor baris 1721-A1 yang terverifikasi, dan CSV hanya mengikuti urutan Formulir 1721-I untuk lima kolom pertama; kolom sesudahnya berjudul netral (info sistem).
- Ada-tidaknya kolom "memakai TER" di Coretax: tidak ditemukan. Tarif TER ditampilkan sebagai info sistem.
- Pemadanan baris 1 s.d. 7 (rincian bruto): sistem tidak memecahnya per baris (saldo awal hanya memuat total), jadi hanya baris 8 yang diisi.
- Tenggat: lapor SPT Masa paling lambat tanggal 20 bulan berikutnya dan setor tanggal **15** (bukan 10) menurut PMK 81/2024 hanya dari pemberitaan DDTC (news.ddtc.co.id: "Kapan Batas Waktu Bayar dan Lapor SPT Masa PPh 21", dan "PMK 81/2024 Terbit, Coretax Seragamkan Tanggal Setor Pajak", Pasal 94 ayat 2); teks PMK 81/2024 sendiri belum diperiksa. Tanggal 10 adalah aturan lama (PMK 242/2014, dicabut 1 Jan 2025 menurut sumber yang sama). Pada tampilan ditulis "umumnya".

Sumber: PER-2/PJ/2024 (cermin: www.pbtaxand.com/assets/uploads/files/1707222912-PER2PJ2024.pdf, klikpajak.id/wp-content/uploads/2024/02/PER-2-PJ-2024.pdf); PER-11/PJ/2025 (klikpajak.id/wp-content/uploads/2023/03/PER-No-11-Tahun-2025.pdf); pajakku.com/artikel/perubahan-bupot-dan-spt-masa-pph-2126-di-coretax (pemetaan nama formulir, sumber sekunder); news.ddtc.co.id/berita/nasional/1801448 (isian A1 di eBupot 21/26 v1.4, Maret 2024, sudah usang untuk Coretax).

**Batasan:** tidak ada berkas XML/impor Coretax, nomor bukti potong, tanda tangan elektronik, atau NITKU (PER-11/PJ/2025 mewajibkan NITKU pemotong pada bukti potong; belum dicatat di sistem); pegawai pindahan (baris 14, 19, 20) dan PPh DTP (20, 22b, 23b) tidak dihitung; zakat wajib (baris 11) tidak didukung; ringkasan A1 untuk karyawan berhenti di tengah tahun memakai perhitungan bulan berhenti, bukan disetahunkan.
