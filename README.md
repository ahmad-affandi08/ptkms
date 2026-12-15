# Website PT KMS Indonesia

Situs company profile + katalog alat kesehatan dengan dashboard konten.

- **Publik:** Laravel 13 + Inertia 3 + React 19 + Tailwind 4, dirender di server (SSR). Bahasa Indonesia di `/`, English di `/en`.
- **Dashboard:** Laravel + Inertia + React 19 + Tailwind 4 + Mantine di `/admin` (akar subdomain bila `ADMIN_DOMAIN` diisi). Tanpa Filament/Livewire. Hak akses per peran, lihat bagian Peran dan hak akses.
- **Gambar:** spatie/laravel-medialibrary, otomatis dibuat versi WebP 800px & 1920px.

## Struktur kode

```
app/Domain/<Domain>/       Site, FieldService, Sales, Inventory, Purchasing, Accounting, Hr, System
  Models/ Support/ Console/ Http/{Controllers,Requests}/ routes.php <Domain>ServiceProvider.php
app/Admin/                 kerangka layar admin: Table (daftar sisi-server), Registry (menu, dasbor), DomainProvider, login/profil/notifikasi
app/Models/ app/Support/   kernel bersama: User, Setting, Access, Bell, Money, DocumentNumber, ...
resources/js/pages/admin/  halaman admin per domain (Inertia); resources/js/admin/ = kit Mantine (components/README.md)
resources/js/pages/        situs publik (Tailwind saja; Mantine tidak ikut bundelnya)
docs/ARCHITECTURE.md       kontrak: rute, tabel, form, aksi, izin, aturan morph
```

Aturan bisnis hidup di model dan kelas Support tiap domain; layar hanya memanggilnya. Penolakan aturan (`DomainException`) otomatis tampil sebagai notifikasi galat. Model baru wajib didaftarkan di morph map (`AppServiceProvider`). Semua rute domain berbagi awalan `/admin`, jadi URI tingkat atas harus unik antar domain (dijaga `AdminRoutesTest`).

## Isi dashboard

| Menu                                                  | Untuk                                                                           |
| ----------------------------------------------------- | ------------------------------------------------------------------------------- |
| Inbox › Pesan Masuk                                   | Formulir kontak & permintaan penawaran, status baru/diproses/selesai, tombol WA |
| Konten › Layanan, Proyek, Galeri, Artikel             | Konten halaman publik (dua bahasa, SEO per item)                                |
| Stok › Barang & Stok, Kategori Barang                 | Satu master barang; bagian "Tampil di website" mengisi katalog produk publik    |
| Perusahaan › Merek (Brand), Testimoni, FAQ, Legalitas | Kepercayaan: logo prinsipal, izin & sertifikat (logo klien: Pelanggan)          |
| Sistem › Pengaturan Situs                             | Logo, hero beranda, profil, kontak, WA, sosial media, SEO per halaman           |
| Sistem › Pengguna                                     | Akun dan peran tiap orang (satu orang boleh banyak peran)                       |
| Sistem › Peran & Hak Akses                            | Mengatur isi tiap peran lewat centang hak akses; tanpa batas jumlah pengguna    |

