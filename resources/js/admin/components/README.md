# Kit komponen admin

Semua layar admin memakai kit ini. Impor dari barrel:

```tsx
import {
    PageHeader,
    DataTable,
    TextField,
    ActionButton,
} from '@/admin/components';
import { formatRupiah, formatDate } from '@/admin/lib/format';
import type { Paginated, StatusMap } from '@/admin/lib/types';
```

Halaman Inertia ada di `resources/js/pages/admin/<domain>/<resource>/{index,form,show}.tsx`, `export default` sebuah komponen, dan **otomatis** dibungkus `AdminLayout` (jangan membungkus sendiri; `admin/auth/*` memakai `AuthLayout`). Pakai `<Head title="..." />` dari `@inertiajs/react` untuk judul tab. Komponen Mantine lain (`Button`, `Group`, `Stack`, `SimpleGrid`, `Tabs`, `Modal`, `Paper`, `Text`, …) boleh dipakai langsung. Tailwind tersedia untuk tata letak (`className="grid gap-3"`); admin dikompilasi ke `resources/css/admin.css`.

Bentuk props dari server ada di `lib/types.ts` (`Paginated<T>`, `AdminPageProps`, `StatusMap`, …).

---

## PageHeader

```tsx
<PageHeader
    title="Penawaran"
    description="Daftar penawaran ke pelanggan." // opsional
    breadcrumbs={[
        { label: 'Penjualan' },
        { label: 'Penawaran', url: urls.index },
    ]} // opsional; item tanpa url = teks
    actions={
        <Button component={Link} href={urls.create}>
            Tambah
        </Button>
    } // slot kanan
/>
```

## DataTable

Mengonsumsi `table` dari `App\Admin\Table` (bagian 4.2). Pencarian (debounce 400 ms), urut kolom, filter, dan paginasi ditulis ke URL lewat `router.get` (`preserveState`, `preserveScroll`, `replace`); parameter URL lain (mis. `?tab=`) dipertahankan. Di ponsel (<768px) baris menjadi kartu (kolom pertama = judul kartu).

```tsx
type Row = {
    id: number;
    number: string;
    customer: string;
    status: string;
    total: string;
    date: string;
    url: string;
};

const columns: Column<Row>[] = [
    { key: 'number', label: 'Nomor', sortable: true }, // tanpa render: teks `row.number`;
    // kolom pertama otomatis jadi tautan ke row.url
    { key: 'customer', label: 'Pelanggan' }, // key boleh bertitik: 'customer.name'
    {
        key: 'date',
        label: 'Tanggal',
        sortable: true,
        hideOnMobile: true,
        render: (r) => <DateText value={r.date} />,
    },
    {
        key: 'status',
        label: 'Status',
        render: (r) => <StatusBadge value={r.status} map={STATUS} />,
    },
    {
        key: 'total',
        label: 'Total',
        align: 'right',
        sortable: true,
        render: (r) => <Money value={r.total} />,
    },
];

<DataTable
    table={table} // Paginated<Row>
    columns={columns}
    filters={[
        {
            name: 'status',
            label: 'Status',
            type: 'select',
            options: filterOptions.status,
        }, // peta {nilai: label}, ['a','b'], atau [{value,label}]
        { name: 'customer', label: 'Pelanggan', type: 'text' },
        { name: 'date', label: 'Tanggal', type: 'date-range' }, // → filters[date_from], filters[date_to]
    ]}
    rowActions={(r) => (
        <ActionButton
            label="Hapus"
            url={r.delete_url}
            method="delete"
            iconOnly
            icon="trash"
            confirm="Hapus penawaran ini?"
        />
    )}
    rowUrl={(r) => r.url} // default: row.url; klik baris membuka URL itu
    emptyText="Belum ada penawaran."
    searchPlaceholder="Cari nomor atau pelanggan…"
    searchable // default true
    toolbar={
        <ActionButton
            label="Ekspor CSV"
            url={urls.export}
            method="get"
            newTab
            icon="download"
        />
    }
/>;
```

