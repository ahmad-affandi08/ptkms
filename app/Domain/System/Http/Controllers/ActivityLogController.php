<?php

namespace App\Domain\System\Http\Controllers;

use App\Admin\Table;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;

/** Log audit: hanya dibaca. Tidak ada rute ubah atau hapus, karena jejak ini tidak boleh bisa diedit dari aplikasi. */
class ActivityLogController extends Controller
{
    public const EVENTS = [
        'created' => 'Dibuat', 'updated' => 'Diubah', 'deleted' => 'Dihapus', 'attached' => 'Hak diberikan',
        'detached' => 'Hak dicabut', 'login' => 'Masuk', 'login_failed' => 'Gagal masuk',
        'password_reset' => 'Sandi diatur ulang', 'password_changed' => 'Sandi diganti',
    ];

    /** Nama kolom yang sering muncul di riwayat perubahan; kolom lain cukup tanpa garis bawah. */
    public const COLUMNS = [
        'name' => 'Nama', 'title' => 'Judul', 'status' => 'Status', 'notes' => 'Catatan', 'description' => 'Deskripsi', 'email' => 'Email',
        'phone' => 'Telepon', 'address' => 'Alamat', 'institution' => 'Instansi', 'topic' => 'Keperluan', 'message' => 'Pesan', 'ip' => 'Alamat IP',
        'is_active' => 'Aktif', 'is_published' => 'Terbit', 'published_at' => 'Tanggal terbit', 'sort' => 'Urutan', 'code' => 'Kode', 'type' => 'Jenis',
        'date' => 'Tanggal', 'due_date' => 'Jatuh tempo', 'start_date' => 'Tanggal mulai', 'end_date' => 'Tanggal selesai', 'amount' => 'Nominal',
        'total' => 'Total', 'price' => 'Harga', 'qty' => 'Jumlah', 'quantity' => 'Jumlah', 'reason' => 'Alasan', 'created_at' => 'Dibuat pada',
        'customer_id' => 'Pelanggan', 'employee_id' => 'Karyawan', 'user_id' => 'Pengguna', 'item_id' => 'Barang', 'warehouse_id' => 'Gudang',
        'created_by' => 'Dibuat oleh', 'approved_by' => 'Disetujui oleh', 'approved_at' => 'Disetujui pada', 'owner_id' => 'Pemilik',
    ];

    /** Alias morph (activity_log.subject_type) => nama yang dibaca orang. */
    public const SUBJECTS = [
        'help_article' => 'Artikel panduan', 'expense_claim' => 'Klaim biaya', 'employee_loan' => 'Pinjaman karyawan', 'announcement' => 'Pengumuman', 'review_cycle' => 'Siklus penilaian', 'job_opening' => 'Lowongan', 'candidate' => 'Kandidat',
        'user' => 'Pengguna', 'service_report' => 'Laporan servis', 'finance_voucher' => 'Voucher', 'finance_voucher_item' => 'Item voucher', 'fixed_asset' => 'Aset tetap', 'exchange_rate' => 'Kurs', 'fx_revaluation' => 'Revaluasi kurs', 'budget' => 'Anggaran', 'bank_reconciliation' => 'Rekonsiliasi bank',
        'partner_location' => 'Mitra RS', 'setting' => 'Pengaturan', 'role' => 'Peran', 'certificate' => 'Legalitas', 'faq' => 'FAQ',
        'gallery_item' => 'Galeri', 'partner' => 'Brand & klien', 'post' => 'Artikel', 'item' => 'Barang', 'product_category' => 'Kategori barang',
        'project' => 'Proyek', 'service' => 'Layanan', 'testimonial' => 'Testimoni', 'inquiry' => 'Pesan masuk',
    ];

