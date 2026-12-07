# Arsitektur (refactor: tanpa Filament, React + Inertia + Tailwind 4 + Mantine)

Dokumen ini adalah **kontrak** untuk semua yang mengerjakan refactor. Ikuti persis; bila perlu menyimpang, tulis alasannya di akhir laporan Anda, jangan diam-diam.

Kerja dilakukan di git worktree `/home/ahmadaffandi/Projects/Pribadi/PROJECT/ptkms/.worktrees/refactor` (cabang `refactor/inertia-admin`). **Jangan menyentuh repo induk di atasnya** (ada perubahan orang lain yang belum di-commit).

## 1. Tujuan dan batas

- Back-office (dashboard.kmsidn.com) dibangun ulang tanpa Filament/Livewire: **Laravel controller + Inertia + React + Tailwind 4 + Mantine**.
- **Perilaku bisnis tidak boleh berubah.** Aturan ada di model dan kelas Support (jurnal otomatis, pencocokan tiga arah, cuti, lembur, hak akses, pemisahan tugas). Itu sumber kebenaran: layar baru memanggilnya, bukan menyalinnya.
- Situs publik (`resources/js/pages/*` kecuali `pages/admin/**`, `SiteController`, `SiteLayout`) **tidak diubah** kecuali yang tertulis di sini. Bundel publik tidak boleh memuat Mantine.
- Semua teks antarmuka dalam **Bahasa Indonesia**, memakai istilah yang sama dengan layar Filament lama (baca resource lamanya).

## 2. Struktur backend (per domain)

```
app/
  Domain/
    Site/          Certificate Faq GalleryItem Inquiry Post Product ProductCategory Project Service Testimonial
    FieldService/  ServiceReport ServiceReportLog Partner PartnerLocation  (+ ServiceReportPdf, ShareLinks)
    Sales/         Customer CustomerContact Opportunity CrmActivity Quotation(+Line) SalesOrder(+Line)
                   DeliveryOrder(+Line) Invoice(+Line) InvoicePayment  (+ SalesSettings, DocumentPdf)
    Inventory/     Item Warehouse StockBatch StockSerial StockMovement StockReceipt(+Line) StockAdjustment(+Line)  (+ Stock)
    Purchasing/    Supplier PurchaseOrder(+Line) SupplierBill(+Line) SupplierPayment SupplierPaymentAllocation  (+ PurchaseSettings)
    Accounting/    Account Journal JournalLine FinanceVoucher FinanceVoucherItem FinanceVoucherLog  (+ Ledger Reports Chart AccountingSettings)
    Hr/            Attendance AttendanceCorrection Department Employee EmployeeContract Holiday LeaveBalance LeaveRequest
                   LeaveType OvertimeRequest WorkLocation WorkSchedule  (+ Clock Geo HrSettings LeaveLedger Overtime Recap Workdays)
    System/        (hanya layar admin: pengguna, peran, log audit, pengaturan situs, profil, dasbor)
  Models/          User, Setting, Concerns/*   <- kernel bersama, tidak dipindah
  Support/         Access Aging Bell ChromePdf DocumentNumber Money Provinces Translation  <- kernel bersama
  Admin/           kerangka layar admin (Table, Registry, DomainProvider, middleware) — milik koordinator
```

Di dalam tiap domain:

```
app/Domain/Sales/
  Models/            model Eloquent
  Support/           kelas aturan bisnis (Settings, Ledger, dst.)
  Console/           perintah artisan domain
  Http/Controllers/  controller layar admin (satu per resource)
  Http/Requests/     FormRequest (validasi)
  routes.php         rute admin domain ini
  SalesServiceProvider.php   extends App\Admin\DomainProvider (nav, statistik dasbor)
```

Frontend:

```
resources/js/
  pages/ components/ lib/ ...          situs publik (TIDAK diubah); pages/admin/** = halaman admin
  admin/
    app-shell.tsx  theme.ts            penyedia Mantine, tema, notifikasi
    layouts/       AdminLayout.tsx AuthLayout.tsx
    components/    kit bersama (lihat bagian 5)
    lib/           can.ts format.ts ...
```