## Lokal

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate   # isi DB_* dan ADMIN_EMAIL/ADMIN_PASSWORD
php artisan migrate --seed && php artisan storage:link
composer run dev
```

Test memakai database MySQL `ptkms_test` (lihat `phpunit.xml`): `php artisan test`.

## Peran dan hak akses

Daftar izin (`modul.aksi`, mis. `voucher.periksa`) ada di katalog `app/Support/Access.php`; peran dan isinya ada di database dan diatur dari **Sistem › Peran & Hak Akses**. `php artisan access:sync` (dijalankan migrasi, seeder, dan sebaiknya setiap deploy) menambah izin baru dan membuat peran bawaan yang belum ada, tanpa menimpa peran yang sudah diubah di dashboard; Direktur selalu memegang semua izin. Aturan yang dijaga kode: tidak ada yang bisa memberi/mengurus hak akses yang tidak dimilikinya, pembuat voucher tidak bisa memeriksa/menandatangani vouchernya sendiri, dan selalu ada minimal satu Direktur aktif. Menambah izin baru: tambahkan ke `Access::PERMISSIONS`, pakai di kode dengan `$user->can('modul.aksi')`, lalu `access:sync`.

Servis terhubung ke situs dan penjualan: tombol "Minta servis" di halaman layanan servis membuka formulir kontak dengan topik Servis / perbaikan; di Pesan Masuk, permintaan bertopik servis bisa dijadikan laporan servis (izin `servis.kelola`, satu permintaan satu laporan, tertaut dua arah); laporan yang selesai punya tombol Buat penawaran yang mengisi pelanggan dan perihal. Barang berjenis Jasa dipakai sebagai baris penawaran dan faktur, tidak tampil di katalog Produk situs (Layanan dikelola di Konten › Layanan).

Log audit (Sistem › Log audit, izin `audit.lihat`, bawaan hanya Direktur): setiap tambah/ubah/hapus pada pengguna, laporan servis, voucher, mitra, pengaturan, dan semua konten situs tercatat dengan pelaku, waktu, serta nilai lama dan baru; pemberian dan pencabutan peran atau hak akses, serta login dan login gagal, juga tercatat. Kata sandi tidak pernah ikut. Log hanya bisa dibaca dari aplikasi dan disimpan 10 tahun. Pesan masuk (Inquiry) dan unggahan berkas belum diaudit; data karyawan ikut diaudit kecuali kolom sensitifnya.

## SDM dan absensi (pengganti Gawey)

Menu **SDM**: Karyawan (data pribadi, kepegawaian, riwayat kontrak, dokumen, data sensitif terenkripsi), Absensi Saya, Riwayat Absensi, Rekap Absensi (+ Excel/PDF), Koreksi Absen, Cuti & Izin, Saldo Cuti, Lembur, Klaim Biaya, Pinjaman Karyawan, Pengumuman, Jadwal Shift, Rekrutmen, Onboarding, Penilaian Kinerja, Perjalanan Dinas. Menu **Pengaturan SDM**: Departemen, Lokasi Kerja, Jadwal Kerja, Hari Libur, Jenis Cuti, Aturan Cuti & Absensi, Aturan Perjalanan Dinas. Layanan mandiri (absen, cuti, lembur, saldo) tidak butuh izin: cukup punya data karyawan aktif yang terhubung ke akun login.

Urutan menyiapkan (SDM): isi Lokasi Kerja (koordinat dan radius), cek Jadwal Kerja, isi Hari Libur (tombol "Isi libur tetap" menambah 5 libur nasional bertanggal tetap; libur keagamaan dan cuti bersama diisi manual sesuai SKB 3 Menteri), lalu lengkapi tiap karyawan: tanggal masuk, atasan langsung, jadwal, lokasi, tipe absen. Akun yang sudah ada otomatis menjadi karyawan (tanggal masuk sengaja kosong; tanpa itu hak cuti belum dihitung).

Aturan yang dipakai (semua sebagai bawaan, bisa diubah di dashboard bila peraturan perusahaan lebih baik dari undang-undang):

- Absen: jam server (bukan jam HP), tanggal menurut zona lokasi (WIB/WITA/WIT). Tipe **Kantor** hanya bisa dalam radius lokasi; **Lapangan** (teknisi) bebas lokasi tapi koordinat, akurasi, dan selfie dicatat; **Tidak wajib** untuk direksi. Pemalsuan GPS tidak bisa dideteksi penuh; bukti disimpan untuk ditinjau SDM.
- Cuti tahunan 12 hari kerja setelah 12 bulan bekerja (UU 13/2003 Pasal 79, diubah UU 6/2023), muncul tiap ulang tahun masa kerja, hangus sesuai Aturan Cuti. Cuti khusus (menikah 3, menikahkan/khitan/baptis anak 2, istri melahirkan 2, keluarga inti meninggal 2, serumah meninggal 1, melahirkan 90 hari kalender, keguguran 45 hari) menurut Pasal 82 dan 93; sakit butuh surat dokter bila lebih dari 1 hari. Alur: karyawan, atasan, SDM; tidak ada yang menyetujui pengajuannya sendiri.
- Perjalanan dinas (menggantikan formulir Excel 001/HR/Form/2025): rincian per hari, uang muka dihitung di server, persetujuan atasan satu atau dua tahap, PDF formulir, dan voucher pencairan untuk Keuangan. Lihat [docs/PERJALANAN-DINAS.md](docs/PERJALANAN-DINAS.md).
- Klaim biaya (di luar dinas): karyawan mengajukan dari ponsel dengan foto nota (wajib, maks. 5; paling lama 90 hari ke belakang, maks. Rp50 juta), atasan langsung atau SDM (`klaim.kelola`) menyetujui, lalu Keuangan (`klaim.cairkan` + `voucher.buat`) membuat voucher pembayaran ke rekening karyawan; jurnal terbentuk saat voucher ditandatangani. Akun beban dipilih dari jenis klaim (6300/6200/6500).
- Pinjaman karyawan: diajukan dari ponsel (maks. 3x upah tetap dan Rp50 juta, 12 bulan, satu pinjaman berjalan per orang); atasan langsung atau SDM (`pinjaman.kelola`) menyetujui, Keuangan (`pinjaman.cairkan` + `voucher.buat`) membuat voucher pencairan (debit Piutang Karyawan). Mulai bulan setelah persetujuan dan setelah voucher ada, tiap perhitungan gaji membuat potongan `kasbon` otomatis (tidak bisa dihapus manual); tercatat terbayar saat periode disetujui, cicilan terakhir menyesuaikan sisa.
- Jadwal Shift (`absensi.kelola`, menu SDM): roster mingguan per karyawan; sel kosong memakai jadwal bawaan, "Libur" menjadikan hari itu hari istirahat. Dipakai absen, rekap, lembur, dan layar Jadwal kerja di ponsel. Batas: shift tidak melewati tengah malam; proporsi gaji dan hitungan hari cuti masih memakai jadwal tetap.
- Penilaian Kinerja (`kinerja.kelola`, menu SDM): SDM membuka siklus, atasan langsung menilai 5 kriteria (skala 1–5) dari ponsel, karyawan membaca hasil dan menanggapi. Karyawan tanpa atasan dinilai pemegang izin.
- Rekrutmen dan Onboarding (`rekrutmen.kelola`, menu SDM): lowongan, kandidat per tahap (melamar → seleksi → wawancara → penawaran → diterima/ditolak); menerima kandidat membuat data karyawan dan daftar onboarding.
- Pengumuman (`pengumuman.kelola`, menu SDM): tampil di Beranda dan layar Pengumuman di ponsel, bisa langsung dikirim sebagai notifikasi ke semua pengguna aktif.
- Notifikasi push (Web Push/VAPID, paket `minishlink/web-push`): pengguna mengaktifkannya dari Beranda atau Saya; setiap lonceng (`Bell::send`) ikut dikirim ke perangkat yang berlangganan lewat antrean. Kunci VAPID dibuat otomatis di `storage/app/vapid.json` (di luar git; jangan dihapus karena semua langganan jadi tak berlaku). iPhone hanya bisa bila aplikasi dipasang ke layar utama.
- Lembur menurut PP 35/2021 dan Kepmenakertrans 102/2004: paling banyak 4 jam sehari dan 18 jam seminggu; jam setara upah dihitung (hari kerja 1,5x lalu 2x; hari libur 2x, 3x, 4x) dan disimpan untuk penggajian nanti.
- Karyawan tidak dihapus; "Berhenti" mengisi status dan tanggal serta langsung menonaktifkan akun login. NIK, NPWP, BPJS, dan rekening terenkripsi, hanya terlihat dengan izin `karyawan.data-sensitif`, dan tidak masuk log audit.

Penyempurnaan pemakaian nyata: akurasi GPS dimaafkan sampai 50 m (titik sebenarnya bisa sejauh akurasi), absen pulang setelah tengah malam diterima untuk shift malam, alfa hanya dihitung sejak absensi dipakai (Aturan Cuti & Absensi › Mulai wajib absen), rekap menghitung "lupa absen pulang", dan pengingat lewat `hr:remind` tiap 30 menit (lupa absen pulang; kontrak berakhir 30 dan 7 hari lagi). Pengingat butuh scheduler: cron `* * * * * www-data cd /var/www/kms-website && php artisan schedule:run`. Hari Libur punya "Tempel daftar" untuk memasukkan SKB 3 Menteri sekaligus dan "Potong cuti" untuk cuti bersama; Lokasi Kerja punya "Tambah dari lokasi saya" (berdiri di kantor, klik, simpan); SDM bisa membuatkan akun login karyawan baru (tanpa hak akses apa pun) dari daftar Karyawan.

Belum ada: penggajian (PPh 21, BPJS, THR), jadwal shift bergilir, shift lewat tengah malam (lembur dan absen dihitung per hari kalender), pengenalan wajah, dan pemotongan cuti bersama otomatis (pakai Saldo Cuti › Sesuaikan saldo).

## Penjualan, stok, dan piutang (Fase 2)

Alur: **Prospek** (pipeline) → **Penawaran** (PDF) → **Pesanan** (dari penawaran yang diterima) → **Surat Jalan** (stok keluar) → **Faktur** (PDF, pembayaran) → **Umur Piutang**. Menu: grup Penjualan (Pelanggan, Prospek & Pipeline, Aktivitas & Tindak Lanjut, Penawaran, Pesanan, Aturan Penjualan), Stok & Pengiriman (Barang & Stok, Penerimaan Barang, Penyesuaian Stok, Surat Jalan, Pergerakan Stok, Gudang), dan Piutang (Faktur, Umur Piutang). Pesan dari situs bisa dijadikan prospek lewat tombol "Jadikan prospek" di Pesan Masuk.

Aturan yang dijaga kode (angkanya diatur di Penjualan › Aturan Penjualan, bawaan bisa diubah):

- **Pelanggan**: sales hanya melihat miliknya (manajer: plus bawahannya; admin operasional dan keuangan: semua). Nama yang sama dengan pelanggan sales lain ditolak walau ditulis berbeda ("RS. Abdi" = "rs abdi"), dan pemiliknya disebut supaya bisa berkoordinasi.
- **Diskon**: sampai 5% sales sendiri; sampai 10% perlu manajer; lebih dari itu, atau harga di bawah harga pokok, perlu Direktur. Yang berwenang menyetujui sendiri sesuai batasnya; tidak ada yang menyetujui penawaran yang butuh orang lain atas namanya. Harga pokok diambil server dan hanya terlihat dengan izin `harga-beli.lihat`.
- **PPN**: bawaan 11% (tarif efektif barang/jasa kena pajak umum), bisa 0% per baris atau per barang (bebas PPN). Periksa ketentuan terbaru dengan konsultan pajak; nomor faktur pajak diisi manual sampai Fase 6.
- **Stok**: buku besar yang hanya bertambah (tidak bisa diubah atau dihapus); stok = jumlah pergerakan. Alat bernomor seri dicatat per unit dengan garansi sejak tanggal kirim (dasar riwayat servis); barang habis pakai per batch dengan kedaluwarsa dan keluar menurut kedaluwarsa terdekat (FEFO). Harga pokok rata-rata bergerak dihitung dari penerimaan. Surat jalan semua-atau-tidak-sama-sekali: gagal di satu baris, tidak ada stok yang bergerak.
- **Faktur** dibuat dari surat jalan terkirim sebanyak yang belum difakturkan; pembayaran tidak boleh melebihi sisa; faktur yang sudah dibayar tidak bisa dibatalkan. Batas kredit pelanggan diperingatkan saat pesanan dibuat. Izin edar alat kesehatan dan kedaluwarsa batch muncul sebagai peringatan di dasbor.
- Nomor dokumen gaya Indonesia: `001/QT/KMS/XII/2026` (QT, SO, SJ, INV, GR, ADJ), urutan per jenis dan tahun.
- Pengingat harian 08.00 WIB (`sales:remind`): penawaran lewat masa berlaku menjadi kedaluwarsa, dan sales diingatkan tindak lanjut pelanggan.

Belum ada: jurnal akuntansi otomatis dari faktur dan pembayaran (Fase 4), e-Faktur/Coretax (Fase 6), transfer stok antar gudang, retur penjualan, dan penagihan bertahap (DP/termin) per pesanan.

## Pembelian dan utang usaha (Fase 3)

Alur: **Pemasok** → **Pesanan Pembelian** (PDF) → **Terima barang** (masuk stok lewat Penerimaan Barang) → **Tagihan Pemasok** → **Pembayaran Pemasok** → **Umur Utang**. Menu: grup Pembelian (Pemasok, Pesanan Pembelian, Aturan Pembelian) dan Utang Usaha (Tagihan Pemasok, Pembayaran Pemasok, Umur Utang). Penerimaan Barang yang sudah ada tetap dipakai: tombol "Terima barang" di pesanan membuat drafnya berisi sisa pesanan, lalu gudang mengisi batch/nomor seri dan memposting.

Aturan yang dijaga kode (angkanya di Pembelian › Aturan Pembelian):

- **Persetujuan pesanan**: di bawah Rp 10.000.000 (termasuk PPN) langsung disetujui saat diajukan; di atasnya menunggu pemegang `pembelian.setujui` selain pembuatnya (pembuat yang berwenang disetujui saat mengajukan). Pesanan hanya berisi barang berstok; jasa dan biaya langsung dicatat sebagai tagihan tanpa pesanan.
- **Penerimaan**: jumlah diterima tidak boleh melebihi sisa pesanan; satu draf penerimaan terbuka per pesanan; pesanan diterima sebagian bisa ditutup bila sisanya batal dikirim. Harga pokok barang memakai harga beli bersih (setelah diskon, tanpa PPN).
- **Pencocokan tiga arah**: tagihan hanya bisa menagih yang sudah diterima dan belum ditagih. Selisih harga terhadap pesanan lebih dari 2% menahan tagihan (status Ditahan, tidak bisa dibayar) sampai pemegang `hutang.setujui` yang BUKAN pemostingnya melepasnya dengan alasan. Nomor faktur pemasok tidak boleh ganda untuk pemasok yang sama.
- **Pembayaran**: diajukan satu orang (`hutang.kelola`), disetujui orang lain (`hutang.setujui`); pembuat tidak menyetujui sendiri. Satu pembayaran bisa melunasi beberapa tagihan; saat disetujui semuanya diperiksa ulang (milik pemasok yang sama, terbuka, tidak melebihi sisa) dan gagal satu berarti gagal semua. Tagihan dalam pengajuan tidak bisa dibatalkan; tagihan yang sudah dibayar tidak bisa dibatalkan.
- Rekening bank pemasok disimpan terenkripsi. Nomor dokumen `PO`, `BILL`, `PAY` mengikuti format yang sama. Pengingat harian 08.05 WIB (`purchasing:remind`): tagihan jatuh tempo dalam 3 hari atau terlewat, dan pesanan yang terlambat tiba.
- Peran bawaan: Gudang & Pembelian memesan dan menerima barang; Keuangan mencatat tagihan dan mengajukan pembayaran; Manajer menyetujui pesanan dan pembayaran. Semua bisa diubah di Sistem › Peran.

Belum ada: retur pembelian dan nota debit/kredit pemasok, uang muka pemasok, pembelian impor atau mata uang asing, PPh 22/23 yang dipotong saat membayar (Fase 6), dan jurnal otomatis (Fase 4). Nilai di atas (batas Rp 10 juta, toleransi 2%) adalah asumsi awal.

## Akuntansi (Fase 4)

Buku besar berganda yang diisi **otomatis** dari dokumen, plus jurnal manual. Menu grup Akuntansi: Jurnal, Buku Besar, Neraca Saldo, Laba Rugi, Neraca, Bagan Akun, Pemeriksaan Buku, Aturan Akuntansi. Laporan bisa diunduh CSV (pemisah titik koma, buka dengan Excel). **Semua laporan** (Buku Besar, Neraca Saldo, Laba Rugi, Neraca, Pemeriksaan Buku, Rekap PPN, Realisasi Anggaran, Umur Piutang/Utang, Rekap Absensi, Rekap Servis per teknisi) diunduh sebagai **Excel** (angka asli, siap dihitung) atau **PDF** berkop lewat `?format=xlsx|pdf` (`App\Support\ReportDownload`, `ReportXlsx`, `ReportPdf`); CSV hanya untuk format mesin (bank, SPT, BPJS, PPh 21).

Jurnal otomatis (satu dokumen satu jurnal, di transaksi yang sama dengan dokumennya):

- **Faktur penjualan**: Dr Piutang usaha; Cr Penjualan (DPP) dan PPN keluaran. Pembayaran pelanggan: Dr Kas/Bank (akun bisa dipilih, bawaan menurut cara bayar); Cr Piutang. Faktur dibatalkan: jurnal dibalik.
- **Surat jalan terkirim**: Dr Harga pokok penjualan; Cr Persediaan (jumlah keluar x harga pokok rata-rata saat itu).
- **Penerimaan barang**: Dr Persediaan; Cr Barang diterima belum ditagih. **Tagihan pemasok** dari pesanan: Dr Barang diterima belum ditagih (nilai pesanan), Dr/Cr Selisih harga pembelian, Dr PPN masukan; Cr Utang usaha. Tagihan langsung (jasa, biaya): Dr akun biaya yang dipilih per baris (bawaan Beban Umum). Pembayaran pemasok disetujui: Dr Utang usaha; Cr Kas/Bank.
- **Penyesuaian stok**: selisih x harga pokok ke Persediaan dan Selisih Persediaan. **Voucher pembayaran bank** yang ditandatangani: tiap item ke akun dengan kode sama dengan nomor akun item (bila ada di bagan akun, selain itu Beban Umum); Cr Bank.

Aturan yang dijaga kode:

- Jurnal harus seimbang, minimal dua baris, satu sisi per baris, akun aktif. Jurnal dan barisnya **tidak bisa diubah atau dihapus**; salah catat dikoreksi dengan jurnal pembalik (jurnal manual dari layar jurnal, jurnal otomatis lewat pembatalan dokumennya).
- **Tutup buku**: Aturan Akuntansi › "Buku ditutup sampai" menolak jurnal bertanggal sampai tanggal itu, termasuk dari dokumen (dokumen bertanggal di periode tertutup tidak bisa diposting; pembatalan memakai tanggal hari ini).
- **Tanggal mulai pencatatan**: dokumen bertanggal sebelumnya tidak dijurnalkan; saldonya dimasukkan sebagai jurnal manual saldo awal. `php artisan accounting:backfill` (atau tombol di Pemeriksaan Buku) menjurnalkan dokumen aktif yang belum berjurnal; aman diulang.
- **Pemeriksaan Buku** membandingkan buku besar dengan buku pembantu: piutang vs faktur, utang vs tagihan, persediaan vs nilai stok; selisih berarti ada yang belum dijurnalkan atau saldo awal belum dimasukkan.
- Bagan akun bawaan (perusahaan dagang alat kesehatan) dipasang sekali bila tabel akun kosong; ganti lewat Bagan Akun ("Tempel daftar" menerima ekspor dari Accurate: `kode; nama; jenis; kas`). Akun yang pernah dipakai jurnal hanya bisa dinonaktifkan.
- Izin: `akuntansi.lihat` (laporan), `akuntansi.jurnal` (jurnal manual), `akuntansi.pengaturan` (bagan akun, akun otomatis, tanggal mulai dan tutup buku). Keuangan: lihat dan jurnal; Manajer: lihat.

Fitur akuntansi tambahan:

- **Retur penjualan (nota kredit)** dan **retur pembelian (nota debit)**: dicatat dari halaman faktur atau tagihan, per baris dengan batas sisa yang bisa diretur, dan bisa dicetak sebagai PDF. Nilainya mengurangi sisa tagihan; kelebihan di atas sisa menjadi saldo kredit pelanggan (akun 2400) atau piutang ke pemasok (akun 1420) yang bisa **dipakai membayar faktur atau mengurangi tagihan berikutnya**, atau **dikembalikan sebagai uang** (kas/bank). Barang kembali ke atau keluar dari stok: biasa per jumlah, bernomor seri per nomor seri (retur penjualan hanya unit yang dikirim lewat fakturnya), berbatch per batch; HPP, persediaan, dan selisih harga pembelian ikut dijurnalkan. Retur bisa **dibatalkan** (jurnal dibalik, kredit dicabut, stok dikembalikan) selama saldo kreditnya belum dipakai dan stoknya masih ada.
- **Rekonsiliasi bank**: tandai baris jurnal akun bank yang sudah muncul di rekening koran sampai selisih dengan saldo rekening koran nol, lalu selesaikan. Mutasi bisa diimpor dari CSV (Tanggal, Keterangan, Jumlah atau Debit/Kredit) dan dicocokkan otomatis menurut nilai dan tanggal (selisih paling lama 7 hari).
- **Anggaran** tahunan per akun pendapatan, harga pokok, dan beban (angka per bulan) dengan laporan **Realisasi Anggaran** terhadap buku besar. Dimensi departemen belum ada karena jurnal belum membawa departemen.
- **Aset tetap**: penyusutan garis lurus bulanan yang dijurnalkan sekaligus, pelepasan aset, dan jurnal perolehan otomatis bila akun pembayaran dipilih. **Rekap PPN** per masa pajak dibandingkan dengan akun PPN di buku besar.
- **Mata uang asing**: Mata Uang & Kurs (izin `kurs.kelola`, Keuangan) menyimpan kurs harian terhadap rupiah (USD, EUR, SGD, JPY, CNY, GBP, AUD sudah tersedia; tambah lainnya sendiri). Penawaran, pesanan, faktur, pesanan pembelian, tagihan pemasok, retur, dan pembayaran bisa dalam valuta asing: angka dokumen dalam mata uangnya, kurs disimpan di dokumen (isian atau kurs terbaru pada tanggal dokumen), jurnal dan laporan tetap rupiah. Pelunasan pada kurs berbeda menghasilkan **laba/rugi selisih kurs terealisasi** (akun 4910/6910); **Revaluasi Kurs** akhir periode menilai ulang piutang dan utang valuta asing yang masih terbuka (akun 4920/6920) dengan jurnal balik otomatis keesokan harinya. Batasannya: akun kas/bank dalam rupiah, satu pembayaran pemasok hanya untuk tagihan satu mata uang, batas persetujuan dan batas kredit dihitung dalam rupiah, dan mata uang dasar tetap rupiah.

Belum ada, dan perlu dibicarakan dengan akuntan: penutupan tahun (laba tahun lalu tampil sebagai "laba berjalan" di neraca sampai ditutup manual), pencatatan PPh, dan jurnal per proyek atau departemen. Laporan belum dibandingkan dengan Accurate: jalankan paralel beberapa bulan dan cocokkan neraca saldo tiap akhir bulan sebelum meninggalkan Accurate.

## Aplikasi mobile (PWA)

Tampilan ponsel untuk karyawan dan teknisi di **`/admin/m`** (di `dashboard.kmsidn.com/m`): navigasi bawah, tombol besar, dan bisa dipasang di layar utama (manifest `admin/manifest.webmanifest`, `public/sw.js`). Dibuka dari menu pengguna › **Aplikasi mobile**, atau dipasang lewat layar **Saya**. Layar: **Beranda** (absen hari ini, jalan pintas, servis berjalan), **Absen** (GPS, selfie, jarak ke kantor), **Servis** (daftar, laporan, foto, tanda tangan pelanggan), **Pengajuan** (cuti, lembur, koreksi, klaim biaya, dinas), **Slip gaji**, **Saya**, dan **Notifikasi**; untuk atasan **Persetujuan** (kotak masuk cuti, lembur, koreksi, klaim biaya, dinas, penawaran, pembelian, pembayaran dengan setujui/tolak), untuk sales **Prospek** (funnel, daftar dan tambah prospek, ubah tahap, telepon/WhatsApp, catat kunjungan), dan untuk staf gudang **Gudang** (cek stok, penerimaan barang, pengiriman). Menu mengikuti pekerjaan, bukan sekadar izin: Direktur tidak mendapat Servis dan Gudang (`Shell::menus`).

- Tidak ada aturan bisnis baru: layar mobile memakai model dan logika domain yang sama (`Clock`, `LeaveRequest`, `ServiceReport`, `PayslipController::data`, dst.), jadi hasilnya sama dengan layar desktop. Kodenya di `app/Domain/Mobile` (satu berkas rute per area di `routes/`), layarnya di `resources/js/pages/admin/m`, komponennya di `resources/js/admin/mobile` (tanpa Mantine), gayanya di `resources/css/mobile.css`.
- Tab menurut hak pengguna (paling banyak lima): Beranda, **Absen** (karyawan wajib absen), dan Saya selalu ada bila berhak; sisanya menurut prioritas **Servis**, **Persetujuan** (pemegang izin setujui), **Gudang** (izin stok/pengiriman), lalu **Pengajuan**. Yang tidak muat tetap terjangkau dari jalan pintas Beranda. Akun tanpa data karyawan hanya melihat Beranda dan Saya.
- Aplikasi butuh internet (absen, laporan, gaji tidak disimpan di cache); tanpa sinyal muncul halaman luring.
- Rancangan visual (PNG) dan sumbernya ada di `docs/design/mobile`.

## Pusat Bantuan (panduan pengguna)

Menu **Sistem › Pusat Bantuan** (back office), tombol **?** di header (artikel untuk halaman yang sedang dibuka), dan **Panduan** di aplikasi HP (tab Saya atau ikon **?** di Beranda) dengan **Cek HP saya**. Isinya satu sumber di tabel `help_articles`, disaring menurut izin pengguna.

- Artikel ditulis dan diubah di **Pusat Bantuan › Kelola artikel** (izin `bantuan.kelola`: Admin Sistem, SDM, Direktur), tanpa deploy. `database/data/help_articles.php` hanya isi **awal**, dibaca sekali oleh migrasi.
- Tombol **Tanya admin** membuka WhatsApp dengan pesan terisi. Nomornya diisi di layar Kelola artikel; bila kosong dipakai nomor WhatsApp perusahaan di Pengaturan Situs.
- Setiap artikel punya "Apakah ini membantu?"; hitungannya tampil di daftar Kelola supaya artikel yang buruk ketahuan.

## Deploy ke VPS

**Cara cepat (disarankan):** `scripts/deploy.sh` menjalankan semua langkah di bawah (cadangan database, mode pemeliharaan, kode, dependensi, build, migrasi, cache, layanan) dan **membiarkan situs dalam mode pemeliharaan bila ada langkah gagal** supaya kode setengah jadi tidak melayani pengunjung. Jalankan di server dan di latar belakang agar tahan koneksi SSH putus:

```bash
ssh root@<vps> 'cd /var/www/kms-website && git pull --ff-only && nohup bash scripts/deploy.sh >/var/log/kms-deploy.log 2>&1 &'
ssh root@<vps> 'tail -f /var/log/kms-deploy.log'   # berhenti dengan "SELESAI" atau "GAGAL"
```

Langkah manual (yang diotomatiskan skrip di atas):

Butuh PHP ≥ 8.3 (ext: gd, intl, pdo_mysql, zip, exif), MySQL 8, Node ≥ 22, Nginx.

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build:ssr
php artisan migrate --force --seed      # seed sekali di awal: admin + konten dasar
php artisan access:sync                 # setiap deploy: izin baru dari katalog
php artisan storage:link
php artisan optimize
```

