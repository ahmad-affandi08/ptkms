<?php

namespace App\Console\Commands;

use App\Domain\Accounting\Models\FinanceVoucher;
use App\Domain\FieldService\Models\PartnerLocation;
use App\Domain\FieldService\Models\ServiceReport;
use App\Models\User;
use App\Support\Access;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;

/**
 * Memindahkan data aplikasi Service Report lama (Go + MySQL `service_reports`) ke sistem ini.
 * Bisa diulang: pengguna dikenali lewat email, laporan lewat no. dispatch, voucher lewat no. voucher; yang sudah ada dilewati.
 * File asli di folder uploads tidak pernah dipindah atau dihapus, hanya disalin.
 */
class ImportLegacyData extends Command
{
    protected $signature = 'legacy:import
        {--connection=legacy : Nama koneksi database lama (dibuat otomatis dari --database bila belum ada)}
        {--database= : Nama database lama, mis. service_reports}
        {--host= : Host MySQL lama (default sama dengan aplikasi ini)}
        {--username= : User MySQL lama (default sama dengan aplikasi ini)}
        {--password= : Password MySQL lama (default sama dengan aplikasi ini)}
        {--uploads= : Folder uploads salinan dari server lama}
        {--dry-run : Hitung dan periksa saja, tidak menyimpan apa pun}';

    protected $description = 'Impor pengguna, laporan servis dan voucher finance dari database aplikasi Service Report lama';

    /** role_id lama -> peran baru. */
    private const ROLES = [
        1 => [Access::DIREKTUR], 2 => [Access::ADMIN_OPERASIONAL], 3 => [Access::TEKNISI],
        4 => [Access::KEUANGAN], 5 => [Access::KEUANGAN, Access::MANAJER], 6 => [Access::DIREKTUR],
    ];

    private const VOUCHER_STATUS = ['DRAFT' => 'draft', 'SUBMITTED' => 'submitted', 'REVIEWED' => 'submitted', 'APPROVED' => 'approved', 'REJECTED' => 'rejected', 'SIGNED' => 'signed'];

    private Connection $legacy;

    private ?string $uploads = null;

    private bool $dryRun = false;

    /** @var array<int, int> id pengguna lama => id baru */
    private array $users = [];

    /** @var array<string, int> */
    private array $count = [];

    /** @var list<string> */
    private array $warnings = [];