Halaman admin ada di `resources/js/pages/admin/<domain>/<resource>/{index,form,show}.tsx` (konvensi Inertia; supaya pemeriksaan keberadaan halaman di tes tetap bekerja).

Nama halaman Inertia = `admin/<domain>/<resource>/<aksi>` (huruf kecil, kebab-case untuk resource: `admin/sales/quotations/index`, `admin/hr/leave-requests/show`).

## 3. Pemetaan morph (WAJIB)

Nama kelas disimpan sebagai teks di kolom polimorfik (jurnal, pergerakan stok, log audit, media, peran Spatie, notifikasi). Setelah model dipindah, `Relation::enforceMorphMap()` di `AppServiceProvider` memakai alias snake_case tunggal (`invoice`, `invoice_payment`, `delivery_order`, `stock_receipt`, `stock_adjustment`, `supplier_bill`, `supplier_payment`, `finance_voucher`, `user`, …) untuk **semua** model. Satu migrasi `2026_12_06_*_use_morph_aliases.php` menulis ulang nilai lama (`App\Models\Invoice` → `invoice`) di: `journals.source_type`, `stock_movements.source_type`, `activity_log.subject_type`+`causer_type`, `media.model_type`, `model_has_roles.model_type`, `model_has_permissions.model_type`, `notifications.notifiable_type` (dan kolom sejenis yang ditemukan). `down()` mengembalikannya.

## 4. Kontrak HTTP admin

### 4.1 Rute

- Tiap domain punya `routes.php`, dimuat oleh `DomainProvider` dengan: prefiks `admin` (atau tanpa prefiks + domain `config('app.admin_domain')` bila diisi, sama seperti perilaku lama), middleware `['web', 'auth', 'admin']`, dan nama `admin.<domain>.` (contoh `admin.sales.quotations.index`).
- Satu resource = `Route::resource` (index/create/store/show/edit/update/destroy sesuai kebutuhan) + rute aksi `POST .../{model}/submit` dst. Hanya buat rute yang dipakai.
- Hak akses di rute: `->middleware('can:penjualan.kelola')` (nama izin dari `App\Support\Access`; Spatie sudah mendaftarkan Gate). Untuk "salah satu dari": `->middleware('can_any:izin1,izin2')`. Pembatasan **baris** (milik sendiri, bawahan) tetap di query controller, memakai `User::ownerIdsFor()` / `employeeIdsFor()` yang sudah ada, dan model di luar cakupan **404** (bukan 403).
- URL tidak pernah dibangun di frontend: controller mengirim URL jadi di props (`urls`, dan `url`/`edit_url` per baris).

### 4.2 Tabel (daftar)

`App\Admin\Table` (milik koordinator) membangun daftar sisi-server:

```php
use App\Admin\Table;

return Inertia::render('admin/sales/quotations/index', [
    'table' => Table::make($query, $request)
        ->search(['number', 'subject', 'customer.name'])      // kolom (boleh relasi)
        ->sortable(['number', 'quote_date', 'total'])          // whitelist
        ->defaultSort('id', 'desc')
        ->filter('status', fn ($q, $v) => $q->where('status', $v))   // ?filters[status]=...
        ->perPage(25)
        ->map(fn (Quotation $q) => ['id' => $q->id, 'number' => $q->number, ..., 'url' => route(...)]),
    'filterOptions' => ['status' => Quotation::STATUSES],
    'urls' => ['create' => route('admin.sales.quotations.create')],
]);
```

`table` = `{ data: [...], meta: {page,last_page,per_page,total}, query: {search, sort, dir, filters:{}, page} }`. Frontend `DataTable` membacanya dan menulis balik ke URL (`router.get`, `preserveState`).

### 4.3 Form

`useForm` Inertia di frontend; validasi di `FormRequest`; setelah sukses `redirect()->route(...)->with('success', '...')`. Galat validasi tampil di bawah input oleh komponen field. Unggah berkas memakai `forceFormData`. Media pakai `spatie/laravel-medialibrary` apa adanya (hapus hanya plugin Filament-nya).

