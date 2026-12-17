# Alat tangkapan layar manual

Lingkungan demo terpisah untuk mengambil tangkapan layar manual. Semua data fiktif, memakai database MySQL `manual`
(bukan database kerja). Semua perintah dijalankan dari folder proyek `ptkms`.

## 1. Menyalakan

MySQL demo sudah berjalan di `127.0.0.1:3308` (user `root`, sandi kosong) dan milik proses lain; jangan dimatikan.

Server aplikasi (latar belakang, port 8010). Folder penyimpanan dialihkan supaya `storage/` proyek tidak terkena:

```
S=/tmp/claude-1000/s/430550739262/scratchpad/manual-storage
mkdir -p $S/framework/{cache/data,sessions,views} $S/logs $S/app/{private,public}
LARAVEL_STORAGE_PATH=$S MAIL_MAILER=log PHP_CLI_SERVER_WORKERS=4 \
DB_HOST=127.0.0.1 DB_PORT=3308 DB_DATABASE=manual DB_USERNAME=root DB_PASSWORD= \
APP_URL=http://127.0.0.1:8010 APP_ENV=local \
  php artisan serve --host=127.0.0.1 --port=8010 &
```

Mematikan: `pkill -f "artisan serve --host=127.0.0.1 --port=8010"` (atau `kill <pid>` dari proses yang Anda mulai).
Aset frontend: `public/build` sudah dibangun ulang; bila kode `resources/js` berubah, jalankan `npx vp build`.

## 2. Mengisi ulang data

```
DB_HOST=127.0.0.1 DB_PORT=3308 DB_DATABASE=manual DB_USERNAME=root DB_PASSWORD= php docs/manual/tools/seed-demo.php
```

Skrip menolak jalan bila `DB_DATABASE` bukan `manual`. Lama sekitar 2 menit. Tabel dikosongkan lalu diisi ulang lewat model
domain (nomor dokumen, jurnal, stok, dan pajak terbentuk seperti pemakaian asli, dengan tanggal mundur 1 September sampai
16 Desember 2026; hari ini 17 Desember 2026). `--fresh` menjatuhkan semua tabel dan migrasi ulang (lambat, +3 menit).
Isi data ada di `seed/01..09-*.php`. Hasil ID rekaman ditulis ke `ids.json` dan dicetak di akhir.
Server tidak perlu dimatikan saat isi ulang, tetapi sesi login lama sebaiknya diabaikan.

## 3. Mengambil tangkapan layar

```
OUT=<folder keluaran> PORT=9333 BASE=http://127.0.0.1:8010 node docs/manual/tools/shot.mjs <berkas.json> [nama ...]
```

Tanpa nama, semua entri diproses; dengan nama, hanya yang disebut. Hasil `<OUT>/<nama>.jpg`. Format berkas:

```json
{"shots":[
  {"name":"penawaran-daftar","user":"sales.demo","url":"/admin/quotations",
   "marks":[{"text":"Buat penawaran","n":1}]},
  {"name":"faktur-bayar","user":"keuangan.demo","url":"/admin/invoices/7",
   "steps":["[...document.querySelectorAll('button')].find(b=>/Catat pembayaran/.test(b.innerText))?.click()"],
   "stepWait":800,"marks":[{"selector":"[role=dialog] input","n":1}]},
  {"name":"beranda-hp","user":"karyawan.demo","url":"/admin/m","mobile":true}
]}
```

Kolom: `name`, `user` (awalan akun tanpa `@contoh.test`; `anon` = tanpa login), `url` (path atau URL penuh), `mobile`
(390x844, skala 2, UA ponsel, sentuh, lokasi GPS di Kantor Pusat), `height`, `wait` (ms setelah muat, bawaan 1200),
`steps` (JS dijalankan berurutan), `stepWait` (ms di antara langkah, bawaan 700), `hide` (selector CSS yang disembunyikan),
`fullPage` (seluruh tinggi halaman), `marks`.

