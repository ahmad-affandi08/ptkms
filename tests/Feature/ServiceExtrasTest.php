<?php

namespace Tests\Feature;

use App\Domain\FieldService\Models\ServiceReport;
use App\Domain\FieldService\Notifications\ReportAssigned;
use App\Domain\FieldService\Support\ShareLinks;
use App\Filament\Pages\EditProfile;
use App\Filament\Resources\ServiceReportResource\Pages\CreateServiceReport;
use App\Filament\Resources\ServiceReportResource\Pages\EditServiceReport;
use App\Filament\Resources\ServiceReportResource\Pages\ListServiceReports;
use App\Filament\Resources\ServiceReportResource\Pages\ViewServiceReport;
use App\Filament\Widgets\FinanceStats;
use App\Filament\Widgets\LatestReports;
use App\Filament\Widgets\MonthlyVouchers;
use App\Filament\Widgets\PartnerMap;
use App\Filament\Widgets\ServiceStats;
use App\Models\User;
use App\Support\Access;
use Filament\Auth\Notifications\ResetPassword;
use Filament\Auth\Pages\PasswordReset\RequestPasswordReset;
use Filament\Notifications\DatabaseNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ServiceExtrasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function user(string $role): User
    {
        return $this->userWith($role, true);
    }

    // --- 1. Ganti password sendiri dan lupa password --------------------------------------------------------------

    public function test_every_role_can_open_the_profile_page_and_change_only_the_password(): void
    {
        foreach (['admin', 'service_admin', 'technician', 'finance_maker'] as $role) {
            $this->actingAs($this->user($role))->get('/admin/profile')->assertOk();
        }

        $tech = $this->user('technician');
        $name = $tech->name;
        $email = $tech->email;
        $this->actingAs($tech);

        Livewire::test(EditProfile::class)
            ->fillForm(['name' => 'Nama Diubah', 'email' => 'baru@example.test', 'password' => 'PasswordBaru#2026x', 'passwordConfirmation' => 'PasswordBaru#2026x', 'currentPassword' => 'password'])
            ->call('save')
            ->assertHasNoFormErrors();

        $tech->refresh();
        $this->assertTrue(Hash::check('PasswordBaru#2026x', $tech->password));
        $this->assertSame([$name, $email], [$tech->name, $tech->email], 'teknisi tidak boleh mengganti nama/email sendiri');
    }

    public function test_changing_the_password_needs_the_current_password(): void
    {
        $tech = $this->user('technician');
        $this->actingAs($tech);

        Livewire::test(EditProfile::class)
            ->fillForm(['password' => 'PasswordBaru#2026x', 'passwordConfirmation' => 'PasswordBaru#2026x', 'currentPassword' => 'salah'])
            ->call('save')
            ->assertHasFormErrors(['currentPassword']);

        $this->assertTrue(Hash::check('password', $tech->fresh()->password));
    }

    public function test_forgot_password_sends_a_reset_email(): void
    {
        Notification::fake();
        $tech = $this->user('technician');

        $this->get('/admin/login')->assertOk()->assertSee('/admin/password-reset/request', false);
        Livewire::test(RequestPasswordReset::class)->fillForm(['email' => $tech->email])->call('request')->assertHasNoFormErrors();

        Notification::assertSentTo($tech, ResetPassword::class);
    }

    // --- 2. Bagikan ke pelanggan -----------------------------------------------------------------------------------

    public function test_phone_numbers_are_normalised_like_the_old_app(): void
    {
        $this->assertSame('628123456789', ShareLinks::phone('0812-3456-789'));
        $this->assertSame('628123456789', ShareLinks::phone('+62 812 3456 789'));
        $this->assertSame('628123456789', ShareLinks::phone('8123456789'));
        $this->assertNull(ShareLinks::phone(''));
        $this->assertNull(ShareLinks::phone('tidak ada'));
    }

    public function test_share_links_carry_the_right_message(): void
    {
        $r = ServiceReport::factory()->create([
            'customer_name' => 'RS Sehat', 'customer_phone' => '0812 3456 789',
            'details' => ['email' => 'cs@rs.test', 'job_info' => ['repair'], 'conclusion' => 'Sudah normal', 'carried_by' => 'Andi'],
        ]);

        $wa = ShareLinks::surveyWhatsApp($r);
        $this->assertStringStartsWith('https://wa.me/628123456789?text=', $wa);
        $text = rawurldecode(explode('text=', $wa)[1]);
        $this->assertStringContainsString('Hello RS Sehat,', $text);
        $this->assertStringContainsString('https://docs.google.com/forms/', $text);

        $mail = ShareLinks::reportEmail($r);
        $this->assertStringStartsWith('mailto:cs@rs.test?subject='.rawurlencode("Service Report - {$r->dispatch_no}"), $mail);
        $body = rawurldecode(explode('&body=', $mail)[1]);
        $this->assertStringContainsString("- Job No.: {$r->dispatch_no}", $body);
        $this->assertStringContainsString('- Job Type: Repair', $body);
        $this->assertStringContainsString('- Service Result: Sudah normal', $body);
        $this->assertStringContainsString('Andi', $body);

        $this->assertStringStartsWith('https://wa.me/628123456789?text=', ShareLinks::reportWhatsApp($r));
        $this->assertStringStartsWith('mailto:cs@rs.test?subject=Customer', ShareLinks::surveyEmail($r));
    }

    public function test_share_actions_only_appear_when_the_customer_contact_exists(): void
    {
        $this->actingAs($this->user('service_admin'));
        $withContact = ServiceReport::factory()->create(['status' => 'done', 'customer_phone' => '08123456789', 'details' => ['email' => 'cs@rs.test']]);
        $without = ServiceReport::factory()->create(['status' => 'done', 'customer_phone' => null]);

        Livewire::test(ViewServiceReport::class, ['record' => $withContact->id])
            ->assertActionVisible('share_survey_whatsapp')->assertActionVisible('share_report_email')->assertActionVisible('survey_qr');
        Livewire::test(ViewServiceReport::class, ['record' => $without->id])
            ->assertActionHidden('share_survey_whatsapp')->assertActionHidden('share_report_email')->assertActionVisible('survey_qr');
    }

    public function test_fse_name_and_notif_open_are_admin_fields_that_technicians_cannot_change(): void
    {
        $admin = $this->user('service_admin');
        $tech = $this->user('technician');

        $this->actingAs($admin);
        Livewire::test(CreateServiceReport::class)
            ->fillForm(['customer_name' => 'RS FSE', 'device_name' => 'USG', 'complaint' => 'Mati', 'details.fse_name' => 'Tirta', 'details.notif_open' => '2026-12-01'])
            ->call('create')->assertHasNoFormErrors();
        $report = ServiceReport::firstOrFail();
        $report->update(['technician_id' => $tech->id]);
        $this->assertSame(['Tirta', '2026-12-01'], [$report->details['fse_name'], substr((string) $report->details['notif_open'], 0, 10)]);

        $this->actingAs($tech);
        Livewire::test(EditServiceReport::class, ['record' => $report->id])
            ->fillForm(['details.fse_name' => 'Diubah Teknisi', 'details.notif_open' => '2020-01-01', 'details.conclusion' => 'Normal'])
            ->call('save')->assertHasNoFormErrors();
        $after = $report->fresh()->details;
        $this->assertSame('Tirta', $after['fse_name']);
        $this->assertSame('Normal', $after['conclusion']);
    }

    public function test_assigning_fills_fse_name_only_when_it_is_empty(): void
    {
        $admin = $this->user('service_admin');
        $tech = User::factory()->withRole(Access::TEKNISI)->create(['is_active' => true, 'name' => 'Wahyu Ramadhan']);

        $empty = ServiceReport::factory()->create();
        $empty->assignTo($tech, $admin);
        $this->assertSame('Wahyu Ramadhan', $empty->fresh()->details['fse_name']);

        $filled = ServiceReport::factory()->create(['details' => ['fse_name' => 'Nama Manual', 'customer_person' => 'dr. A']]);
        $filled->assignTo($tech, $admin);
        $this->assertSame('Nama Manual', $filled->fresh()->details['fse_name']);
        $this->assertSame('dr. A', $filled->fresh()->details['customer_person'], 'isian lain tidak hilang');
    }

    public function test_report_email_is_signed_by_the_fse_name_like_the_old_app(): void
    {
        $r = ServiceReport::factory()->create(['details' => ['email' => 'cs@rs.test', 'fse_name' => 'Rendi', 'carried_by' => 'Andi']]);

        $body = rawurldecode(explode('&body=', (string) ShareLinks::reportEmail($r))[1]);

        $this->assertStringContainsString("Best regards,\nRendi\n", $body);
        $this->assertStringNotContainsString('Best regards,\nAndi', $body);
    }

    // --- 3. Notifikasi lonceng, filter tanggal, tugaskan saat membuat -----------------------------------------------

    public function test_assignment_finish_and_reopen_notify_the_right_people_in_the_bell(): void
    {
        // Seperti produksi: antrean di database; notifikasi baru tersimpan setelah worker memprosesnya.
        config(['queue.default' => 'database']);
        $admin = $this->user('service_admin');
        $tech = $this->user('technician');
        $report = ServiceReport::factory()->create(['created_by' => $admin->id]);

        $report->assignTo($tech, $admin);
        $this->assertCount(0, $tech->notifications, 'belum ada yang memproses antrean');
        $this->artisan('queue:work', ['--stop-when-empty' => true, '--memory' => 4096, '--quiet' => true]);
        $this->assertSame(['Penugasan baru'], $tech->fresh()->notifications->pluck('data.title')->all());
        $this->assertCount(0, $admin->notifications, 'admin tidak diberi tahu tentang penugasan buatannya sendiri');

        $report->fresh()->moveTo('done', $tech, 'Selesai');
        $this->artisan('queue:work', ['--stop-when-empty' => true, '--memory' => 4096, '--quiet' => true]);
        $this->assertSame(['Laporan selesai'], $admin->fresh()->notifications->pluck('data.title')->all());
        $this->assertStringContainsString($tech->name, $admin->fresh()->notifications->first()->data['body']);

        $report->fresh()->reopen($admin, 'Foto kurang');
        $this->artisan('queue:work', ['--stop-when-empty' => true, '--memory' => 4096, '--quiet' => true]);
        $this->assertSame(['Laporan dibuka kembali', 'Penugasan baru'], $tech->fresh()->notifications->pluck('data.title')->sort()->values()->all());
    }

    public function test_finishing_your_own_report_does_not_notify_yourself(): void
    {
        $admin = $this->user('service_admin');
        $report = ServiceReport::factory()->create(['created_by' => $admin->id]);

        $report->moveTo('done', $admin, 'Selesai sendiri');

        $this->assertCount(0, $admin->fresh()->notifications);
    }

    public function test_the_bell_is_enabled_in_the_panel(): void
    {
        $this->actingAs($this->user('technician'))->get('/admin/service-reports')->assertOk()->assertSee('database-notifications', false);
    }

    public function test_date_range_filter_limits_the_list(): void
    {
        $old = ServiceReport::factory()->create(['opened_at' => '2026-01-10 09:00:00']);
        $mid = ServiceReport::factory()->create(['opened_at' => '2026-02-15 09:00:00']);
        $new = ServiceReport::factory()->create(['opened_at' => '2026-03-20 09:00:00']);
        $this->actingAs($this->user('service_admin'));

        Livewire::test(ListServiceReports::class)
            ->filterTable('opened', ['from' => '2026-02-01', 'until' => '2026-02-28'])
            ->assertCanSeeTableRecords([$mid])->assertCanNotSeeTableRecords([$old, $new]);

        Livewire::test(ListServiceReports::class)
            ->filterTable('opened', ['from' => '2026-02-01', 'until' => null])
            ->assertCanSeeTableRecords([$mid, $new])->assertCanNotSeeTableRecords([$old]);
    }

    public function test_a_technician_can_be_assigned_while_creating_the_report(): void
    {
        Notification::fake();
        $admin = $this->user('service_admin');
        $tech = $this->user('technician');
        $this->actingAs($admin);

        Livewire::test(CreateServiceReport::class)
            ->fillForm(['customer_name' => 'RS Baru', 'device_name' => 'USG', 'complaint' => 'Gambar bergaris', 'assign_to' => $tech->id])
            ->call('create')
            ->assertHasNoFormErrors();

        $report = ServiceReport::firstOrFail();
        $this->assertSame($tech->id, $report->technician_id);
        $this->assertSame('progress', $report->status);
        $this->assertSame($admin->id, $report->logs()->first()->user_id);
        Notification::assertSentTo($tech, ReportAssigned::class);
        Notification::assertSentTo($tech, DatabaseNotification::class);
    }

    public function test_creating_without_a_technician_still_works_and_an_editor_cannot_be_picked(): void
    {
        $this->actingAs($this->user('service_admin'));
        $editor = $this->user('editor');

        Livewire::test(CreateServiceReport::class)
            ->fillForm(['customer_name' => 'RS Lain', 'device_name' => 'ECG', 'complaint' => 'Mati'])
            ->call('create')->assertHasNoFormErrors();
        $this->assertNull(ServiceReport::firstOrFail()->technician_id);

        Livewire::test(CreateServiceReport::class)
            ->fillForm(['customer_name' => 'RS X', 'device_name' => 'ECG', 'complaint' => 'Mati', 'assign_to' => $editor->id])
            ->call('create')->assertHasFormErrors(['assign_to']);
    }

    // --- 4. Dasbor admin servis ------------------------------------------------------------------------------------

    public function test_dashboard_widgets_are_rendered_with_the_page_not_lazy_loaded(): void
    {
        $this->actingAs($this->user('service_admin'));

        // Tanpa lazy, isi widget sudah ada di HTML halaman; dengan lazy hanya tersisa penanda "Memuat...".
        $this->get('/admin')->assertOk()->assertSee('Belum dikerjakan')->assertSee('Laporan terbaru')->assertSee('Peta mitra rumah sakit');

        foreach ([ServiceStats::class, LatestReports::class, PartnerMap::class, FinanceStats::class, MonthlyVouchers::class] as $widget) {
            $this->assertFalse($widget::isLazyLoaded(), $widget);
        }
    }

    public function test_service_dashboard_widgets_show_counts_for_service_admins_only(): void
    {
        ServiceReport::factory()->count(2)->create();
        ServiceReport::factory()->create(['status' => 'progress']);
        $done = ServiceReport::factory()->create(['status' => 'done', 'completed_at' => now()]);

        $this->actingAs($this->user('service_admin'));
        $this->assertTrue(ServiceStats::canView());
        Livewire::test(ServiceStats::class)->assertSee('Belum dikerjakan')->assertSee('Sedang dikerjakan')->assertSee('1 selesai minggu ini');
        Livewire::test(LatestReports::class)->assertCanSeeTableRecords([$done]);

        foreach (['technician', 'editor', 'finance_checker'] as $role) {
            $this->actingAs($this->user($role));
            $this->assertFalse(ServiceStats::canView());
            $this->assertFalse(LatestReports::canView());
        }
    }
}