### 4.4 Aksi dan galat bisnis

Aksi (ajukan, setujui, posting, batalkan…) = `POST` ke rute aksi yang memanggil method model yang sudah ada. **Jangan** membungkus `try/catch DomainException`: handler global (bootstrap/app.php) mengubah `DomainException` (hanya itu) pada permintaan admin menjadi `back()->with('error', $e->getMessage())`. Sukses: `->with('success', '...')`. `flash` dibagikan ke semua halaman; layout menampilkannya sebagai notifikasi Mantine.

### 4.5 Props yang dibagikan (sudah dikerjakan koordinator di `HandleInertiaRequests`)

```
auth:  { user: {id,name,email} | null, can: string[] }      // can = semua nama izin pengguna
admin: { brand, nav: [{group, items:[{label,url,icon,active,badge}]}], unread: number }   // hanya halaman admin
flash: { success?, error?, warning? }
```

Ikon = nama ikon Tabler tanpa awalan (`file-text`, `users`, ...), dipetakan di frontend (`components/icon.tsx`).

### 4.6 Navigasi, dasbor, notifikasi

- `DomainProvider::nav()` mengembalikan item `['group','label','route','icon','can'=>[...salah satu...],'badge'=>?Closure,'sort'=>int]`. Urutan grup tetap di `App\Admin\Registry`.
- `DomainProvider::stats(User $user)` mengembalikan kartu dasbor `['label','value','description'?,'color'?,'url'?]`; koordinator menggabungkannya per judul bagian.
- `DomainProvider::search(User $user, string $term)` menyumbang data untuk palet Ctrl+K (`GET admin/search?q=`, minimal dua huruf). Pakai `hits($group, $icon, $query, $kolom, $term, $peta)`: kolom pencarian sama dengan `Table::search` daftarnya, paling banyak 5 baris per jenis. Aturan: cek izin menu dulu, dan data berbaris-batas lewat `visibleTo($user)`; hanya jenis data yang punya halaman buka (`show` atau `edit`) yang dicari.
- `Bell::send()` menyimpan notifikasi `database` berformat `{title, body, actions:[{label,url}]}` (kompatibel dengan baris lama dari Filament).

### 4.7 PDF dan unduhan

Rute `documents.pdf`, `service-reports.pdf`, ekspor CSV dipertahankan (pindah ke controller domain bila perlu, nama rute tetap).

### 4.8 Peta nama rute (agar antar-domain saling menaut)

Format `admin.<domain>.<resource>.<aksi>`; slug resource = jamak, kebab-case. Domain kunci: `site`, `field-service`, `sales`, `inventory`, `purchasing`, `accounting`, `hr`, `system`.

| Domain        | Resource / halaman (slug)                                                                                                                                                                                        |
| ------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| site          | certificates, faqs, gallery-items, inquiries (Pesan Masuk), posts, product-categories, products, projects, services, testimonials                                                                                |
| field-service | service-reports, partners (peta mitra, termasuk lokasinya), partner-locations                                                                                                                                    |
| sales         | customers, opportunities, crm-activities, quotations, sales-orders, delivery-orders, invoices, receivables-aging, settings                                                                                       |
| inventory     | items, warehouses, stock-receipts, stock-adjustments, stock-movements                                                                                                                                            |
| purchasing    | suppliers, purchase-orders, supplier-bills, supplier-payments, payables-aging, settings                                                                                                                          |
| accounting    | accounts, journals, finance-vouchers, general-ledger, trial-balance, income-statement, balance-sheet, reconciliation, settings                                                                                   |
| hr            | employees, departments, work-locations, work-schedules, holidays, leave-types, leave-requests, overtime-requests, attendances, attendance-corrections, my-attendance, attendance-recap, leave-balances, settings |
| system        | users, roles, activity-log, site-settings                                                                                                                                                                        |

Rute inti (milik koordinator, sudah ada): `admin.login`, `admin.logout`, `admin.dashboard`, `admin.profile.edit/update`, `admin.password.*`, `admin.notifications.index/read`.