`marks`: penanda lingkaran merah bernomor di pojok kiri atas sasaran, plus bingkai merah. Sasaran lewat `text` (elemen
terdalam yang teksnya memuat kata itu, tidak peka huruf besar/kecil; juga mencocokkan placeholder dan aria-label) atau
`selector`. Pencarian `text` hanya di dalam `<main>` (menu samping tidak ikut) kecuali `"scope":"body"`. `corner:"tr"` memindah lencana ke pojok kanan atas. `nth` memilih kecocokan ke-n (mulai 0), `up:N` naik N induk, `closest:"button,a"` naik ke tombol/tautan terdekat. Pakai teks yang spesifik: kata umum seperti
"Retur" bisa cocok ke paragraf penjelasan lebih dulu. Cetak `! TIDAK KETEMU <nama>: <penanda>` bila sasaran tidak ada
(kode keluar 1). Desktop 1360 lebar, skala 1,5, tinggi bawaan 850. Satu konteks browser per pengguna, jadi login sekali.

## 4. Akun

Sandi semua akun: `demo-12345`. Email `<awalan>@contoh.test`.

| Akun | Nama | Peran |
|---|---|---|
| admin.demo | Administrator Demo | Direktur (tanpa data karyawan, jadi menu ponsel/absen 403) |
| direktur.demo | Bambang Hartono | Direktur |
| manajer.demo | Ratna Kusumawati | Manajer |
| sales.demo | Dimas Prasetyo | Sales |
| teknisi.demo | Agus Setiawan | Teknisi |
| teknisi2.demo | Fajar Nugroho | Teknisi |
| gudang.demo | Wulan Maharani | Gudang |
| keuangan.demo | Hendra Gunawan | Keuangan |
| sdm.demo | Lestari Wulandari | SDM |
| karyawan.demo | Rizky Ramadhan | Karyawan |

Rantai atasan: karyawan, sales, teknisi, teknisi2, gudang kepada manajer, lalu direktur. Keuangan dan SDM langsung ke direktur.
Karyawan tanpa akun: Eko Prasetya (gudang, shift), Putri Anggraini (PKWT), Nadia Safitri (baru masuk 1 Des, dari rekrutmen).

## 5. ID rekaman untuk URL

URL berbentuk datar, misalnya `/admin/quotations/9`. Daftar lengkap di `ids.json`. Yang paling sering:

| Hal | URL |
|---|---|
| Penawaran: 1 diterima (jadi pesanan), 2 diskon manajer, 7 terkirim, 8 disetujui, 9 menunggu persetujuan, 10 draf, 11 dibatalkan, 12 diterima tanpa pesanan, 6 kedaluwarsa, 4 ditolak pelanggan | `/admin/quotations/{id}` |
| Pesanan: 1 sampai 4 dari penawaran, 3 terkirim sebagian, 5, 6, dan 7 pesanan langsung tanpa penawaran (7 khusus jasa), 8 dikonfirmasi menunggu kirim, 9 batal | `/admin/sales-orders/{id}` |
| Surat jalan: 8 draf | `/admin/delivery-orders/{id}` |
| Faktur: 1 lunas, 2 sebagian dan jatuh tempo, 3 dibatalkan 5 Nov (bertanggal Okt, jadi baris Pembatalan di Rekap PPN November), 4 terbit ulang lunas, 5 belum dibayar, 6 jatuh tempo belum dibayar, **7 PPN tanpa nomor faktur pajak** (tombol "Ambil nomor faktur pajak"), 8 tanpa PPN | `/admin/invoices/{id}` |
| Retur penjualan 1 (baris Retur Rekap PPN November) | `/admin/sales-returns/1` |
| Seri faktur pajak (Aturan Penjualan): awalan `010.000-26.`, 101 sampai 200; terpakai 101 sampai 106, berikutnya 107 | pengaturan penjualan |
| Voucher: 1 klaim selesai, 2 dinas selesai, 3 pinjaman selesai, 4 mandiri selesai, 5 disetujui (menunggu tanda tangan), 6 diajukan, 7 ditolak, 8 draf | `/admin/finance-vouchers/{id}` |
| Tagihan pemasok: 3 ditahan, 4 jatuh tempo, 6 dan 7 listrik tanpa PO, 8 kalibrasi dengan PPN, 9 dibatalkan | `/admin/supplier-bills/{id}` |
| PO: 5 disetujui belum diterima, 6 draf, 7 menunggu persetujuan, 8 batal | `/admin/purchase-orders/{id}` |
| Retur pembelian 1; pembayaran pemasok 5 batal, 6 menunggu | `/admin/purchase-returns/1`, `/admin/supplier-payments/{id}` |
| Rekap PPN | `/admin/vat?month=2026-11` (Retur dan Pembatalan), `2026-10`, `2026-12` |
| Laporan | `/admin/budget-report`, `/admin/balance-sheet`, `/admin/income-statement`, `/admin/receivables-aging`, `/admin/service-reports/recap` |
| Rekonsiliasi bank: 1 selesai (Okt), 2 draf (Nov, selisih Rp 15.000 biaya admin) | `/admin/bank-reconciliations/{id}` |
| Aset 1 sampai 3, 4 dilepas 10 Des; anggaran 1 | `/admin/fixed-assets/{id}`, `/admin/budgets/1` |
| Lowongan: 1 Teknisi Elektromedis (punya Atasan langsung), 2 Sales (tanpa atasan), 3 Admin Gudang (ditutup, Nadia diterima) | `/admin/recruitment/{id}/candidates` |
| Cuti: 1 disetujui, 4 ditolak, 5 dibatalkan, 6 menunggu atasan, 7 menunggu SDM, 8 menunggu Direktur | `/admin/leave-requests/{id}` |
| Dinas: 1 pertanggungjawaban terkirim (teknisi), 2 draf, 3 menunggu atasan, 4 menunggu persetujuan akhir, 5 ditolak, 6 disetujui, 7 dibatalkan (2, 3, 5: sales; 4, 6: teknisi2; 7: gudang) | `/admin/business-trips/{id}`, ponsel `/admin/m/dinas/{id}` (hanya pemiliknya) |
| Gaji: 1 Okt dibayar, 2 Nov dibayar, 3 Des dihitung | `/admin/payroll-runs/{id}` |
| Siklus penilaian: 1 selesai, 2 berjalan | `/admin/performance-cycles/{id}` |
| Servis: 1 baru belum ditugaskan, 2 dan 3 selesai bertanda tangan, 4 dan 5 dikerjakan | `/admin/service-reports/{id}`, ponsel `/admin/m/servis/{id}` |
| Pesan situs: 1 dan 7 sudah jadi peluang, 2 dan 3 sudah jadi laporan servis, 4 sampai 9 lainnya (6 selesai) | `/admin/inquiries/{id}` |
| Pelanggan 1 RS Harapan Sentosa, 2 RSU Mitra Bahagia, 3 Klinik Pratama Sehat Sejahtera, 4 RS Ibu dan Anak Kasih Bunda, 5 Puskesmas Kecamatan Sukamaju, 6 Lab Klinik Prima Medika, 7 RSUD Kabupaten Tirta Wangi, 8 RS Bhakti Nusantara, 9 Klinik Utama Cahaya Insani | `/admin/customers/{id}` |

Hari ini (17 Des 2026) karyawan.demo sudah absen masuk 07:47 dan belum absen pulang, jadi `/admin/m` menampilkan "Absen pulang".
Jam di layar mengikuti jam asli komputer.

## 6. Catatan

- Admin demo tidak punya data karyawan, sehingga halaman pribadi (absen, ajuan, slip, jadwal, ponsel) menjawab 403 untuknya
  dan untuk direktur.demo (`/admin/m/absen`: karyawan dikecualikan absensi). Pakai akun lain untuk halaman itu.
- Periode gaji Desember dihitung (belum disetujui). Slip Nadia memuat peringatan NIK/NPWP kosong.
- Direktur Desember menampilkan PPh 21 negatif (koreksi akhir tahun dari saldo awal Jan sampai Sep yang meniru Oktober).

## 5. Spesifikasi yang dipakai

`tools/specs/*.json` berisi tangkapan layar yang dipotret ulang untuk edisi Desember 2026 (penjualan, stok, pembelian,
akuntansi, gaji, rekrutmen, dan layar HP pengajuan/dinas/persetujuan). Jalankan dengan perintah di bagian 3 dan
`OUT=docs/manual/shots`, lalu `node docs/manual/build.mjs`. Gambar lain di `shots/` dipotret sebelum alat ini dibuat ulang
dan spesifikasinya tidak tersimpan; potret ulang dengan format yang sama bila tampilannya berubah.
