<?php

namespace Tests\Feature;

use App\Domain\FieldService\Models\ServiceReport;
use App\Domain\Inventory\Models\Item;
use App\Domain\Sales\Models\Customer;
use App\Domain\Site\Models\Inquiry;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Servis terhubung ke situs (permintaan masuk), ke penawaran (jasa), dan tidak muncul sebagai produk. */
class ServiceIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function inquiry(string $topic = 'service'): Inquiry
    {
        return Inquiry::create(['name' => 'Bu Sari', 'institution' => 'RS Contoh', 'email' => 'sari@contoh.test', 'phone' => '0812', 'topic' => $topic, 'message' => 'Mesin anestesi error E12', 'status' => 'new']);
    }

    public function test_a_service_inquiry_becomes_one_open_report_and_links_back(): void
    {
        $admin = User::factory()->withRole(Access::DIREKTUR)->create(['is_active' => true]);
        $inquiry = $this->inquiry();

        $this->actingAs($admin)->get(route('admin.site.inquiries.show', $inquiry))->assertInertia(fn ($p) => $p->where('can_service', true)->where('report_url', null));
        $this->post(route('admin.site.inquiries.service', $inquiry))->assertRedirect();

        $report = ServiceReport::sole();
        $this->assertSame(['RS Contoh', 'Mesin anestesi error E12', 'open', $inquiry->id], [$report->customer_name, $report->complaint, $report->status, $report->inquiry_id]);
        $this->assertSame('in_progress', $inquiry->fresh()->status);

        // Dua kali tidak menggandakan laporan, dan halaman permintaan menautkan ke laporannya.
        $this->post(route('admin.site.inquiries.service', $inquiry))->assertRedirect();
        $this->assertSame(1, ServiceReport::count());
        $this->get(route('admin.site.inquiries.show', $inquiry))->assertInertia(fn ($p) => $p->where('can_service', false)->whereNot('report_url', null));
        $this->get(route('admin.field-service.service-reports.show', $report->id))->assertInertia(fn ($p) => $p->whereNot('report.inquiry_url', null)->where('report.quotation_url', null));
    }

    public function test_a_finished_report_offers_a_prefilled_quotation_and_non_service_users_cannot_convert(): void
    {
        $admin = User::factory()->withRole(Access::DIREKTUR)->create(['is_active' => true]);
        $customer = Customer::create(['name' => 'RS Contoh', 'status' => 'active']);
        $report = ServiceReport::factory()->create(['customer_name' => 'RS Contoh', 'device_name' => 'Ventilator X', 'status' => 'done']);

        $this->actingAs($admin)->get(route('admin.field-service.service-reports.show', $report->id))->assertInertia(fn ($p) => $p->where('report.quotation_url', fn ($u) => str_contains($u, 'customer_id='.$customer->id) && str_contains($u, 'Ventilator')));
        $this->get(route('admin.sales.quotations.create', ['customer_id' => $customer->id, 'subject' => 'Servis X']))->assertInertia(fn ($p) => $p->where('defaults.subject', 'Servis X')->where('defaults.customer_id', $customer->id));

        $sales = User::factory()->withRole(Access::KARYAWAN)->create(['is_active' => true]);
        $this->actingAs($sales)->post(route('admin.site.inquiries.service', $this->inquiry()))->assertForbidden();
    }

    public function test_service_items_stay_off_the_public_product_catalogue(): void
    {
        $service = Item::create(['sku' => 'JS-1', 'name' => 'Kalibrasi Alat', 'kind' => 'service', 'is_active' => true, 'is_published' => true]);
        $device = Item::create(['sku' => 'EQ-1', 'name' => 'Monitor Pasien', 'kind' => 'equipment', 'is_active' => true, 'is_published' => true]);

        $ids = Item::onSite()->pluck('id')->all();
        $this->assertContains($device->id, $ids);
        $this->assertNotContains($service->id, $ids);
    }
}