Pintasan lintas domain yang HARUS ada: dari Pesan Masuk (site) "Jadikan prospek" → membuat `sales` opportunity dan membuka layarnya; dari pesanan pembelian (purchasing) "Terima barang" → membuat draf `inventory.stock-receipts` lalu membuka `admin.inventory.stock-receipts.edit`, dan "Catat tagihan" → `admin.purchasing.supplier-bills.edit`; dari surat jalan (sales) "Buat faktur" → `admin.sales.invoices.show`; dari penawaran diterima → pesanan.

### 4.9 Isi dasbor (`DomainProvider::dashboard(User)`)

Dasbor admin bukan lagi deretan kartu: tiap domain menyumbang potongan lewat `dashboard(User $user)`, `Registry::dashboard()` menggabungkannya, `DashboardController` mengirim `kpis`, `tasks`, `charts`, `tables`, dan `sections` (kartu `stats()` lama, ditampilkan paling bawah sebagai "Ringkasan per modul"). Semua kunci opsional. Aturan: cek izin dulu (`$user->can...`) dan kembalikan `[]` bila pengguna tidak berhak; data berbaris-batas lewat `visibleTo($user)`; satu query per widget, tanpa N+1; hitungan berat dibungkus `Cache::remember("dash:<widget>:{$user->id}", 120, ...)` hanya bila perlu.

| Kunci    | Bentuk satu elemen                                                                                                                                | Catatan                                                                                                                                                                                                                                                                                                                        |
| -------- | ------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `kpis`   | `['label','value' (teks siap tampil, mis. Money::rp),'hint'?,'url'?,'tone'? good/warn/bad,'priority' int]`                                        | Halaman menampilkan 4 teratas menurut `priority` (kecil = penting). Sumbang paling banyak 2 per domain.                                                                                                                                                                                                                        |
| `tasks`  | `['label','count' int > 0,'url','tone'? warn/bad/info,'detail'?]`                                                                                 | Daftar "Perlu tindakan Anda"; hanya yang `count > 0`. `url` menuju daftar yang sudah terfilter bila ada.                                                                                                                                                                                                                       |
| `charts` | `['key','title','type' line/bar/stacked/funnel,'x' kunci sumbu,'series' [['name','label','color'?]],'data' [baris],'money'? bool,'url'?,'note'?]` | `data` berisi satu array per titik, mis. `['bulan'=>'Jul','pendapatan'=>1200000,'biaya'=>800000]`; angka mentah (bukan teks), `money` memformat sebagai Rp. Warna: nama palet Mantine (`signal`, `green`, `orange`, `cyan`, `gray`). `funnel` dirender sebagai batang mendatar (satu seri; `x` = label tahap, urut dari atas). |
| `tables` | `['title','url'?,'columns' [['key','label','align'? right,'money'? bool]],'rows' [baris + 'url'?]]`                                               | Paling banyak 5 baris; `url` per baris membuat baris dapat diklik.                                                                                                                                                                                                                                                             |

Judul, label, dan teks dalam bahasa Indonesia. Tiap domain punya tes di `tests/Feature/*ScreensTest.php` yang memeriksa bentuk keluarannya dan bahwa pengguna tanpa izin mendapat `[]`.

### 4.10 Transisi status dan penguncian baris

Setiap aksi yang mengubah status atau jumlah uang dan stok (setujui, tolak, batalkan, posting, kirim, bayar, hitung) berjalan di dalam `DB::transaction` yang dimulai dengan `$this->lockFresh()` (trait `App\Models\Concerns\LocksRow`), lalu mengecek ulang status dan jumlah pada data terbaru. Tanpa itu, klik ganda atau dua pengguna bersamaan sama-sama lolos cek dari salinan basi di memori. Untuk stok, kunci juga barangnya lewat `Stock::lockItems($itemIds)` sebelum membaca stok dan harga pokok; untuk periode gaji pakai `PayrollRun::lockEditable($run)`. Urutan kunci: dokumen dulu, baru baris di bawahnya (barang dengan urutan id tetap). Uji dengan salinan basi: baca satu salinan, ubah baris lewat jalur lain, lalu jalankan aksi pada salinan lama (lihat `tests/Feature/ConcurrencyGuardsTest.php`).

