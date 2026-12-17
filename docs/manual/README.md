# Buku Panduan Pengguna: cara menyusun

Sumber buku panduan PDF. Hasil akhir: `Panduan-Pengguna-KMS.pdf`.

```
docs/manual/
  chapters/NN-nama.html   satu berkas per bab (urutan menurut nama berkas)
  shots/*.jpg             tangkapan layar
  manual.css              gaya (jangan diubah tanpa alasan kuat)
  build.mjs               perakit: node build.mjs [--only 03,04]   (--only = pratinjau bab tertentu → preview-<bab>.pdf)
```

## Aturan isi (penting)

- Bahasa Indonesia, nada ramah dan lugas, untuk staf non-teknis. Panggil pembaca "Anda". Kalimat pendek, tanpa jargon pemrograman.
- **Setiap nama menu, tombol, kolom, dan status harus persis seperti di layar** (lihat tangkapan layar dan kode di `resources/js/pages/admin/...`). Tulis dengan `<span class="ui">Nama Tombol</span>`.
- **Jangan mengarang fitur atau aturan.** Bila ragu, baca controller/model/request-nya (`app/Domain/<Domain>/...`) dan tes (`tests/Feature`). Aturan bisnis penting (siapa boleh menyetujui, status apa yang terkunci, kapan jurnal terbentuk, batas angka) ditulis di kotak `callout rule`.
- Setiap bab berisi: pengantar singkat (untuk apa, siapa yang memakai, hak akses yang dibutuhkan), lalu per tugas: **langkah bernomor** + **tangkapan layar** + penjelasan kolom/tombol penting + kotak tips/peringatan. Tutup bab dengan "Pertanyaan yang sering muncul" bila ada (2–5 butir).
- Pakai ulang langkah dari Pusat Bantuan `database/data/help_articles.php` (sudah diverifikasi terhadap layar), tapi tulis ulang dengan lebih lengkap dan sertakan gambar.
- Sebut peran yang berhak (lihat `app/Support/Access.php`), contoh "Dapat dikerjakan oleh: Sales, Manajer, Direktur".
- Jangan memasukkan data nyata. Semua data demo fiktif.

## Kerangka berkas bab

```html
<section class="bab" data-no="3">
  <div class="bab-head">
    <span class="no">Bab 3</span>
    <h1>Penjualan</h1>
    <p class="lead">Satu kalimat: apa yang bisa dikerjakan di bab ini.</p>
    <div class="in"><span>Pelanggan</span><span>Penawaran</span>…</div>
  </div>

  <h2>Pelanggan</h2>
  <p>…</p>
  <h3>Menambah pelanggan</h3>
  <ol class="steps"><li>Buka menu <span class="ui">Penjualan › Pelanggan</span>.</li>…</ol>

  <figure class="fig"><img src="../shots/pelanggan.jpg"><figcaption>Daftar pelanggan. Nomor merah dijelaskan di bawah.</figcaption></figure>
  <ol class="marks"><li>Kolom pencarian…</li><li>Tombol <span class="ui">Tambah pelanggan</span>…</li></ol>

  <div class="callout tip"><b>Tips</b>Teks.</div>
  <div class="callout warn"><b>Perhatian</b>Teks.</div>
  <div class="callout rule"><b>Aturan</b>Teks.</div>
  <div class="callout"><b>Catatan</b>Teks.</div>
</section>
```

- Bab = `data-no="3"`. Lampiran = `<section class="bab lampiran" data-kind="lampiran" data-no="A">`. Judul `<h2>` otomatis diberi nomor (3.1, 3.2…) dan masuk daftar isi: pakai `<h2>` hanya untuk subbab utama; pakai `<h3>` untuk bagian di dalamnya.
- Gambar desktop: `<figure class="fig"><img src="../shots/NAMA.jpg"><figcaption>…</figcaption></figure>` (nomor "Gambar 3.1" otomatis). Gambar sempit: `class="fig half"` atau `narrow`.
- Gambar HP (layar tegak, berdampingan): `<div class="phones cap-num"><figure><img src="../shots/m-xxx.jpg"><figcaption>Judul pendek</figcaption></figure>…</div>` (2–3 per baris).
- Tabel: `<table class="tbl"><tr><th>…</th></tr>…</table>`. Alur: `<div class="flow"><div>Penawaran<small>draf</small></div><div>Pesanan</div>…</div>` (3–5 kotak).
- Jangan menaruh `<h1>` selain judul bab. Jangan menulis CSS sendiri; bila perlu gaya khusus pakai atribut `style` sangat pendek.
- Satu bab sebaiknya 6–14 halaman. Jangan menaruh gambar yang tidak dijelaskan.