`.env` produksi: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://kmsidn.com`, `MAIL_*` (SMTP untuk notifikasi pesan masuk), opsional `INQUIRY_NOTIFY_EMAIL` dan `TURNSTILE_SITE_KEY`/`TURNSTILE_SECRET_KEY` (anti-spam Cloudflare).

Panel admin di subdomain: isi `ADMIN_DOMAIN=dashboard.kmsidn.com` di `.env` (lalu `php artisan optimize`) untuk memindahkan panel ke akar subdomain itu; situs publik otomatis tidak terbuka di sana. Kosongkan untuk tetap di `/admin`. Butuh: record DNS `A` untuk subdomain, blok Nginx sendiri (akar web dan PHP sama dengan situs utama; `noindex`; `/storage/` dengan fallback PHP; sertifikat lewat `certbot --nginx -d dashboard.kmsidn.com`), dan pengalihan di blok situs utama supaya alamat lama tetap hidup:

```nginx
location ~ ^/admin(/.*)?$ { return 301 https://dashboard.kmsidn.com$1$is_args$args; }
```

Proses yang harus selalu jalan (supervisor/systemd):

```ini
[program:kms-ssr]
command=php /var/www/kms/artisan inertia:start-ssr
autorestart=true
user=www-data
```

Antrean kerja: email (penugasan servis, pesan masuk) dan notifikasi lonceng dikirim lewat antrean `database`, jadi worker harus selalu jalan; tanpanya semuanya menumpuk di tabel `jobs`. Setelah setiap deploy jalankan `php artisan queue:restart` supaya worker memuat kode baru. Pekerjaan yang gagal tersimpan di `failed_jobs` (`php artisan queue:failed`, ulangi dengan `queue:retry all`).