Hitungan lencana menu dan dasbor dibuat di SQL, bukan dengan memuat baris lalu menyaringnya di PHP; kunjungan tabel (cari, urut, saring) memakai `except: ['admin']` supaya menu dan lencananya tidak dihitung ulang.

## 5. Kit komponen frontend (`resources/js/admin/components`)

Semua layar admin memakai kit ini; **jangan** menulis ulang tabel/form sendiri. Komponen Mantine dipakai langsung untuk hal sederhana.

| Komponen                            | Fungsi                                                                                                                                                                                            |
| ----------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `PageHeader`                        | judul, deskripsi, breadcrumb, slot tombol aksi                                                                                                                                                    |
| `DataTable`                         | `table`, `columns`, `filters`, `rowActions`, `emptyText`; cari, urut, filter, paginasi lewat URL                                                                                                  |
| `Field` family                      | `TextField` `NumberField` `MoneyField` `DateField` `SelectField` `MultiSelectField` `TextareaField` `SwitchField` `FileField` `RichTextField` (props: `form`, `name`, `label`, …; galat otomatis) |
| `LinesField`                        | repeater baris (penawaran, pesanan, tagihan, jurnal…): tambah, hapus, urut; kolom didefinisikan per halaman; total hidup lewat callback                                                           |
| `ActionButton`                      | tombol aksi `POST/PUT/DELETE` ke URL, dengan `confirm` dan/atau `fields` (modal isian, mis. alasan)                                                                                               |
| `StatusBadge`                       | warna status dari peta `{nilai: {label,color}}`                                                                                                                                                   |
| `Money`, `DateText`                 | format Rupiah dan tanggal Indonesia                                                                                                                                                               |
| `KeyValue`, `Section`               | blok detail dokumen                                                                                                                                                                               |
| `ConfirmModal`, `EmptyState`, `Can` | pembantu                                                                                                                                                                                          |
| `useCan()`                          | `can('izin')`, `canAny([...])` dari `auth.can`                                                                                                                                                    |

Sembunyikan tombol dengan `useCan()`, tetapi **server tetap penegak izin** (middleware dan pemeriksaan di controller).

## 6. Aturan bagi agen

1. **Kepemilikan berkas.** Sentuh hanya berkas milik tugas Anda (domain Anda: `app/Domain/<Anda>/**`, `resources/js/pages/admin/<anda>/**`, tes domain Anda). Dilarang mengubah `app/Admin/**`, `resources/js/admin/{components,layouts,lib}/**`, `HandleInertiaRequests`, `bootstrap/*`, `vite.config.ts`. Butuh perubahan di sana? Tulis di laporan, jangan ubah.
2. **Tidak ada `git commit`/`checkout`/`stash`/`reset`.** Koordinator yang commit.
3. **Tes PHP hanya lewat satu pintu** (database tes dipakai bersama, tidak boleh jalan bersamaan):
   `flock /tmp/ptkms-phpunit.lock php artisan test <jalur>` (jalankan dari worktree). MySQL lokal wajib hidup; bila mati, berhenti dan laporkan.
