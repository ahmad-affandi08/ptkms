<?php

namespace Tests\Feature;

use App\Admin\Registry;
use App\Domain\FieldService\FieldServiceServiceProvider;
use App\Domain\FieldService\Models\ServiceReport;
use App\Domain\FieldService\Support\ShareLinks;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Tambahan laporan servis: tautan bagikan, nama FSE, dan notifikasi lonceng (aturan model; layarnya di FieldServiceScreensTest). */
class ServiceExtrasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->app->register(FieldServiceServiceProvider::class);
        // Rute didaftarkan setelah aplikasi menyala (di produksi lewat bootstrap/providers.php), jadi daftar nama perlu disegarkan.
        $this->app['router']->getRoutes()->refreshNameLookups();
    }

    protected function tearDown(): void
    {
        Registry::flush();
        parent::tearDown();
    }

    private function user(string $role): User
    {
        return $this->userWith($role, true);
    }

    // --- Bagikan ke pelanggan -----------------------------------------------------------------------------------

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

    // --- Notifikasi lonceng -----------------------------------------------

    public function test_assignment_finish_and_reopen_notify_the_right_people_in_the_bell(): void
    {
        $admin = $this->user('service_admin');
        $tech = $this->user('technician');
        $report = ServiceReport::factory()->create(['created_by' => $admin->id]);

        $report->assignTo($tech, $admin);
        $this->assertSame(['Penugasan baru'], $tech->fresh()->notifications->pluck('data.title')->all());
        $this->assertCount(0, $admin->notifications, 'admin tidak diberi tahu tentang penugasan buatannya sendiri');

        $report->fresh()->moveTo('done', $tech, 'Selesai');
        $this->assertSame(['Laporan selesai'], $admin->fresh()->notifications->pluck('data.title')->all());
        $this->assertStringContainsString($tech->name, $admin->fresh()->notifications->first()->data['body']);

        $report->fresh()->reopen($admin, 'Foto kurang');
        $this->assertSame(['Laporan dibuka kembali', 'Penugasan baru'], $tech->fresh()->notifications->pluck('data.title')->sort()->values()->all());
    }

    public function test_finishing_your_own_report_does_not_notify_yourself(): void
    {
        $admin = $this->user('service_admin');
        $report = ServiceReport::factory()->create(['created_by' => $admin->id]);

        $report->moveTo('done', $admin, 'Selesai sendiri');

        $this->assertCount(0, $admin->fresh()->notifications);
    }
}