    public function handle(): int
    {
        $this->dryRun = (bool) $this->option('dry-run');
        $this->uploads = $this->option('uploads') ? rtrim((string) $this->option('uploads'), '/') : null;

        if ($this->uploads !== null && ! is_dir($this->uploads)) {
            $this->error("Folder uploads tidak ditemukan: {$this->uploads}");

            return self::FAILURE;
        }

        try {
            $this->legacy = $this->connect();
            $this->legacy->getPdo();
        } catch (Throwable $e) {
            $this->error('Tidak bisa terhubung ke database lama: '.$e->getMessage());

            return self::FAILURE;
        }

        if (! $this->dryRun && $this->input->isInteractive() && ! $this->confirm('Impor data ke sistem baru sekarang?')) {
            return self::SUCCESS;
        }

        // Impor massal bukan perubahan oleh pengguna; jangan membanjiri log audit.
        activity()->disableLogging();
        DB::beginTransaction();
        try {
            Access::sync();
            $this->importUsers();
            $this->importReports();
            $this->importVouchers();
            $this->importPartners();
            $this->dryRun ? DB::rollBack() : DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            $this->error('Impor dibatalkan, tidak ada data yang tersimpan: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            activity()->enableLogging();
        }

        $this->summary();

        return self::SUCCESS;
    }

    private function connect(): Connection
    {
        $name = (string) $this->option('connection');

        if ($database = $this->option('database')) {
            $overrides = array_filter(['database' => $database, 'host' => $this->option('host'), 'username' => $this->option('username'), 'password' => $this->option('password')], fn ($v) => $v !== null);
            config(["database.connections.$name" => [...config('database.connections.mysql'), ...$overrides]]);
            DB::purge($name);
        }

        return DB::connection($name);
    }

    // --- Pengguna ------------------------------------------------------------------------------------------------

    private function importUsers(): void
    {
        foreach ($this->legacy->table('users')->orderBy('id')->cursor() as $row) {
            $email = Str::lower(trim((string) $row->email));
            $role = self::ROLES[(int) $row->role_id] ?? null;

            if ($existing = User::where('email', $email)->first()) {
                $this->users[(int) $row->id] = $existing->id;
                $this->bump('users_existing');
                $role && ! $existing->hasAllRoles($role) && $this->warn_("Pengguna $email sudah ada di sistem baru dengan peran '{$existing->getRoleNames()->implode(', ')}'; peran lama '".implode(', ', $role)."' tidak dipakai.");

                continue;
            }
            if (! $role) {
                $this->warn_("Pengguna $email dilewati: role_id {$row->role_id} tidak dikenal.");

                continue;
            }

            // Lewat query builder: cast `hashed` di model akan meng-hash ulang hash bcrypt lama yang biayanya berbeda,
            // sehingga password tidak bisa dipakai login. Go menulis $2a$, PHP mengenali $2y$ (algoritma sama).
            $this->users[(int) $row->id] = DB::table('users')->insertGetId([
                'name' => $row->full_name, 'email' => $email,
                'password' => $this->bcrypt((string) $row->password_hash),
                'is_active' => $row->status === 'active', 'created_at' => $row->created_at ?? now(), 'updated_at' => $row->updated_at ?? now(),
            ]);
            User::find($this->users[(int) $row->id])->assignRole($role);
            $this->bump('users');
        }
    }

    // --- Laporan servis ------------------------------------------------------------------------------------------

    private function importReports(): void
    {
        foreach ($this->legacy->table('service_reports')->orderBy('id')->cursor() as $row) {
            $form = $this->json($row->form_payload);
            $tech = $this->json($row->teknisi_payload);
            // Isian teknisi menimpa isian admin hanya bila terisi, seperti form lama.
            $p = array_replace($form, array_filter($tech, fn ($v) => $v !== null && $v !== '' && $v !== []));

            if ($existing = ServiceReport::where('dispatch_no', $row->dispatch_no)->first()) {
                $this->bump('reports_skipped');
                $this->backfill($existing, $p);

                continue;
            }

            $report = ServiceReport::create([
                'dispatch_no' => $row->dispatch_no,
                'created_by' => $this->users[(int) $row->admin_id] ?? null,
                'technician_id' => $row->teknisi_id ? ($this->users[(int) $row->teknisi_id] ?? null) : null,
                'customer_name' => $row->customer_name ?: ($p['customerName'] ?? '-'),
                'customer_address' => $row->customer_address ?: ($p['address'] ?? null),
                'customer_phone' => ($p['phone'] ?? null) ?: $row->customer_contact,
                'device_name' => $row->device_name ?: '-',
                'serial_number' => $row->serial_number,
                'device_location' => $row->device_location,
                'complaint' => $row->complaint ?: ($p['problemDescription'] ?? '-'),
                'action_taken' => $row->action_taken,
                'status' => $row->status,
                'opened_at' => $row->opened_at,
                'completed_at' => $row->completed_at,
                'details' => $this->details($p, $form, $tech),
                'created_at' => $row->opened_at,
                'updated_at' => $row->updated_at,
            ]);
            $this->bump('reports');

            foreach ($this->legacy->table('status_logs')->where('report_id', $row->id)->orderBy('id')->get() as $log) {
                $report->logs()->create([
                    'user_id' => $this->users[(int) $log->changed_by] ?? null, 'from_status' => $log->from, 'to_status' => $log->to,
                    'note' => $log->note, 'created_at' => $log->created_at,
                ]);
                $this->bump('report_logs');
            }

            $this->importReportFiles($report, (int) $row->id, $p);
        }
    }

    /**
     * Isian form lama (camelCase) -> kolom `details` baru (snake_case). Isian asli disimpan utuh di `details.legacy`
     * (tanpa data URL besar) supaya tidak ada yang hilang bila pemetaan ada yang kurang pas.
     *
     * @param  array<string, mixed>  $p
     * @param  array<string, mixed>  $form
     * @param  array<string, mixed>  $tech
     * @return array<string, mixed>
     */
    private function details(array $p, array $form, array $tech): array
    {
        $jobKeys = array_flip(array_map('strtolower', ServiceReport::JOB_TYPES));
        $rows = fn (string $key, array $map) => array_map(
            fn ($r) => collect($map)->mapWithKeys(fn ($new, $old) => [$new => $this->clean($r[$old] ?? null)])->all(),
            array_values(array_filter((array) ($p[$key] ?? []), 'is_array')),
        );

        $details = [
            'customer_person' => $p['customerPerson'] ?? null, 'department' => $p['department'] ?? null, 'email' => $p['email'] ?? null,
            'fse_name' => $this->clean($p['fseName'] ?? null), 'notif_open' => $this->date($p['notifOpen'] ?? null),
            'equipment_status' => $p['equipmentStatus'] ?? null,
            'job_info' => array_map(fn ($l) => $jobKeys[strtolower((string) $l)] ?? $l, (array) ($p['jobInfo'] ?? [])),
            'job_other_note' => $p['jobOtherNote'] ?? null,
            'device_rows' => array_map(fn ($r) => [...$r, 'work_start' => $this->time($r['work_start']), 'work_finish' => $this->time($r['work_finish'])],
                $rows('deviceRows', ['description' => 'description', 'serialNo' => 'serial_no', 'swVersion' => 'sw_version', 'location' => 'location', 'workStart' => 'work_start', 'workFinish' => 'work_finish'])),
            'tools' => $rows('tools', ['code' => 'code', 'description' => 'description', 'usableLimit' => 'usable_limit']),
            'spareparts' => $rows('spareparts', ['qty' => 'qty', 'partNo' => 'part_no', 'description' => 'description', 'status' => 'status']),
            'service_description' => $p['serviceDescription'] ?? null, 'conclusion' => $p['conclusion'] ?? null,
            'recommendation' => $p['recommendation'] ?? null, 'changed_note' => $p['changedNote'] ?? null,
            'carried_by' => $p['carriedBy'] ?? null, 'carried_date' => $this->date($p['carriedDate'] ?? null),
            'approved_by' => $p['approvedBy'] ?? null, 'approved_date' => $this->date($p['approvedDate'] ?? null),
            'carried_signature' => $this->png($p['carriedSignature'] ?? null), 'approved_signature' => $this->png($p['approvedSignature'] ?? null),
            // Tanggal dan jam perjalanan lama terpisah (travelStart + travelStartTime); digabung bila bentuknya jelas.
            'travel_start' => $this->dateTime($p['travelStart'] ?? null, $p['travelStartTime'] ?? null),
            'travel_finish' => $this->dateTime($p['travelFinish'] ?? null, $p['travelFinishTime'] ?? null),
            'return_start' => $this->dateTime($p['returnStart'] ?? null, null),
            'return_finish' => $this->dateTime($p['returnFinish'] ?? null, null),
            'waiting_start' => $this->dateTime($p['waitingStart'] ?? null, null),
            'waiting_finish' => $this->dateTime($p['waitingFinish'] ?? null, null),
            'legacy' => ['form' => $this->omitBlobs($form), 'technician' => $this->omitBlobs($tech)],
        ];

        return array_filter($details, fn ($v) => $v !== null && $v !== '' && $v !== []);
    }

    /**
     * Laporan yang sudah diimpor sebelum FSE Name dan Notif Open ada: lengkapi dua isian itu saja, hanya yang masih kosong.
     * updated_at tidak disentuh supaya urutan "Laporan terbaru" tidak berubah.
     *
     * @param  array<string, mixed>  $p
     */
    private function backfill(ServiceReport $report, array $p): void
    {
        $details = $report->details ?? [];
        $missing = array_filter(
            ['fse_name' => $this->clean($p['fseName'] ?? null), 'notif_open' => $this->date($p['notifOpen'] ?? null)],
            fn ($value, $key) => $value !== null && blank($details[$key] ?? null),
            ARRAY_FILTER_USE_BOTH,
        );
        if (! $missing) {
            return;
        }

        $report->timestamps = false;
        $report->update(['details' => [...$details, ...$missing]]);
        $this->bump('reports_backfilled');
    }

    /** @param array<string, mixed> $p */
    private function importReportFiles(ServiceReport $report, int $legacyId, array $p): void
    {
        $seen = [];
        $add = function (string $collection, mixed $source, ?string $name = null) use ($report, &$seen) {
            $source = is_string($source) ? trim($source) : '';
            if ($source === '' || isset($seen[$collection.$source])) {
                return;
            }
            $seen[$collection.$source] = true;
            $this->attach($report, $collection, $source, $name);
        };

        foreach (['before' => ['beforeImage', 'beforeEvidence'], 'after' => ['afterImage', 'afterEvidence'], 'problem' => ['problemPhotos']] as $collection => $keys) {
            foreach ($keys as $key) {
                foreach ((array) ($p[$key] ?? []) as $value) {
                    $add($collection, $value);
                }
            }
        }
        foreach ($this->legacy->table('report_photos')->where('report_id', $legacyId)->get() as $photo) {
            $add(['before' => 'before', 'after' => 'after'][$photo->type] ?? 'problem', $photo->file_path);
        }
        foreach ($this->legacy->table('report_attachments')->where('report_id', $legacyId)->get() as $att) {
            $add('attachments', $att->file_path, $att->file_name);
        }
    }

    // --- Voucher finance -----------------------------------------------------------------------------------------

    private function importVouchers(): void
    {
        foreach ($this->legacy->table('finance_activities')->orderBy('id')->cursor() as $row) {
            if (FinanceVoucher::where('voucher_no', $row->voucher_no)->exists()) {
                $this->bump('vouchers_skipped');

                continue;
            }
            $maker = $this->users[(int) $row->maker_id] ?? null;
            if (! $maker) {
                $this->warn_("Voucher {$row->voucher_no} dilewati: pembuatnya (user lama #{$row->maker_id}) tidak ada.");

                continue;
            }

            $voucher = FinanceVoucher::create([
                'voucher_no' => $row->voucher_no, 'status' => self::VOUCHER_STATUS[strtoupper((string) $row->status)] ?? 'draft',
                'maker_id' => $maker, 'checker_id' => $this->users[(int) $row->checker_id] ?? null, 'signer_id' => $this->users[(int) $row->signer_id] ?? null,
                'pay_to' => $row->pay_to, 'voucher_date' => substr((string) $row->created_at, 0, 10),
                'amount_in_words' => $row->amount_in_words, 'bank_name' => $row->bank_name, 'note' => $row->note,
                'submitted_at' => $row->submitted_at, 'reviewed_at' => $row->reviewed_at, 'approved_at' => $row->approved_at,
                'rejected_at' => $row->rejected_at, 'signed_at' => $row->signed_at, 'created_at' => $row->created_at,
            ]);
            $this->bump('vouchers');

            foreach ($this->legacy->table('finance_activity_items')->where('activity_id', $row->id)->orderBy('id')->get() as $item) {
                $voucher->items()->create(['acc_no' => $item->acc_no, 'account_name' => $item->account_name, 'description' => $item->description, 'amount' => $item->amount]);
            }
            // Total baru selalu = jumlah item; selisih dengan total lama dilaporkan untuk ditinjau.
            if (abs((float) $voucher->fresh()->total_amount - (float) $row->total_amount) > 0.001) {
                $this->warn_("Voucher {$row->voucher_no}: total lama {$row->total_amount} berbeda dengan jumlah item {$voucher->fresh()->total_amount}; dipakai jumlah item.");
            }

            foreach ($this->legacy->table('finance_activity_logs')->where('activity_id', $row->id)->orderBy('id')->get() as $log) {
                $action = strtolower((string) $log->action);
                $voucher->logs()->create([
                    'user_id' => $this->users[(int) $log->actor_id] ?? $maker, 'action' => str_starts_with($action, 'upload') ? 'upload' : substr($action, 0, 16),
                    'from_status' => $log->from_status ? (self::VOUCHER_STATUS[strtoupper($log->from_status)] ?? null) : null,
                    'to_status' => self::VOUCHER_STATUS[strtoupper((string) $log->to_status)] ?? 'draft', 'note' => $log->note, 'created_at' => $log->created_at,
                ]);
            }

            $this->attach($voucher, 'processed', $row->processed_qr_file);
            $this->attach($voucher, 'approved', $row->approved_qr_file);
            $this->attach($voucher, 'received', $row->received_qr_file ?: $row->qr_file);

            // Item dan log menyentuh updated_at; kembalikan ke nilai lama.
            DB::table('finance_vouchers')->where('id', $voucher->id)->update(['updated_at' => $row->updated_at]);
        }
    }

    // --- Mitra rumah sakit (peta) -----------------------------------------------------------------------------------

    private function importPartners(): void
    {
        foreach ($this->legacy->table('partner_locations')->orderBy('id')->cursor() as $row) {
            $exists = PartnerLocation::where('province_code', $row->province_code)->where('hospital_name', $row->hospital_name)->exists();
            if ($exists) {
                $this->bump('partners_skipped');

                continue;
            }
            // province_name dinormalkan model dari kode provinsi (nama lama berbahasa Inggris).
            PartnerLocation::create([
                'province_code' => $row->province_code, 'province_name' => $row->province_name, 'hospital_name' => $row->hospital_name,
                'address' => $row->address, 'maintenance_count' => (int) $row->maintenance_count,
            ]);
            $this->bump('partners');
        }
    }

    // --- File ----------------------------------------------------------------------------------------------------

    /** Salin file (path lama, URL /uploads/..., atau data URL) ke media library; hilang/tak terbaca hanya jadi peringatan. */
    private function attach(ServiceReport|FinanceVoucher $model, string $collection, ?string $source, ?string $name = null): void
    {
        if (blank($source)) {
            return;
        }
        if (preg_match('#^https?://#i', $source)) {
            $this->warn_("{$this->label($model)}: foto berupa URL luar dilewati ($source).");

            return;
        }
        if ($this->dryRun) {
            $this->bump('files_planned');

            return;
        }

        try {
            if (str_starts_with($source, 'data:image/')) {
                $bytes = base64_decode((string) substr($source, (int) strpos($source, ',') + 1), true);
                $bytes === false && throw new \RuntimeException('data URL rusak');
                $model->addMediaFromString($bytes)->usingFileName(Str::random(12).'.'.(str_contains($source, 'png') ? 'png' : 'jpg'))->toMediaCollection($collection);
            } elseif ($path = $this->resolve($source)) {
                $adder = $model->addMedia($path)->preservingOriginal();
                // Media library mengganti spasi di nama file; nama aslinya tetap disimpan sebagai nama tampilan.
                $name && $adder->usingFileName($name)->usingName(pathinfo($name, PATHINFO_FILENAME));
                $adder->toMediaCollection($collection);
            } else {
                $this->warn_("{$this->label($model)}: file tidak ditemukan di folder uploads ($source).");

                return;
            }
            $this->bump('files');
        } catch (Throwable $e) {
            $this->warn_("{$this->label($model)}: gagal menyalin $source ({$e->getMessage()}).");
        }
    }

    /** Path lama bisa "/uploads/images/5/x.png" atau path server seperti "/root/ServiceReport/backend/uploads/attachments/5/x.pdf". */
    private function resolve(string $source): ?string
    {
        if ($this->uploads === null) {
            return null;
        }
        $relative = str_contains($source, 'uploads/') ? substr($source, (int) strrpos($source, 'uploads/') + 8) : ltrim($source, '/');
        $path = $this->uploads.'/'.ltrim($relative, '/');

        return is_file($path) ? $path : null;
    }

    private function label(ServiceReport|FinanceVoucher $model): string
    {
        return $model instanceof ServiceReport ? "Laporan {$model->dispatch_no}" : "Voucher {$model->voucher_no}";
    }

    // --- Pembantu ------------------------------------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function json(mixed $value): array
    {
        $decoded = is_string($value) && $value !== '' ? json_decode($value, true) : null;

        return is_array($decoded) ? $decoded : [];
    }

    private function clean(mixed $value): ?string
    {
        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }

    private function time(?string $value): ?string
    {
        return $value && preg_match('/^(\d{1,2}):(\d{2})/', $value, $m) ? sprintf('%02d:%s:00', $m[1], $m[2]) : null;
    }

    private function date(mixed $value): ?string
    {
        $time = is_string($value) ? strtotime($value) : false;

        return $time ? date('Y-m-d', $time) : null;
    }

    private function dateTime(mixed $date, mixed $time): ?string
    {
        if (! is_string($date) || ! preg_match('/^\d{4}-\d{2}-\d{2}/', $date)) {
            return null;
        }
        $hasTime = (bool) preg_match('/\d{2}:\d{2}/', $date);
        $stamp = strtotime($hasTime ? $date : trim($date.' '.(is_string($time) ? $time : '')));

        return $stamp ? date('Y-m-d H:i:s', $stamp) : null;
    }

    /** Awalan $2a$ (Go) -> $2y$ (PHP): algoritma sama. Tanpa preg_replace: '$2' di string pengganti dibaca sebagai rujukan balik. */
    private function bcrypt(string $hash): string
    {
        return str_starts_with($hash, '$2a$') ? '$2y$'.substr($hash, 4) : $hash;
    }

    /** Form baru hanya menerima PNG; gambar lain dikonversi. */
    private function png(mixed $value): ?string
    {
        if (! is_string($value) || ! str_starts_with($value, 'data:image/')) {
            return null;
        }
        if (str_starts_with($value, 'data:image/png;base64,')) {
            return $value;
        }
        $image = @imagecreatefromstring((string) base64_decode(substr($value, (int) strpos($value, ',') + 1)));
        if (! $image) {
            return null;
        }
        ob_start();
        imagepng($image);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    /** @return mixed data URL diganti penanda supaya JSON arsip tidak membengkak */
    private function omitBlobs(mixed $value): mixed
    {
        return is_array($value) ? array_map(fn ($v) => $this->omitBlobs($v), $value)
            : (is_string($value) && str_starts_with($value, 'data:') ? '[data-url dihilangkan]' : $value);
    }

    private function bump(string $key): void
    {
        $this->count[$key] = ($this->count[$key] ?? 0) + 1;
    }

    private function warn_(string $message): void
    {
        $this->warnings[] = $message;
    }

    private function summary(): void
    {
        $this->newLine();
        $this->info($this->dryRun ? 'SIMULASI (dry-run): tidak ada yang disimpan.' : 'Impor selesai.');
        $labels = [
            'users' => 'Pengguna baru', 'users_existing' => 'Pengguna sudah ada (dipakai ulang)', 'reports' => 'Laporan servis diimpor', 'reports_skipped' => 'Laporan sudah ada (dilewati)', 'reports_backfilled' => 'Laporan lama dilengkapi (FSE Name / Notif Open)',
            'report_logs' => 'Riwayat status laporan', 'vouchers' => 'Voucher diimpor', 'vouchers_skipped' => 'Voucher sudah ada (dilewati)',
            'partners' => 'Mitra rumah sakit diimpor', 'partners_skipped' => 'Mitra sudah ada (dilewati)', 'files' => 'File disalin', 'files_planned' => 'File yang akan disalin',
        ];
        $this->table(['Item', 'Jumlah'], collect($labels)->map(fn ($label, $key) => [$label, $this->count[$key] ?? 0])->values()->all());

        if ($this->warnings) {
            $this->warn(count($this->warnings).' peringatan:');
            foreach (array_slice($this->warnings, 0, 50) as $w) {
                $this->line(" - $w");
            }
            count($this->warnings) > 50 && $this->line(' ... dan '.(count($this->warnings) - 50).' lainnya.');
        }
    }
}