4. Jalankan `vendor/bin/pint --dirty` sebelum selesai. PHPStan (`vendor/bin/phpstan analyse --memory-limit=1G`) harus 0 galat pada berkas Anda.
5. Frontend: `npx tsc --noEmit` harus lulus untuk berkas Anda. Jangan menambah paket npm tanpa melapor.
6. **Paritas.** Setiap resource/halaman/aksi/filter/widget Filament lama di domain Anda harus ada padanannya (baca berkas lama di `app/Filament/**`). Daftar paritas ditulis di laporan: "lama → baru", dan apa yang sengaja tidak dibawa.
7. **Tes.** Tes Livewire/Filament milik domain Anda diganti tes HTTP (`$this->actingAs(...)->get/post(...)`, `assertInertia`, `assertSessionHas`). Tes aturan bisnis tingkat model dipertahankan. Setiap rute aksi punya tes izin (peran tanpa izin → 403/404) dan tes jalur sukses.
8. Jangan menghapus `app/Filament/**` (dihapus koordinator di akhir, setelah semua domain selesai).
9. Hormati keamanan: tiap rute punya middleware izin; query dibatasi lingkup pengguna; `$request->validated()` saja yang masuk ke model; tidak ada `Model::unguard` baru; unggahan divalidasi jenis dan ukuran.
10. Laporan akhir singkat: berkas dibuat, paritas, tes (jumlah lulus), penyimpangan dari kontrak, sisa pekerjaan. Jangan menyatakan selesai bila tes atau tsc gagal.

## 7. Keadaan awal dan aturan peralihan (dibaca dulu)

- Model, Support, Console, Notifications sudah dipindah ke `app/Domain/<Domain>/**` (alias morph aktif; model BARU wajib didaftarkan di `AppServiceProvider::boot()` morph map). Perintah artisan domain didaftarkan di `AppServiceProvider::boot()`; boleh dipindah ke `DomainProvider` Anda.
- Kerangka admin sudah jalan: `app/Admin/**` (Table, Registry, DomainProvider, middleware `admin` dan `can_any`, login, profil, dasbor, notifikasi `Alert`), kit `resources/js/admin/**` (baca `resources/js/admin/components/README.md` lengkap sebelum menulis halaman), halaman inti `resources/js/pages/admin/{auth,profile,dashboard}`. `Bell::send()` sudah memakai notifikasi `Alert` (tanpa Filament).
- **Filament lama sementara hidup di `/legacy-admin`** (supaya tes Livewire lama tetap bisa jalan) dan akan dihapus koordinator. Rute baru memakai `/admin` (lokal) atau akar `ADMIN_DOMAIN`. Banyak tes lama yang menyentuh `/admin/...` atau notifikasi Filament sekarang gagal: itu **tugas Anda** untuk tes milik domain Anda (ganti dengan tes HTTP layar baru).
- Kode domain yang masih menunjuk ke kelas Filament (`App\Filament\Resources\XResource::getUrl(...)` di model, notifikasi, perintah) harus diganti `route('admin.<domain>.<resource>.<aksi>', ...)` memakai peta 4.8. Setelah selesai, domain Anda tidak boleh lagi mengimpor `Filament\*` atau `App\Filament\*`.
- Pembatasan baris (milik sendiri, bawahan, semua) yang dulu ada di `getEloquentQuery()` resource lama: pindahkan menjadi **scope model** `scopeVisibleTo(Builder $query, User $user)` pada model yang dibatasi (mis. Quotation, SalesOrder, Customer, Opportunity, CrmActivity, Invoice, DeliveryOrder, ServiceReport, FinanceVoucher, LeaveRequest, Attendance…). Controller, kartu dasbor, PDF, dan tes memakainya; model di luar cakupan → 404.
- Rute PDF `documents.pdf`/`service-reports.pdf` di `routes/web.php` dan `DocumentPdfController`/`ServiceReportPdfController` masih memakai kelas Filament untuk pembatasan: **koordinator** yang menggantinya setelah semua domain selesai, memakai `scopeVisibleTo` Anda. Pastikan scope itu ada untuk Quotation, DeliveryOrder, Invoice, PurchaseOrder, ServiceReport.
- Aturan bisnis yang melempar `LogicException` untuk penolakan aksi pengguna (mis. `FinanceVoucher::allow()`) diubah menjadi `DomainException` supaya jadi notifikasi galat.
- Jangan menjalankan `npm run build` atau server Vite (berkas build bersama): cukup `npx tsc --noEmit` dan abaikan galat di berkas milik agen lain yang sedang dikerjakan.
- Situs publik: perubahan "kantor tambahan" (`extra_offices`) sudah di-commit; layar Pengaturan Situs baru (domain System) harus memuat field `extra_offices` (daftar: name, hours, address, maps_query, maps_url).