Aturan untuk server:

- Nama filter di `filters` harus sama dengan yang didaftarkan `Table::filter(...)`. `date-range` bernama `date` mengirim dua filter: `date_from` dan `date_to` (format `YYYY-MM-DD`), daftarkan keduanya.
- Kolom `sortable` harus ada di whitelist `Table::sortable([...])`; `key` kolom = nama kolom urut.
- PHP sering mengirim `filters: []` (bukan `{}`) bila kosong; DataTable menanganinya.

## Field (keluarga)

Semua menerima `form` (objek `useForm` Inertia) dan `name` (kunci data; **boleh bertitik/berindeks**: `customer.name`, `lines.0.qty`). Galat `form.errors[name]` tampil di bawah input dan terhapus saat pengguna mengetik. Props umum: `label`, `description`, `required`, `disabled`, `placeholder`, `onValueChange`. Props Mantine input lain (mis. `leftSection`, `maxLength`, `autoComplete`, `min`, `max`, `aria-label`) diteruskan.

```tsx
const form = useForm({ name: '', qty: '' as number | '', price: '' as number | '', date: '', status: '', tags: [] as string[],
                       notes: '', active: true, file: null as File | null, body: '' });

<TextField form={form} name="name" label="Nama" required />                 // type: 'text'|'email'|'password'|'tel'|'url'|'search'
<NumberField form={form} name="qty" label="Jumlah" min={0} decimalScale={2} />   // nilai: number atau '' (kosong)
<MoneyField form={form} name="price" label="Harga" />                        // NumberField berawalan "Rp ", ≥ 0, 2 desimal
<DateField form={form} name="date" label="Tanggal" />                        // nilai 'YYYY-MM-DD' atau ''; time → 'YYYY-MM-DD HH:mm:ss'
<DateField form={form} name="starts_at" label="Mulai" time />
<SelectField form={form} name="status" label="Status" options={statusOptions} clearable />  // nilai selalu string ("5" untuk id 5), kosong ''
<MultiSelectField form={form} name="tags" label="Label" options={tagOptions} />            // nilai: string[]
<TextareaField form={form} name="notes" label="Catatan" />                    // otomatis tumbuh
<SwitchField form={form} name="active" label="Aktif" description="Tampil di situs" />      // nilai boolean
<FileField form={form} name="file" label="Lampiran" accept="application/pdf" current={record.file_url} />
<FileField form={form} name="images" label="Foto" dropzone multiple accept="image/png,image/jpeg" maxSizeMb={5} />
<RichTextField form={form} name="body" label="Isi" />                          // Tiptap, nilai HTML; lazy-load (~460 KB hanya di halaman ini)
```

`options` (SelectField/MultiSelectField): peta `{nilai: label}`, daftar string, atau `[{value, label, disabled?}]`.
`FileField`: nilai `File | null` (`File[]` bila `multiple`); `current` menampilkan berkas tersimpan di bawah input. Inertia otomatis memakai multipart bila ada `File`; untuk PUT/PATCH dengan berkas pakai `form.post(url, { forceFormData: true })` dengan `_method: 'put'` (kebiasaan Laravel) karena PHP tidak mem-parsing multipart PUT.

Submit:

```tsx
<form
    onSubmit={(e) => {
        e.preventDefault();
        form.post(urls.store);
    }}
>
    {' '}
    // atau form.put(urls.update) ...
    <Button type="submit" loading={form.processing}>
        Simpan
    </Button>
</form>
```

## LinesField

Repeater baris (penawaran, pesanan, tagihan, jurnal…). Data di `form.data[name]` (larik objek). Tabel di layar lebar, kartu bertumpuk di ponsel; tambah, hapus, naik/turun. Kolom didefinisikan per halaman; `render` menerima `{ row, index, form, path, patch }`: `path('qty')` → `lines.0.qty` (untuk `name` Field, sehingga galat `lines.0.qty` dari server tampil di selnya); `patch({...})` mengubah beberapa kolom baris itu sekaligus (mis. mengisi harga saat barang dipilih).

