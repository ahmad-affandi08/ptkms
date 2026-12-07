# Perjalanan Dinas

Menggantikan formulir Excel `001/HR/Form/2025` (Form Pengajuan Perjalanan Dinas). Kode di `app/Domain/Hr` (model `BusinessTrip`, `BusinessTripDay`, controller `BusinessTripController`, `TripSettingsController`, `Support/TripSettings`), halaman di `resources/js/pages/admin/hr/business-trips/`, PDF di `resources/views/pdf/business-trip.blade.php`, uji di `tests/Feature/BusinessTripTest.php`.

## Alur

1. Karyawan aktif mengisi **Ajukan Perjalanan Dinas** (menu SDM). Baris per hari dibuat otomatis dari tanggal berangkat dan pulang. Boleh disimpan sebagai **draf**.
2. **Ajukan ke atasan**: nomor `001/PD/KMS/<bulan romawi>/<tahun>` dibuat dan atasan pertama mendapat notifikasi lonceng.
3. Atasan 1 menyetujui. Bila atasan 2 dipilih, giliran atasan 2; bila tidak, langsung **Disetujui**. Menolak wajib beralasan; pemohon memperbaiki lalu mengajukan lagi.
4. Setelah disetujui, Keuangan (izin `perjalanan.cairkan`) menekan **Buat voucher uang muka**: terbentuk voucher pembayaran (draf) ke akun 6300 Beban Perjalanan dan Transportasi, lalu diproses lewat alur voucher biasa (pembuat, pemeriksa, penandatangan). Jurnal terbentuk saat voucher ditandatangani.
5. **Cetak PDF** kapan saja (susunan sama dengan formulir lama, hitam putih, kop sesuai templat Pengaturan Situs).

## Aturan

- **Uang muka dihitung di server**: jumlah biaya semua hari + hotel (malam × tarif) + uang makan (hari × tarif). Angka total dari peramban diabaikan.
- Jenis perjalanan **Instalasi / training** mewajibkan Nomor SO (pilih dari pesanan penjualan atau ketik untuk SO di luar sistem).
- Tarif hotel di atas batas wajar wajib disertai alasan (tidak otomatis ditolak). Biaya lain-lain wajib diberi nama (mis. materai).
- Pengajuan susulan diterima paling lama sekian hari setelah berangkat; lama perjalanan dibatasi. Keduanya di **Pengaturan SDM › Aturan Perjalanan Dinas**, bersama tarif uang makan bawaan, batas hotel, dan atasan akhir bawaan. Pemohon tetap bisa mengubah tarif pada pengajuannya sendiri.
- Atasan bawaan: atasan langsung pemohon (bila punya izin menyetujui) dan atasan akhir dari pengaturan. Pemohon bisa mengganti keduanya; hanya akun dengan izin `perjalanan.setujui` yang bisa dipilih, dan bukan dirinya sendiri.
- Nomor rekening terenkripsi di database dan tidak masuk log audit; di layar dan PDF hanya tampil untuk pemohon, Keuangan, dan pemegang `perjalanan.lihat-semua`.

## Izin

| Izin                     | Isi                                                                      | Peran bawaan            |
| ------------------------ | ------------------------------------------------------------------------ | ----------------------- |
| (tanpa izin)             | Mengajukan dan melihat pengajuan sendiri                                 | Semua karyawan aktif    |
| `perjalanan.setujui`     | Menjadi atasan penyetuju                                                 | Manajer, Direktur       |
| `perjalanan.lihat-semua` | Melihat dan mencetak semua pengajuan, membatalkan sebelum uang muka cair | SDM, Keuangan, Direktur |
| `perjalanan.cairkan`     | Membuat voucher uang muka                                                | Keuangan, Direktur      |
| `sdm.pengaturan`         | Mengubah aturan perjalanan dinas                                         | SDM, Direktur           |

## Belum ada

- Pertanggungjawaban (settlement) setelah pulang: selisih uang muka dan biaya sebenarnya, lampiran struk.
- Tarif uang makan atau hotel yang berbeda per jabatan atau per kota.