```ini
[program:kms-queue]
command=php /var/www/kms/artisan queue:work --sleep=3 --tries=3 --backoff=30 --max-time=3600
autorestart=true
user=www-data
stopwaitsecs=3600
```

Nginx: foto laporan servis ada di disk privat dan dilayani Laravel lewat URL bertanda tangan di `/storage/...`, jadi `/storage/` tidak boleh dijawab 404 oleh Nginx. Berkas publik (gambar situs) tetap dilayani statis; yang tidak ditemukan diteruskan ke PHP:

```nginx
location ~* ^/(build|images)/ { expires 30d; add_header Cache-Control "public"; try_files $uri =404; }
location ^~ /storage/ { expires 30d; add_header Cache-Control "public"; try_files $uri /index.php?$query_string; }
```

Aktifkan juga kompresi di `nginx.conf` (`gzip_types text/css application/javascript application/json image/svg+xml ...`); tanpa itu JS/CSS admin (±1,3 MB) terkirim tanpa kompresi.

Cetak PDF butuh Chrome/Chromium dan `pdfunite` (`poppler-utils`): `apt install poppler-utils fonts-liberation` dan paket Google Chrome. Chrome dijalankan dengan `HOME` sendiri karena di PHP-FPM `HOME` tidak bisa ditulis.

Setiap deploy: jalankan ulang `npm run build:ssr` lalu `php artisan inertia:stop-ssr` (supervisor menyalakannya lagi dengan bundle baru).

URL lama Hostinger (`/about`, `/services`, `/contact`) sudah di-redirect 301. Setelah domain pindah, kirim `https://kmsidn.com/sitemap.xml` ke Google Search Console.