```tsx
type Line = { item_id: string; qty: number | ''; price: number | '' };

const form = useForm({ lines: [{ item_id: '', qty: 1, price: '' }] as Line[] });

<LinesField<Line>
    form={form}
    name="lines" // default 'lines'
    label="Baris"
    min={1} // tombol hapus mati di bawah jumlah ini
    newLine={() => ({ item_id: '', qty: 1, price: '' })}
    columns={[
        {
            key: 'item',
            label: 'Barang',
            render: (c) => (
                <SelectField
                    form={form}
                    name={c.path('item_id')}
                    options={items}
                    aria-label="Barang"
                    onValueChange={(v) =>
                        c.patch({ item_id: v ?? '', price: priceOf(v) })
                    } // sertakan field itu sendiri
                />
            ),
        },
        {
            key: 'qty',
            label: 'Jml',
            width: 110,
            render: (c) => (
                <NumberField
                    form={form}
                    name={c.path('qty')}
                    aria-label="Jumlah"
                />
            ),
        },
        {
            key: 'price',
            label: 'Harga',
            width: 160,
            render: (c) => (
                <MoneyField
                    form={form}
                    name={c.path('price')}
                    aria-label="Harga"
                />
            ),
        },
        {
            key: 'sub',
            label: 'Subtotal',
            align: 'right',
            width: 130,
            render: (c) => (
                <Money
                    value={
                        (Number(c.row.qty) || 0) * (Number(c.row.price) || 0)
                    }
                />
            ),
        },
    ]}
    footer={(lines) => (
        <strong>
            Total: <Money value={sum(lines)} />
        </strong>
    )} // total hidup; atau hitung di render dari form.data.lines
    onChange={(lines) => {
        /* opsional: dipanggil tiap tambah/hapus/urut/patch */
    }}
/>;
```

Catatan: Field di dalam sel jangan diberi `label` (judul kolom sudah ada; beri `aria-label`). Galat tingkat larik (`errors.lines`, mis. "minimal 1 baris") tampil di bawah tabel. Semua Field punya `onValueChange(value)` yang dipanggil setelah pengguna mengubah nilai (untuk mengisi kolom lain lewat `c.patch(...)`; sertakan juga nilai field itu sendiri di `patch` karena `patch` menulis ulang seluruh baris); `value`/`onChange` Mantine sengaja tidak diteruskan karena nilai dikelola `form`.

## ActionButton

Tombol aksi ke server. Default `POST`. Galat bisnis kembali sebagai notifikasi `flash.error` (bagian 4.4), sukses sebagai `flash.success`. `preserveScroll` aktif.

```tsx
<ActionButton label="Ajukan" url={urls.submit} icon="send" variant="filled" />                        // langsung kirim
<ActionButton label="Setujui" url={urls.approve} icon="check" color="green"
              confirm="Setujui penawaran ini?" />                                                    // modal konfirmasi
<ActionButton label="Posting" url={urls.post}
              confirm={{ title: 'Posting jurnal', message: 'Tidak bisa diubah setelah diposting.', confirmLabel: 'Posting' }} />
<ActionButton label="Tolak" url={urls.reject} color="red"
              fields={[{ name: 'reason', label: 'Alasan', type: 'textarea', required: true }]} />      // modal isian; dikirim sebagai body
<ActionButton label="Hapus" url={urls.destroy} method="delete" iconOnly icon="trash" confirm="Hapus data ini?" /> // delete → merah
<ActionButton label="Cetak PDF" url={urls.pdf} method="get" newTab icon="printer" />                   // tautan biasa (unduhan / tab baru)
```