    public function __invoke(Request $request): Response
    {
        $query = Activity::query()->with(['causer', 'subject']);

        // Pencarian: keterangan atau nama pelaku (hubungan polimorfik, jadi dicari lewat tabel pengguna).
        foreach (preg_split('/\s+/', trim((string) $request->query('search', ''))) ?: [] as $word) {
            $word !== '' && $query->where(function (Builder $q) use ($word) {
                $like = '%'.addcslashes($word, '\\%_').'%';
                $q->where('description', 'like', $like)
                    ->orWhereIn('causer_id', User::where('name', 'like', $like)->select('id'));
            });
        }

        return Inertia::render('admin/system/activity-log/index', [
            'table' => Table::make($query, $request)
                ->sortable(['created_at'])
                ->defaultSort('id', 'desc')
                ->filter('event', fn ($q, $v) => $q->where('event', $v))
                ->filter('subject_type', fn ($q, $v) => $q->where('subject_type', $v))
                ->filter('causer_id', fn ($q, $v) => $q->where('causer_id', $v))
                ->filter('date_from', fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
                ->filter('date_to', fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
                ->map(fn (Activity $a) => [
                    'id' => $a->id,
                    'time' => $a->created_at?->toIso8601String(),
                    'causer' => $a->causer?->getAttribute('name'),
                    'event' => $a->event, 'event_label' => self::EVENTS[$a->event] ?? $a->event,
                    'subject' => $a->subject_type ? (self::SUBJECTS[$a->subject_type] ?? Str::headline($a->subject_type)).' #'.$a->subject_id : null,
                    'subject_name' => $this->subjectName($a),
                    // Log model otomatis berketerangan nama event ("updated"); tampilkan versi Indonesianya.
                    'description' => self::EVENTS[$a->description ?? ''] ?? $a->description,
                    'changes' => $this->changes($a),
                ])->get(),
            'filterOptions' => [
                'event' => self::EVENTS,
                'subject_type' => self::SUBJECTS,
                // Larik {value,label} (bukan peta) supaya urutan nama tidak diacak oleh kunci numerik.
                'causer_id' => User::orderBy('name')->get(['id', 'name'])->map(fn (User $u) => ['value' => (string) $u->id, 'label' => $u->name])->all(),
            ],
        ]);
    }

    /** Nama yang mudah dikenali dari objeknya, atau dari salinan datanya bila objek sudah dihapus (judul konten disimpan per bahasa, ambil yang pertama). */
    private function subjectName(Activity $activity): ?string
    {
        $snapshot = (array) ($activity->properties?->get('attributes') ?? $activity->properties?->get('old') ?? []);
        foreach (['name', 'title', 'dispatch_no', 'voucher_no'] as $field) {
            $value = $activity->subject?->getAttribute($field) ?? $snapshot[$field] ?? null;
            $value = is_array($value) ? ($value['id'] ?? reset($value)) : $value;
            if (filled($value)) {
                return (string) $value;
            }
        }

        return null;
    }

    /**
     * Ringkasan isi perubahan: "kolom: lama → baru" per baris.
     *
     * @return list<string>
     */
    private function changes(Activity $activity): array
    {
        $properties = $activity->properties ?? collect();
        $new = (array) $properties->get('attributes', []);
        $old = (array) $properties->get('old', []);
        if ($new === [] && $old !== []) {
            [$new, $old] = [$old, []]; // event hapus: spatie menyimpan salinan datanya hanya di "old"
        }
        $label = fn (string $key): string => self::COLUMNS[$key] ?? str_replace('_', ' ', $key);
        $show = fn (mixed $v): string => Str::limit(is_scalar($v) ? (string) $v : (string) json_encode($v, JSON_UNESCAPED_UNICODE), 80);

        if ($new) {
            return array_map(fn ($key, $value) => array_key_exists($key, $old) ? "{$label($key)}: {$show($old[$key])} → {$show($value)}" : "{$label($key)}: {$show($value)}", array_keys($new), $new);
        }

        // Peran/izin sudah tertulis lengkap di keterangannya.
        $extra = $activity->log_name === 'akses' ? [] : $properties->except(['attributes', 'old'])->all();

        return array_map(fn ($key, $value) => $label((string) $key).': '.(is_array($value) ? implode(', ', $value) : $show($value)), array_keys($extra), $extra);
    }
}
