<?php

namespace Tests\Feature;

use App\Filament\Resources\ServiceReportResource\Pages\EditServiceReport;
use App\Filament\Resources\ServiceReportResource\Pages\ListServiceReports;
use App\Filament\Resources\ServiceReportResource\Pages\ViewServiceReport;
use App\Filament\Resources\UserResource\Pages\ManageUsers;
use App\Models\ServiceReport;
use App\Models\User;
use App\Notifications\ReportAssigned;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class ServiceReportTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    public function test_each_role_reaches_only_its_own_areas(): void
    {
        $content = ['/admin/products', '/admin/inquiries', '/admin/posts'];

        $this->actingAs($this->user(User::ROLE_ADMIN));
        foreach ([...$content, '/admin/service-reports', '/admin/users'] as $url) {
            $this->get($url)->assertOk();
        }

        $this->actingAs($this->user(User::ROLE_SERVICE_ADMIN));
        foreach (['/admin/service-reports', '/admin/service-reports/create', '/admin/users'] as $url) {
            $this->get($url)->assertOk();
        }
        foreach ([...$content, '/admin/site-settings'] as $url) {
            $this->get($url)->assertForbidden();
        }

        $this->actingAs($this->user(User::ROLE_TECHNICIAN));
        $this->get('/admin/service-reports')->assertOk();
        foreach ([...$content, '/admin/users', '/admin/service-reports/create'] as $url) {
            $this->get($url)->assertForbidden();
        }

        $this->actingAs($this->user(User::ROLE_EDITOR));
        $this->get('/admin/products')->assertOk();
        $this->get('/admin/service-reports')->assertForbidden();
    }

    public function test_technician_only_sees_and_opens_assigned_reports(): void
    {
        $tech = $this->user(User::ROLE_TECHNICIAN);
        $mine = ServiceReport::factory()->create(['technician_id' => $tech->id]);
        $other = ServiceReport::factory()->create(['technician_id' => $this->user(User::ROLE_TECHNICIAN)->id]);
        $unassigned = ServiceReport::factory()->create();

        $this->actingAs($tech);
        Livewire::test(ListServiceReports::class)
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$other, $unassigned]);

        $this->get("/admin/service-reports/{$mine->id}/edit")->assertOk();
        $this->get("/admin/service-reports/{$other->id}/edit")->assertNotFound();
    }

    public function test_new_report_gets_unique_dispatch_number_and_creator(): void
    {
        $admin = $this->user(User::ROLE_SERVICE_ADMIN);
        $this->actingAs($admin);
        $a = ServiceReport::factory()->create();
        $b = ServiceReport::factory()->create();

        $this->assertMatchesRegularExpression('/^\d{8}-\d{6}-\d{3}$/', $a->dispatch_no);
        $this->assertNotSame($a->dispatch_no, $b->dispatch_no);
        $this->assertSame('open', $a->fresh()->status);
        $this->assertSame($admin->id, $a->created_by);
    }

    public function test_assigning_moves_open_report_to_progress_logs_it_and_emails_technician(): void
    {
        Notification::fake();
        $admin = $this->user(User::ROLE_SERVICE_ADMIN);
        $tech = $this->user(User::ROLE_TECHNICIAN);
        $report = ServiceReport::factory()->create();

        $this->actingAs($admin);
        Livewire::test(ListServiceReports::class)
            ->callAction(TestAction::make('assign')->table($report), ['technician_id' => $tech->id])
            ->assertHasNoErrors();

        $report->refresh();
        $this->assertSame($tech->id, $report->technician_id);
        $this->assertSame('progress', $report->status);
        $this->assertSame($admin->id, $report->logs()->first()->user_id);
        Notification::assertSentTo($tech, ReportAssigned::class);
    }

    public function test_only_active_technicians_can_be_assigned(): void
    {
        $report = ServiceReport::factory()->create();
        $editor = $this->user(User::ROLE_EDITOR);

        $this->actingAs($this->user(User::ROLE_SERVICE_ADMIN));
        Livewire::test(ListServiceReports::class)
            ->callAction(TestAction::make('assign')->table($report), ['technician_id' => $editor->id])
            ->assertHasActionErrors();

        $this->assertNull($report->fresh()->technician_id);
    }

    public function test_technician_can_finish_own_report_and_completion_is_logged(): void
    {
        $tech = $this->user(User::ROLE_TECHNICIAN);
        $report = ServiceReport::factory()->create(['technician_id' => $tech->id, 'status' => 'progress']);

        $this->actingAs($tech);
        Livewire::test(ListServiceReports::class)
            ->callAction(TestAction::make('progress')->table($report), [
                'status' => 'done', 'job_summary' => 'Ganti PSU', 'action_taken' => 'PSU diganti, alat normal.',
            ])
            ->assertHasNoErrors();

        $report->refresh();
        $this->assertSame('done', $report->status);
        $this->assertNotNull($report->completed_at);
        $this->assertSame('PSU diganti, alat normal.', $report->action_taken);
        $this->assertStringContainsString('Ganti PSU', $report->logs()->first()->note);
    }

    public function test_technician_saving_the_form_keeps_request_details_and_cannot_change_them(): void
    {
        $tech = $this->user(User::ROLE_TECHNICIAN);
        $report = ServiceReport::factory()->create([
            'technician_id' => $tech->id,
            'details' => ['customer_person' => 'dr. Budi', 'job_info' => ['repair']],
        ]);

        $this->actingAs($tech);
        Livewire::test(EditServiceReport::class, ['record' => $report->id])
            ->fillForm(['details.conclusion' => 'Alat berfungsi normal', 'customer_name' => 'DIUBAH TEKNISI'])
            ->call('save')
            ->assertHasNoFormErrors();

        $report->refresh();
        $this->assertSame('Alat berfungsi normal', $report->details['conclusion']);
        $this->assertSame('dr. Budi', $report->details['customer_person']);
        $this->assertSame(['repair'], $report->details['job_info']);
        $this->assertNotSame('DIUBAH TEKNISI', $report->customer_name);
    }

    public function test_technician_lands_on_reports_while_others_keep_the_dashboard(): void
    {
        $this->actingAs($this->user(User::ROLE_TECHNICIAN))->get('/admin')->assertRedirect('/admin/service-reports');

        $this->actingAs($this->user(User::ROLE_SERVICE_ADMIN))->get('/admin')->assertOk();
    }

    public function test_only_admin_can_delete_a_report(): void
    {
        $tech = $this->user(User::ROLE_TECHNICIAN);
        $report = ServiceReport::factory()->create(['technician_id' => $tech->id]);

        foreach ([$tech, $this->user(User::ROLE_SERVICE_ADMIN)] as $user) {
            $this->actingAs($user);
            Livewire::test(EditServiceReport::class, ['record' => $report->id])->assertActionHidden('delete');
        }

        $this->actingAs($this->user(User::ROLE_ADMIN));
        Livewire::test(EditServiceReport::class, ['record' => $report->id])->callAction('delete');
        $this->assertModelMissing($report);
    }

    public function test_done_report_is_locked_for_everyone_but_can_still_be_viewed_and_printed(): void
    {
        $tech = $this->user(User::ROLE_TECHNICIAN);
        $report = ServiceReport::factory()->create(['technician_id' => $tech->id, 'status' => 'done', 'completed_at' => now()]);

        foreach ([$tech, $this->user(User::ROLE_SERVICE_ADMIN), $this->user(User::ROLE_ADMIN)] as $user) {
            $this->actingAs($user);
            $this->get("/admin/service-reports/{$report->id}/edit")->assertForbidden();
            $this->get("/admin/service-reports/{$report->id}")->assertOk();
            Livewire::test(ListServiceReports::class)
                ->assertActionHidden(TestAction::make('assign')->table($report))
                ->assertActionHidden(TestAction::make('progress')->table($report));
        }
    }

    public function test_only_admins_can_reopen_a_done_report_and_it_needs_a_reason(): void
    {
        $tech = $this->user(User::ROLE_TECHNICIAN);
        $report = ServiceReport::factory()->create(['technician_id' => $tech->id, 'status' => 'done', 'completed_at' => now()]);

        $this->actingAs($tech);
        Livewire::test(ViewServiceReport::class, ['record' => $report->id])->assertActionHidden('reopen');

        $admin = $this->user(User::ROLE_SERVICE_ADMIN);
        $this->actingAs($admin);
        Livewire::test(ViewServiceReport::class, ['record' => $report->id])
            ->callAction('reopen', ['note' => ''])->assertHasActionErrors(['note' => 'required']);
        $this->assertSame('done', $report->fresh()->status);

        Livewire::test(ViewServiceReport::class, ['record' => $report->id])
            ->callAction('reopen', ['note' => 'Foto sesudah belum lengkap'])->assertHasNoActionErrors();

        $report->refresh();
        $this->assertSame('progress', $report->status);
        $this->assertNull($report->completed_at);
        $this->assertSame('Dibuka kembali: Foto sesudah belum lengkap', $report->logs()->first()->note);
        $this->assertSame($admin->id, $report->logs()->first()->user_id);

        $this->actingAs($tech)->get("/admin/service-reports/{$report->id}/edit")->assertOk();
    }

    public function test_reopen_is_refused_directly_for_technicians_and_for_reports_not_done(): void
    {
        $tech = $this->user(User::ROLE_TECHNICIAN);
        $done = ServiceReport::factory()->create(['status' => 'done']);
        $open = ServiceReport::factory()->create();

        $this->expectException(\LogicException::class);
        try {
            $open->reopen($this->user(User::ROLE_SERVICE_ADMIN), 'x');
        } catch (\LogicException) {
            $done->reopen($tech, 'x');
        }
    }

    public function test_service_admin_manages_only_technician_accounts(): void
    {
        $admin = $this->user(User::ROLE_SERVICE_ADMIN);
        $tech = $this->user(User::ROLE_TECHNICIAN);
        $boss = $this->user(User::ROLE_ADMIN);

        $this->actingAs($admin);
        Livewire::test(ManageUsers::class)
            ->assertCanSeeTableRecords([$tech])
            ->assertCanNotSeeTableRecords([$boss]);
    }
}
