# Daftar uji pasca-deploy (refactor admin)

Login di https://dashboard.kmsidn.com dengan akun Direktur. Cadangan sebelum deploy ada di `/root/backups/*pre-refactor*`.
Catat tiap yang gagal: halaman, tombol yang diklik, dan pesan yang muncul. Pakai data uji, lalu hapus atau batalkan.

## A. Wajib dulu (±15 menit)

- [ ] Login, keluar, login lagi. Coba kata sandi salah: harus ditolak dan tercatat di Log audit.
- [ ] Dasbor terbuka, kartu angka tampil, menu samping lengkap sesuai peran.
- [ ] Profil: ganti kata sandi (isi kata sandi lama), lalu login dengan yang baru.
- [ ] Sistem › Pengguna: buka daftar, cari nama, urutkan, pindah halaman.
- [ ] Sistem › Peran: buka satu peran, hak akses tampil benar. Jangan ubah.
- [ ] Sistem › Log audit: ada entri lama (sebelum deploy) dan entri baru dari login tadi.
- [ ] Menu "Servis › Laporan Servis": daftar lama muncul, buka satu laporan, **foto lama tampil**.
- [ ] Buka PDF satu laporan servis: terunduh, isi dan foto benar.

## B. Konten situs (Konten)

- [ ] Ubah satu teks produk atau artikel di tab ID dan EN (editor teks kaya: tebal, daftar, tautan). Simpan, cek di kmsidn.com.
- [ ] Unggah satu gambar baru ke Galeri atau Produk. Tampil di situs. (Catatan: SVG sekarang ditolak.)
- [ ] Urutan: geser naik/turun satu item, cek urutan di situs.
- [ ] Pesan Masuk: kirim pesan lewat form kmsidn.com, muncul di dashboard dan email notifikasi masuk. Coba "Jadikan prospek".
- [ ] Mitra Rumah Sakit: peta tampil, kantor tambahan tampil.

## C. Penjualan dan stok

- [ ] Pelanggan: tambah, cari nama kembar dengan beda penulisan ("RS. Abdi" vs "rs abdi"): harus ditolak.
- [ ] Penawaran: buat dengan 2 baris, simpan, buka PDF.
- [ ] Penawaran diterima → Pesanan → Surat Jalan (stok berkurang) → Faktur → catat pembayaran. Cek Umur Piutang.
- [ ] Barang & Stok: angka stok sesuai sebelum deploy. Penyesuaian Stok satu barang, lihat Pergerakan Stok.
- [ ] Login sebagai Sales (atau cek peran Sales): hanya melihat pelanggan miliknya; membuka data orang lain memberi 404.

## D. Pembelian dan utang

- [ ] Pemasok: tambah. PO di bawah Rp10 juta: tidak butuh persetujuan; di atasnya: butuh.
- [ ] Setujui PO oleh orang lain (pembuat tidak boleh menyetujui sendiri).
- [ ] Penerimaan Barang terhadap PO: stok bertambah.
- [ ] Tagihan Pemasok dengan harga >2% beda dari PO: tertahan. Harga sama: lolos.
- [ ] Pembayaran Pemasok: pembuat tidak bisa menyetujui sendiri. Cek Umur Utang.

## E. Akuntansi

- [ ] Akun, Jurnal: daftar tampil. Faktur dan pembayaran dari bagian C otomatis membuat jurnal (cek jumlah jurnal tidak lagi 0).
- [ ] Neraca Saldo: total debit = total kredit. Laba Rugi dan Neraca terbuka.
- [ ] Rekonsiliasi: tidak menunjukkan selisih.
- [ ] Jurnal manual yang sudah diposting tidak bisa diubah; hanya bisa dibalik.
- [ ] Voucher Keuangan: buat → periksa → tanda tangan (orang berbeda), jurnal terbentuk.

## F. SDM dan absensi (di HP)

- [ ] Karyawan: daftar, buka satu, data sensitif (NIK, NPWP) hanya terlihat dengan izin.
- [ ] Absen Saya (akun yang terhubung ke karyawan): izinkan lokasi dan kamera, absen masuk dengan selfie, lalu pulang.
- [ ] Riwayat Absensi dan Rekap Absensi (unduh CSV) cocok dengan data sebelum deploy.
- [ ] Cuti: ajukan, atasan setujui, SDM setujui. Saldo Cuti berkurang.
- [ ] Lembur: ajukan satu, cek batas 4 jam/hari.
- [ ] Koreksi Absen: ajukan dan proses.

## G. Lonceng, antrean, dan lain-lain

- [ ] Lonceng notifikasi: muncul setelah ada penugasan servis atau persetujuan. Klik membawa ke halaman yang benar.
- [ ] Email penugasan servis terkirim (cek `queue.log` bila tidak).
- [ ] Layar HP (lebar 375): menu samping, tabel, dan form tidak terpotong.
- [ ] Tidak ada halaman putih atau "Server Error" di mana pun.

## Jika ada yang rusak

Kirim ke Claude: alamat halaman, langkahnya, pesan galat. Log server: `/var/www/kms-website/storage/logs/laravel-YYYY-MM-DD.log` (berkas tidak ada = belum ada galat).
Pemulihan darurat: cadangan database di `/root/backups/kms_website-pre-refactor-20261204-060118.sql.gz` dan kode sebelumnya di commit `4a65f81`.