## Tangkapan layar

Sudah ada ±160 tangkapan di `shots/` (desktop 1360 px @1.5x; HP 390 px @2x), diambil dari data demo. Daftar: `ls docs/manual/shots`. Lihat dengan Read (itu gambar). Beberapa halaman mungkin 404 atau menampilkan layar kosong karena akun/ID tidak cocok (mis. `absen-saya`, `retur-jual-baru`): ambil ulang.

**Mengambil/mengulang tangkapan dengan nomor merah** (dianjurkan untuk gambar utama; beri nama baru agar tidak menimpa milik bab lain, mis. `pelanggan-bertanda.jpg`):

1. Tulis berkas JSON, misalnya `/tmp/claude-1000/s/430550739262/scratchpad/<nama-anda>.json`:
```json
{"shots":[
 {"name":"pelanggan-bertanda","user":"sales.demo@contoh.test","url":"/admin/customers",
  "marks":[{"text":"Cari","n":1},{"text":"Tambah pelanggan","n":2},{"selector":"table th:nth-child(2)","n":3}]}
]}
```
Kolom: `name`, `user` (email login, atau `anon` tanpa login), `url` (path), `mobile:true` untuk tampilan HP (390×844), `height` (tinggi layar desktop, bawaan 850; naikkan agar halaman panjang masuk semua), `wait` (ms), `steps` (daftar JavaScript yang dijalankan setelah halaman dimuat, mis. klik tombol untuk membuka dialog/tab: `"[...document.querySelectorAll('button')].find(b=>b.innerText.includes('Tambah')).click()"`), `stepWait` (ms antar langkah), `hide` (selektor CSS yang disembunyikan), `marks` (penanda: `text` = teks elemen (bagian teks cukup) atau `selector` CSS, `n` = nomor, `nth` = urutan bila ada beberapa yang cocok).
2. Jalankan: `OUT=/home/ahmadaffandi/Projects/Pribadi/PROJECT/ptkms/docs/manual/shots PORT=<port unik 9340-9399> node /tmp/claude-1000/s/430550739262/scratchpad/shot.mjs /tmp/claude-1000/s/430550739262/scratchpad/<nama-anda>.json [nama-shot…]`. Skrip membuka Chrome sendiri, login, memotret, dan menutupnya. Keluaran: `ok nama` atau `! TIDAK KETEMU` bila penanda tidak menemukan elemen.
3. Lihat hasilnya dengan Read; perbaiki penanda sampai tepat.

Aplikasi demo berjalan di `http://127.0.0.1:8010` (sudah hidup, DB demo `manual` di MySQL port 3308). **Hanya baca: jangan kirim formulir, jangan klik Simpan/Setujui/Hapus/Kirim**, boleh membuka dialog/tab/menu untuk dipotret lalu tidak menyimpannya. Bila perlu keadaan data tertentu, cari record yang sudah ada dengan status itu (lihat tabelnya di layar daftar).

Akun login demo (kata sandi semua `demo-12345`): admin.demo (Direktur, tanpa data karyawan), direktur.demo, manajer.demo, sales.demo, teknisi.demo, teknisi2.demo, gudang.demo, keuangan.demo, sdm.demo, karyawan.demo (semuanya `@contoh.test`). Halaman "milik saya" (absen, cuti, slip) butuh akun yang punya data karyawan (bukan admin.demo).

## Pratinjau dan pemeriksaan

`node docs/manual/build.mjs --only 03` membuat `docs/manual/preview-03.pdf` (nama mengikuti argumen) berisi bab itu saja. Ubah ke gambar dengan `pdftoppm -r 60 -png docs/manual/preview-03.pdf /tmp/claude-1000/s/430550739262/scratchpad/prev-<nama>` lalu Read beberapa halaman untuk memeriksa: tidak ada gambar terpotong, tidak ada halaman hampir kosong, judul tidak terpisah dari isinya, teks tidak menumpuk.
