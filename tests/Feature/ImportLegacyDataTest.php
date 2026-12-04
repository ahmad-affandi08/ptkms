<?php

namespace Tests\Feature;

use App\Domain\Accounting\Models\FinanceVoucher;
use App\Domain\FieldService\Models\PartnerLocation;
use App\Domain\FieldService\Models\ServiceReport;
use App\Models\User;
use App\Support\Access;
use Illuminate\Database\Connection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/**
 * Basis data lama ditiru dengan skema GORM aplikasi Go asli, di database tes yang sama lewat koneksi `legacy`
 * ber-prefix `legacy_` (user MySQL aplikasi tidak boleh membuat database baru).
 */
class ImportLegacyDataTest extends TestCase
{
    use RefreshDatabase;

    private const TABLES = ['users', 'service_reports', 'report_photos', 'report_attachments', 'status_logs', 'finance_activities', 'finance_activity_items', 'finance_activity_logs', 'partner_locations'];

    private Connection $legacy;

    private string $uploads;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['database.connections.legacy' => [...config('database.connections.mysql'), 'prefix' => 'legacy_']]);
        $this->legacy = DB::connection('legacy');
        $this->dropLegacyTables();
        $this->createLegacySchema();
        $this->uploads = sys_get_temp_dir().'/legacy-uploads-'.uniqid();
        File::makeDirectory($this->uploads.'/images/1/draft', 0777, true);
        File::makeDirectory($this->uploads.'/attachments/1', 0777, true);
        File::makeDirectory($this->uploads.'/finance/1', 0777, true);
        $this->seedLegacyData();
    }

    protected function tearDown(): void
    {
        $this->dropLegacyTables();
        File::deleteDirectory($this->uploads);
        parent::tearDown();
    }

    private function dropLegacyTables(): void
    {
        foreach (array_reverse(self::TABLES) as $table) {
            $this->legacy->getSchemaBuilder()->dropIfExists($table);
        }
    }

    private function createLegacySchema(): void
    {
        $s = $this->legacy->getSchemaBuilder();
        $s->create('users', function (Blueprint $t) {
            $t->id();
            $t->unsignedTinyInteger('role_id');
            $t->unsignedBigInteger('parent_id')->nullable();
            $t->string('full_name', 120);
            $t->string('email', 120);
            $t->string('password_hash');
            $t->string('status', 16)->default('active');
            $t->dateTime('last_login_at')->nullable();
            $t->dateTime('created_at')->nullable();
            $t->dateTime('updated_at')->nullable();
        });
        $s->create('service_reports', function (Blueprint $t) {
            $t->id();
            $t->string('dispatch_no', 32);
            $t->unsignedBigInteger('admin_id');
            $t->unsignedBigInteger('teknisi_id')->nullable();
            $t->string('customer_name', 120)->nullable();
            $t->string('customer_address')->nullable();
            $t->string('customer_contact', 120)->nullable();
            $t->string('device_name', 100)->nullable();
            $t->string('serial_number', 100)->nullable();
            $t->string('device_location', 120)->nullable();
            $t->text('complaint')->nullable();
            $t->text('action_taken')->nullable();
            $t->string('status', 16)->default('open');
            $t->dateTime('opened_at');
            $t->dateTime('updated_at');
            $t->dateTime('completed_at')->nullable();
            $t->json('form_payload')->nullable();
            $t->json('teknisi_payload')->nullable();
        });
        $s->create('report_photos', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('report_id');
            $t->string('type', 16)->default('other');
            $t->string('file_path');
            $t->dateTime('created_at');
        });
        $s->create('report_attachments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('report_id');
            $t->string('file_path');
            $t->string('file_name');
            $t->string('content_type', 120)->nullable();
            $t->bigInteger('size')->default(0);
            $t->dateTime('created_at');
        });
        $s->create('status_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('report_id');
            $t->unsignedBigInteger('changed_by');
            $t->string('from', 32)->nullable();
            $t->string('to', 32)->nullable();
            $t->text('note')->nullable();
            $t->dateTime('created_at');
        });
        $s->create('finance_activities', function (Blueprint $t) {
            $t->id();
            $t->string('voucher_no', 64);
            $t->string('status', 16)->default('DRAFT');
            $t->unsignedBigInteger('maker_id');
            $t->unsignedBigInteger('checker_id')->nullable();
            $t->unsignedBigInteger('signer_id')->nullable();
            $t->string('pay_to', 160);
            $t->double('total_amount');
            $t->string('amount_in_words')->nullable();
            $t->string('bank_name', 120)->nullable();
            $t->string('bank_account', 120)->nullable();
            $t->text('note')->nullable();
            $t->string('processed_qr_file')->nullable();
            $t->string('approved_qr_file')->nullable();
            $t->string('received_qr_file')->nullable();
            $t->string('qr_file')->nullable();
            foreach (['submitted_at', 'reviewed_at', 'approved_at', 'rejected_at', 'signed_at'] as $c) {
                $t->dateTime($c)->nullable();
            }
            $t->dateTime('created_at');
            $t->dateTime('updated_at');
        });
        $s->create('finance_activity_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('activity_id');
            $t->string('acc_no', 32);
            $t->string('account_name', 160);
            $t->string('description')->nullable();
            $t->double('amount');
            $t->dateTime('created_at');
        });
        $s->create('partner_locations', function (Blueprint $t) {
            $t->id();
            $t->string('province_code', 10);
            $t->string('province_name', 120);
            $t->string('hospital_name', 150);
            $t->string('address');
            $t->integer('maintenance_count')->default(0);
            $t->dateTime('created_at')->nullable();
            $t->dateTime('updated_at')->nullable();
        });
        $s->create('finance_activity_logs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('activity_id');
            $t->unsignedBigInteger('actor_id');
            $t->string('action', 32);
            $t->string('from_status', 32)->nullable();
            $t->string('to_status', 32)->nullable();
            $t->text('note')->nullable();
            $t->dateTime('created_at');
        });
    }

    private function jpeg(string $relative): void
    {
        $im = imagecreatetruecolor(40, 30);
        imagejpeg($im, $this->uploads.'/'.$relative);
    }

    private function seedLegacyData(): void
    {
        // Go (bcrypt) menulis $2a$ dengan biaya 10; Laravel memakai $2y$ dan biaya 12.
        $hash = '$2a$'.substr(password_hash('legacy-pass-1', PASSWORD_BCRYPT, ['cost' => 10]), 4);
        $names = [1 => 'Master', 2 => 'Admin Servis', 3 => 'Teknisi Lama', 4 => 'Maker', 5 => 'Checker', 6 => 'Signer'];
        foreach ($names as $id => $name) {
            $this->legacy->table('users')->insert([
                'id' => $id, 'role_id' => $id, 'full_name' => $name, 'email' => 'Legacy'.$id.'@Example.test', 'password_hash' => $hash,
                'status' => $id === 3 ? 'inactive' : 'active', 'created_at' => '2025-01-01 08:00:00', 'updated_at' => '2025-01-01 08:00:00',
            ]);
        }

        foreach (['images/1/draft/before-aa.jpg', 'images/1/draft/before-bb.jpg', 'images/1/draft/after-aa.jpg', 'images/1/draft/problem-aa.jpg'] as $f) {
            $this->jpeg($f);
        }
        file_put_contents($this->uploads.'/attachments/1/lampiran-xyz.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
        $signature = 'data:image/jpeg;base64,'.base64_encode((function () {
            ob_start();
            imagejpeg(imagecreatetruecolor(20, 10));

            return ob_get_clean();
        })());

        $form = ['customerName' => 'RS Lama', 'customerPerson' => 'dr. Lama', 'department' => 'ICU', 'phone' => '+62811', 'email' => 'icu@lama.test',
            'jobInfo' => ['Repair', 'PPM/Maintenance', 'Test & Comm.'], 'equipmentStatus' => 'Warranty', 'problemDescription' => 'Mati total',
            'fseName' => 'Teknisi Lama', 'notifOpen' => '2025-03-01'];
        $tech = ['deviceRows' => [['description' => 'Monitor', 'serialNo' => 'SN9', 'swVersion' => '1.2', 'location' => 'ICU', 'workStart' => '09:05', 'workFinish' => '11:35']],
            'tools' => [['code' => 'T1', 'description' => 'Multimeter', 'usableLimit' => '2027']], 'spareparts' => [['qty' => '2', 'partNo' => 'P1', 'description' => 'Fan', 'status' => 'Implemented']],
            'serviceDescription' => 'PSU rusak', 'conclusion' => 'Diganti', 'recommendation' => 'PPM berkala', 'carriedBy' => 'Teknisi Lama', 'carriedDate' => '2025-03-02',
            'approvedBy' => 'dr. Lama', 'approvedDate' => '2025-03-02', 'carriedSignature' => $signature, 'approvedSignature' => $signature,
            'travelStart' => '2025-03-02', 'travelStartTime' => '07:30', 'travelFinish' => '2025-03-02', 'travelFinishTime' => '08:45',
            'beforeImage' => '/uploads/images/1/draft/before-aa.jpg', 'beforeEvidence' => ['/uploads/images/1/draft/before-aa.jpg', '/uploads/images/1/draft/before-bb.jpg'],
            'afterImage' => '/uploads/images/1/draft/after-aa.jpg', 'afterEvidence' => [], 'problemPhotos' => ['/uploads/images/1/draft/problem-aa.jpg', '/uploads/images/1/draft/hilang.jpg']];

        $this->legacy->table('service_reports')->insert([
            'id' => 1, 'dispatch_no' => '20250301-101010-123', 'admin_id' => 2, 'teknisi_id' => 3, 'customer_name' => 'RS Lama', 'customer_address' => 'Jl. Lama 1',
            'customer_contact' => '0811000', 'device_name' => 'Patient Monitor', 'serial_number' => 'SN9', 'device_location' => 'ICU', 'complaint' => 'Mati total',
            'action_taken' => 'PSU diganti', 'status' => 'done', 'opened_at' => '2025-03-01 10:10:10', 'updated_at' => '2025-03-02 12:00:00', 'completed_at' => '2025-03-02 12:00:00',
            'form_payload' => json_encode($form), 'teknisi_payload' => json_encode($tech),
        ]);
        $this->legacy->table('report_attachments')->insert([
            'report_id' => 1, 'file_path' => '/root/ServiceReport/backend/uploads/attachments/1/lampiran-xyz.pdf', 'file_name' => 'Laporan Vendor.pdf',
            'content_type' => 'application/pdf', 'size' => 50, 'created_at' => '2025-03-02 11:00:00',
        ]);
        $this->legacy->table('status_logs')->insert([
            ['report_id' => 1, 'changed_by' => 2, 'from' => 'open', 'to' => 'progress', 'note' => 'Assigned technician', 'created_at' => '2025-03-01 10:20:00'],
            ['report_id' => 1, 'changed_by' => 3, 'from' => 'progress', 'to' => 'done', 'note' => 'Summary: PSU', 'created_at' => '2025-03-02 12:00:00'],
        ]);

        file_put_contents($this->uploads.'/finance/1/qr-1-111.png', 'PNGDATA');
        $this->legacy->table('finance_activities')->insert(
            ['id' => 1, 'voucher_no' => 'VCH-LAMA-1', 'status' => 'SIGNED', 'maker_id' => 4, 'checker_id' => 5, 'signer_id' => 6, 'pay_to' => 'PT Pemasok', 'total_amount' => 999,
                'amount_in_words' => 'Seribu', 'bank_name' => 'BCA', 'bank_account' => '123', 'note' => 'n', 'received_qr_file' => '/uploads/finance/1/qr-1-111.png',
                'submitted_at' => '2025-02-01 09:00:00', 'approved_at' => '2025-02-02 09:00:00', 'signed_at' => '2025-02-03 09:00:00', 'created_at' => '2025-02-01 08:00:00', 'updated_at' => '2025-02-03 09:00:00'],
        );
        $this->legacy->table('finance_activities')->insert(
            ['id' => 2, 'voucher_no' => 'VCH-LAMA-2', 'status' => 'REJECTED', 'maker_id' => 4, 'checker_id' => 5, 'pay_to' => 'PT Lain', 'total_amount' => 500,
                'rejected_at' => '2025-02-05 09:00:00', 'created_at' => '2025-02-04 08:00:00', 'updated_at' => '2025-02-05 09:00:00'],
        );
        $this->legacy->table('finance_activity_items')->insert([
            ['activity_id' => 1, 'acc_no' => '5-1', 'account_name' => 'Sparepart', 'description' => 'PSU', 'amount' => 600, 'created_at' => '2025-02-01 08:00:00'],
            ['activity_id' => 1, 'acc_no' => '5-2', 'account_name' => 'Ongkir', 'description' => null, 'amount' => 400, 'created_at' => '2025-02-01 08:00:00'],
            ['activity_id' => 2, 'acc_no' => '5-3', 'account_name' => 'Lain', 'description' => null, 'amount' => 500, 'created_at' => '2025-02-04 08:00:00'],
        ]);
        $this->legacy->table('partner_locations')->insert([
            ['province_code' => '18', 'province_name' => 'Lampung', 'hospital_name' => 'RS Contoh Lampung', 'address' => 'Jl. A 1', 'maintenance_count' => 6],
            ['province_code' => '35', 'province_name' => 'East Java', 'hospital_name' => 'RS Contoh Jatim', 'address' => 'Jl. B 2', 'maintenance_count' => 2],
        ]);
        $this->legacy->table('finance_activity_logs')->insert([
            ['activity_id' => 1, 'actor_id' => 4, 'action' => 'CREATE', 'from_status' => '', 'to_status' => 'DRAFT', 'created_at' => '2025-02-01 08:00:00'],
            ['activity_id' => 1, 'actor_id' => 4, 'action' => 'UPLOAD_PROCESSED_QR_FILE', 'from_status' => 'DRAFT', 'to_status' => 'DRAFT', 'created_at' => '2025-02-01 08:30:00'],
            ['activity_id' => 1, 'actor_id' => 6, 'action' => 'SIGN', 'from_status' => 'APPROVED', 'to_status' => 'SIGNED', 'created_at' => '2025-02-03 09:00:00'],
        ]);
    }

    private function runImport(string ...$extra): PendingCommand
    {
        return $this->artisan('legacy:import', ['--uploads' => $this->uploads, '--no-interaction' => true, ...array_fill_keys($extra, true)]);
    }

    public function test_users_keep_working_passwords_and_get_mapped_roles(): void
    {
        $existing = User::factory()->withRole(Access::SDM)->create(['email' => 'legacy3@example.test']);

        $this->runImport()->expectsOutputToContain('Pengguna legacy3@example.test sudah ada')->assertSuccessful();

        $roles = User::with('roles')->whereLike('email', 'legacy%@example.test')->orderBy('email')->get()
            ->mapWithKeys(fn (User $u) => [$u->email => $u->getRoleNames()->sort()->implode(', ')])->all();
        $this->assertSame([
            'legacy1@example.test' => 'Direktur', 'legacy2@example.test' => 'Admin Operasional', 'legacy3@example.test' => 'SDM',
            'legacy4@example.test' => 'Keuangan', 'legacy5@example.test' => 'Keuangan, Manajer', 'legacy6@example.test' => 'Direktur',
        ], $roles);

        $maker = User::where('email', 'legacy4@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('legacy-pass-1', $maker->password), 'password lama harus tetap bisa dipakai login');
        $this->assertTrue((bool) $maker->is_active);
        $this->assertSame(['SDM'], $existing->fresh()->getRoleNames()->all(), 'pengguna yang sudah ada tidak boleh diubah perannya');
    }

    public function test_report_is_mapped_with_files_logs_and_original_payload_kept(): void
    {
        $this->runImport()->assertSuccessful();

        $report = ServiceReport::where('dispatch_no', '20250301-101010-123')->firstOrFail();
        $this->assertSame('done', $report->status);
        $this->assertSame('legacy2@example.test', $report->creator->email);
        $this->assertSame('legacy3@example.test', $report->technician->email);
        $this->assertSame('+62811', $report->customer_phone);
        $this->assertSame('2025-03-02 12:00:00', $report->completed_at->format('Y-m-d H:i:s'));

        $d = $report->details;
        $this->assertSame(['repair', 'ppm', 'test_comm'], $d['job_info']);
        $this->assertEquals(['description' => 'Monitor', 'serial_no' => 'SN9', 'sw_version' => '1.2', 'location' => 'ICU', 'work_start' => '09:05:00', 'work_finish' => '11:35:00'], $d['device_rows'][0]);
        $this->assertSame('2027', $d['tools'][0]['usable_limit']);
        $this->assertSame('P1', $d['spareparts'][0]['part_no']);
        $this->assertSame('2025-03-02 07:30:00', $d['travel_start']);
        $this->assertSame('dr. Lama', $d['customer_person']);
        $this->assertSame('Teknisi Lama', $d['fse_name']);
        $this->assertSame('2025-03-01', $d['notif_open']);
        $this->assertStringStartsWith('data:image/png;base64,', $d['carried_signature'], 'tanda tangan JPEG dikonversi ke PNG');
        $this->assertStringNotContainsString('data:image', json_encode($d['legacy']), 'arsip tidak menyimpan data URL besar');
        $this->assertSame('Mati total', $d['legacy']['form']['problemDescription']);

        $this->assertCount(2, $report->getMedia('before'), 'foto yang sama di beforeImage dan beforeEvidence hanya diimpor sekali');
        $this->assertCount(1, $report->getMedia('after'));
        $this->assertCount(1, $report->getMedia('problem'), 'file yang hilang dilewati');
        $this->assertSame('Laporan Vendor', $report->getFirstMedia('attachments')->name);
        $this->assertSame('application/pdf', $report->getFirstMedia('attachments')->mime_type);
        $this->assertFileExists($this->uploads.'/attachments/1/lampiran-xyz.pdf', 'file sumber tidak boleh dipindah atau dihapus');
        $this->assertFileExists($this->uploads.'/images/1/draft/before-aa.jpg');

        $this->assertCount(2, $report->logs);
        $this->assertSame('legacy3@example.test', $report->logs()->first()->user->email);
    }

    public function test_vouchers_keep_status_people_items_logs_and_flag_total_mismatch(): void
    {
        $this->runImport()->expectsOutputToContain('VCH-LAMA-1: total lama 999')->assertSuccessful();

        $v = FinanceVoucher::where('voucher_no', 'VCH-LAMA-1')->firstOrFail();
        $this->assertSame('signed', $v->status);
        $this->assertSame('legacy4@example.test', $v->maker->email);
        $this->assertSame('legacy5@example.test', $v->checker->email);
        $this->assertSame('legacy6@example.test', $v->signer->email);
        $this->assertSame('1000.00', $v->total_amount, 'total mengikuti jumlah item');
        $this->assertSame('2025-02-01', $v->voucher_date->toDateString());
        $this->assertSame('2025-02-03 09:00:00', $v->updated_at->format('Y-m-d H:i:s'));
        $this->assertCount(2, $v->items);
        $this->assertSame(['sign', 'upload', 'create'], $v->logs->pluck('action')->all());
        $this->assertNotNull($v->getFirstMedia('received'));

        $this->assertSame('rejected', FinanceVoucher::where('voucher_no', 'VCH-LAMA-2')->value('status'));
    }

    public function test_partner_hospitals_are_imported_with_modern_province_names(): void
    {
        $this->runImport()->assertSuccessful();

        $rows = PartnerLocation::orderBy('province_code')->get(['province_code', 'province_name', 'hospital_name', 'maintenance_count'])->toArray();
        $this->assertSame([
            ['province_code' => '18', 'province_name' => 'Lampung', 'hospital_name' => 'RS Contoh Lampung', 'maintenance_count' => 6],
            ['province_code' => '35', 'province_name' => 'Jawa Timur', 'hospital_name' => 'RS Contoh Jatim', 'maintenance_count' => 2],
        ], $rows);
    }

    public function test_reports_imported_earlier_get_fse_name_and_notif_open_without_other_changes(): void
    {
        $this->runImport()->assertSuccessful();
        $report = ServiceReport::where('dispatch_no', '20250301-101010-123')->firstOrFail();

        // Meniru laporan yang diimpor sebelum kedua isian itu ada.
        $details = $report->details;
        unset($details['fse_name'], $details['notif_open']);
        DB::table('service_reports')->where('id', $report->id)->update(['details' => json_encode($details), 'updated_at' => '2025-04-01 10:00:00']);

        $this->runImport()->expectsOutputToContain('Laporan lama dilengkapi')->assertSuccessful();

        $after = $report->fresh();
        $this->assertSame('Teknisi Lama', $after->details['fse_name']);
        $this->assertSame('2025-03-01', $after->details['notif_open']);
        $this->assertSame('dr. Lama', $after->details['customer_person'], 'isian lain tidak berubah');
        $this->assertSame('2025-04-01 10:00:00', $after->updated_at->format('Y-m-d H:i:s'), 'updated_at tidak disentuh');

        // Isian yang sudah diisi manual setelah impor tidak boleh ditimpa.
        $manual = $after->details;
        $manual['fse_name'] = 'Diubah Admin';
        DB::table('service_reports')->where('id', $report->id)->update(['details' => json_encode($manual)]);
        $this->runImport()->assertSuccessful();
        $this->assertSame('Diubah Admin', $report->fresh()->details['fse_name']);
    }

    public function test_import_can_be_repeated_without_duplicates(): void
    {
        $this->runImport()->assertSuccessful();
        $counts = [User::count(), ServiceReport::count(), FinanceVoucher::count(), DB::table('media')->count(), PartnerLocation::count()];

        $this->runImport()->assertSuccessful();

        $this->assertSame($counts, [User::count(), ServiceReport::count(), FinanceVoucher::count(), DB::table('media')->count(), PartnerLocation::count()]);
    }

    public function test_dry_run_saves_nothing(): void
    {
        // Tes lain memakai seeder, jadi bandingkan dengan keadaan sebelumnya, bukan dengan nol.
        $before = [User::count(), ServiceReport::count(), FinanceVoucher::count(), DB::table('media')->count()];

        $this->runImport('--dry-run')->expectsOutputToContain('SIMULASI')->assertSuccessful();

        $this->assertSame($before, [User::count(), ServiceReport::count(), FinanceVoucher::count(), DB::table('media')->count()]);
    }

    public function test_unreachable_legacy_database_fails_cleanly(): void
    {
        $this->artisan('legacy:import', ['--database' => 'database_yang_tidak_ada', '--connection' => 'nope', '--no-interaction' => true])
            ->expectsOutputToContain('Tidak bisa terhubung')->assertFailed();
    }
}