Props: `label`, `url`, `method` (`post|put|patch|delete|get`), `confirm` (string atau `{title?, message, confirmLabel?}`), `fields` (`{name,label,type?: 'text'|'textarea'|'number'|'date'|'select'|'switch', options?, required?, placeholder?, description?, defaultValue?}[]`), `modalTitle`, `data` (body tetap tambahan), `icon` (nama Tabler, lihat Icon), `color`, `variant` (`filled|light|outline|default|subtle`), `size`, `iconOnly` (tooltip = label), `disabled`, `newTab` (untuk `get`), `onSuccess`. Galat validasi `fields` tampil di bawah input modal.

## StatusBadge, Money, DateText

```tsx
const STATUS: StatusMap = { draft: { label: 'Draf', color: 'gray' }, approved: { label: 'Disetujui', color: 'green' } };
<StatusBadge value={row.status} map={STATUS} />       // warna Mantine: gray, red, orange, yellow, green, teal, blue, cyan, violet, signal(merek)
<Money value="1250000.00" />                           // Rp 1.250.000 ; decimals → Rp 1.250.000,50 ; colorize → negatif merah
<DateText value="2026-12-04" />                        // 4 Des 2026 ; long → 4 Desember 2026 ; time → + jam
```

Fungsi murni di `lib/format.ts`: `formatRupiah(v, decimals?)`, `formatNumber(v)`, `formatDate(v, {long?, time?})`, `formatAgo(v)`, `toIsoDate(date)`. Nilai `null`/kosong menghasilkan `-`.

## KeyValue, Section

```tsx
<Section title="Ringkasan" description="..." actions={<ActionButton .../>}>   // kartu berjudul; flush → tanpa padding isi (untuk tabel)
    <KeyValue columns={3} items={[
        { label: 'Nomor', value: q.number },
        { label: 'Status', value: <StatusBadge value={q.status} map={STATUS} /> },
        { label: 'Catatan', value: q.notes, wide: true },                      // nilai kosong tampil "-"
    ]} />
</Section>
```

## ConfirmModal, EmptyState, Can, useCan

```tsx
<ConfirmModal opened={open} onClose={close} onConfirm={run} title="Hapus?" message="Tidak bisa dibatalkan." confirmLabel="Hapus" color="red" loading={busy} />
{/* Ilustrasi mengikuti `tone` (danger | warning | question); bawaan: danger bila color="red", selain itu question. ActionButton method="delete" otomatis danger. */}
<EmptyState title="Belum ada data" description="..." action={<Button>Tambah</Button>} />  {/* variant="search" untuk "tidak ada hasil", size="sm" untuk kartu kecil; ilustrasi di EmptyIllustration */}

<Can permission="penjualan.kelola"><Button>Tambah</Button></Can>
<Can any={['penjualan.kelola', 'penjualan.setujui']} fallback={null}>...</Can>

const { can, canAny } = useCan();                 // dari auth.can
{can('penjualan.kelola') && <ActionButton ... />}
```

Hanya untuk menyembunyikan UI; server tetap penegak izin.

## Icon

`<Icon name="file-text" size={18} />`. Nama = ikon Tabler kebab-case tanpa awalan `Icon` (daftar di `icon.tsx`, `iconNames`); nama tak dikenal jatuh ke lingkaran. Nama yang sama dipakai server di `nav[].items[].icon`. Butuh ikon baru? Tambahkan satu impor + satu baris di `ICONS` pada `icon.tsx` (jangan mengimpor seluruh paket).

## Catatan pola halaman

- Daftar: `PageHeader` (+ tombol Tambah di `actions`) → `DataTable`.
- Form: `useForm`, bagian `Section` berisi `SimpleGrid cols={{ base: 1, md: 2 }}` field, baris tombol di bawah (`Group justify="flex-end"`). Setelah sukses server `redirect()->with('success', ...)`; layout menampilkannya sebagai notifikasi.
- Detail: `PageHeader` dengan `ActionButton`, `Section` + `KeyValue`, `Section flush` + `Table` Mantine untuk baris.
- Halaman admin **tidak di-SSR** dan tidak memakai `SiteLayout`.
- Jangan memakai `<main>` sendiri (layout sudah menyediakannya).
