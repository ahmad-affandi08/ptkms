<?php

namespace Tests\Feature;

use App\Domain\Accounting\Models\FinanceVoucher;
use App\Domain\Accounting\Support\Chart;
use App\Domain\Hr\HrServiceProvider;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\LeaveBalance;
use App\Domain\Hr\Models\LeaveRequest;
use App\Domain\Hr\Models\LeaveType;
use App\Domain\Hr\Models\OvertimeRequest;
use App\Domain\Hr\Support\Staff;
use App\Domain\Inventory\InventoryServiceProvider;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Models\StockReceipt;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Payroll\Models\Compensation;
use App\Domain\Payroll\Models\PayrollRun;
use App\Domain\Payroll\Support\PayrollCalculator;
use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Purchasing\PurchasingServiceProvider;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\DeliveryOrder;
use App\Domain\Sales\Models\Quotation;
use App\Domain\Sales\Models\SalesOrder;
use App\Models\User;
use App\Support\Access;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Transisi status dan jumlah yang menyangkut uang dan stok harus memakai data terbaru dari database, bukan salinan basi di memori.
 * Cara menguji tanpa dua proses: baca satu salinan, ubah baris di database lewat jalur lain, lalu jalankan aksi pada salinan lama.
 */
class ConcurrencyGuardsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        foreach ([HrServiceProvider::class, PurchasingServiceProvider::class, InventoryServiceProvider::class] as $provider) {
            $this->app->register($provider);
        }
        $this->app['router']->getRoutes()->refreshNameLookups();
        $this->app['router']->getRoutes()->refreshActionLookups();
        Chart::ensure();
    }

    private function user(string $role): User
    {
        return User::factory()->withRole($role)->create(['is_active' => true]);
    }

    private function staff(string $role, array $attributes = []): Employee
    {
        $user = $this->user($role);

        return Employee::factory()->create(['user_id' => $user->id, 'full_name' => $user->name, ...$attributes]);
    }

    private function warehouse(): Warehouse
    {
        return Warehouse::firstOrCreate(['code' => 'GD1'], ['name' => 'Gudang Utama', 'is_default' => true]);
    }

    private function item(): Item
    {
        return Item::firstOrCreate(['sku' => 'TIP-1'], ['name' => 'Tip USG', 'sell_price' => 1000000, 'unit' => 'unit']);
    }

    private function draftReceipt(float $qty = 5): StockReceipt
    {
        $receipt = StockReceipt::create(['number' => 'GR-'.uniqid(), 'warehouse_id' => $this->warehouse()->id, 'received_on' => today()]);
        $receipt->lines()->create(['item_id' => $this->item()->id, 'qty' => $qty, 'unit_cost' => 800000]);

        return $receipt;
    }

    public function test_a_stale_receipt_cannot_double_the_stock(): void
    {
        $by = $this->user(Access::GUDANG);
        $receipt = $this->draftReceipt();
        $stale = StockReceipt::findOrFail($receipt->id);

        $receipt->post($by);

        try {
            $stale->post($by);
            $this->fail('posting kedua harus ditolak');
        } catch (DomainException) {
            $this->assertSame(5.0, (float) $this->item()->onHand());
            $this->assertSame(1, StockMovement::where('type', 'receipt')->count());
        }
    }

    public function test_a_stale_delivery_order_cannot_ship_twice(): void
    {
        $by = $this->user(Access::GUDANG);
        $this->draftReceipt(5)->post($by);
        $customer = Customer::create(['name' => 'RS Harapan', 'status' => 'active', 'payment_terms_days' => 30]);
        $order = SalesOrder::create(['customer_id' => $customer->id, 'order_date' => today()]);
        $order->lines()->create(['item_id' => $this->item()->id, 'description' => 'Tip USG', 'qty' => 10, 'unit_price' => 1000000, 'tax_rate' => 11]);
        $delivery = DeliveryOrder::create(['sales_order_id' => $order->id, 'warehouse_id' => $this->warehouse()->id, 'delivery_date' => today()]);
        $delivery->lines()->create(['sales_order_line_id' => $order->lines()->first()->id, 'item_id' => $this->item()->id, 'qty' => 1]);
        $stale = DeliveryOrder::findOrFail($delivery->id);

        $delivery->ship($by);

        try {
            $stale->ship($by);
            $this->fail('pengiriman kedua harus ditolak');
        } catch (DomainException) {
            $this->assertSame(4.0, (float) $this->item()->onHand());
            $this->assertSame(1, StockMovement::where('type', 'delivery')->count());
            $this->assertEquals(1.0, (float) $order->lines()->first()->qty_delivered);
        }
    }

    public function test_a_stale_supplier_payment_cannot_be_approved_twice(): void
    {
        $finance = $this->user(Access::KEUANGAN);
        $manager = $this->user(Access::MANAJER);
        $supplier = Supplier::create(['name' => 'PT Medika Prima', 'payment_terms_days' => 30]);
        $bill = SupplierBill::create(['supplier_id' => $supplier->id, 'supplier_invoice_no' => 'INV-1']);
        $bill->lines()->create(['description' => 'Jasa', 'qty' => 1, 'unit_price' => 1000000, 'tax_rate' => 0]);
        $bill->refresh()->post($finance);
        $payment = SupplierPayment::create(['supplier_id' => $supplier->id, 'created_by' => $finance->id]);
        $payment->allocations()->create(['supplier_bill_id' => $bill->id, 'amount' => 400000]);
        $stale = SupplierPayment::findOrFail($payment->id);

        $payment->approve($manager);

        try {
            $stale->approve($manager);
            $this->fail('persetujuan kedua harus ditolak');
        } catch (DomainException) {
            $this->assertEquals(400000.0, (float) $bill->fresh()->paid_total, 'tagihan dibayar sekali');
        }
    }

    public function test_a_stale_bill_cannot_be_posted_again(): void
    {
        $finance = $this->user(Access::KEUANGAN);
        $bill = SupplierBill::create(['supplier_id' => Supplier::create(['name' => 'PT Medika Prima'])->id, 'supplier_invoice_no' => 'INV-2']);
        $bill->lines()->create(['description' => 'Jasa', 'qty' => 1, 'unit_price' => 500000, 'tax_rate' => 0]);
        $stale = SupplierBill::findOrFail($bill->id);

        $bill->refresh()->post($finance);

        $this->expectException(DomainException::class);
        $stale->post($finance);
    }

    public function test_a_stale_purchase_order_cannot_be_approved_after_it_was_cancelled(): void
    {
        $manager = $this->user(Access::MANAJER);
        $order = PurchaseOrder::create(['supplier_id' => Supplier::create(['name' => 'PT Medika Prima'])->id, 'warehouse_id' => $this->warehouse()->id, 'created_by' => $this->user(Access::GUDANG)->id, 'status' => 'pending_approval']);
        $stale = PurchaseOrder::findOrFail($order->id);
        PurchaseOrder::whereKey($order->id)->update(['status' => 'cancelled']);

        try {
            $stale->approve($manager);
            $this->fail('pesanan yang dibatalkan tidak boleh disetujui');
        } catch (DomainException) {
            $this->assertSame('cancelled', $order->fresh()->status);
        }
    }

    public function test_a_stale_voucher_cannot_be_approved_after_it_was_rejected(): void
    {
        $maker = $this->user(Access::KEUANGAN);
        $checker = $this->user(Access::MANAJER);
        $voucher = FinanceVoucher::factory()->withItem()->create(['maker_id' => $maker->id, 'status' => 'submitted']);
        $stale = FinanceVoucher::findOrFail($voucher->id);
        FinanceVoucher::whereKey($voucher->id)->update(['status' => 'rejected']);

        try {
            $stale->approve($checker);
            $this->fail('voucher yang ditolak tidak boleh disetujui');
        } catch (DomainException) {
            $this->assertSame('rejected', $voucher->fresh()->status);
        }
    }

    public function test_a_stale_quotation_cannot_become_an_order_after_it_changed(): void
    {
        $sales = $this->user(Access::SALES);
        $customer = Customer::create(['name' => 'RS Harapan', 'status' => 'active', 'owner_id' => $sales->id]);
        $quote = Quotation::create(['customer_id' => $customer->id, 'owner_id' => $sales->id, 'status' => 'accepted']);
        $stale = Quotation::findOrFail($quote->id);
        Quotation::whereKey($quote->id)->update(['status' => 'rejected']);

        try {
            $stale->toOrder($sales);
            $this->fail('penawaran yang sudah tidak diterima tidak boleh dijadikan pesanan');
        } catch (DomainException) {
            $this->assertSame(0, SalesOrder::count());
        }
    }

    public function test_a_stale_payroll_run_cannot_be_recalculated_once_approved(): void
    {
        $sdm = $this->user(Access::SDM);
        $employee = Employee::factory()->create(['join_date' => '2024-01-01', 'marital_status' => 'TK', 'dependents' => 0]);
        Compensation::create(['employee_id' => $employee->id, 'base_salary' => 10_000_000, 'tax_status' => 'TK/0']);
        $run = PayrollRun::create(['year' => 2026, 'month' => 3, 'title' => 'Gaji 3/2026', 'created_by' => $sdm->id, 'pay_date' => '2026-03-25']);
        PayrollCalculator::calculate($run);
        $stale = PayrollRun::findOrFail($run->id);
        $before = $run->payslips()->pluck('id')->all();
        PayrollRun::whereKey($run->id)->update(['status' => 'approved']);

        try {
            PayrollCalculator::calculate($stale);
            $this->fail('periode yang sudah disetujui tidak boleh dihitung ulang');
        } catch (DomainException) {
            $this->assertSame('approved', $run->fresh()->status);
            $this->assertSame($before, $run->payslips()->pluck('id')->all(), 'slip tidak dibuat ulang');
        }
    }

    public function test_a_stale_leave_request_cannot_cut_the_balance_twice(): void
    {
        $hr = $this->staff(Access::SDM)->user;
        $other = $this->staff(Access::SDM)->user;
        $employee = Employee::factory()->create(['join_date' => '2024-01-01']);
        $annual = LeaveType::where('code', 'ANNUAL')->firstOrFail();
        $leave = LeaveRequest::create(['employee_id' => $employee->id, 'leave_type_id' => $annual->id, 'start_date' => today()->addDays(10), 'end_date' => today()->addDays(10), 'days' => 1, 'status' => 'pending_hr']);
        $stale = LeaveRequest::findOrFail($leave->id);

        $leave->approve($hr);

        try {
            $stale->approve($other);
            $this->fail('persetujuan kedua harus ditolak');
        } catch (DomainException) {
            $this->assertSame(1, LeaveBalance::where('leave_request_id', $leave->id)->where('kind', 'usage')->count());
            $this->assertSame($hr->id, $leave->fresh()->hr_id);
        }
    }

    public function test_a_stale_overtime_request_keeps_the_first_decision(): void
    {
        $hr = $this->staff(Access::SDM)->user;
        $other = $this->staff(Access::SDM)->user;
        $employee = Employee::factory()->create();
        $overtime = OvertimeRequest::create(['employee_id' => $employee->id, 'date' => today(), 'start_time' => '17:00', 'end_time' => '19:00', 'hours' => 2, 'day_type' => 'workday', 'weighted_hours' => 3.5, 'reason' => 'Servis', 'status' => 'pending']);
        $stale = OvertimeRequest::findOrFail($overtime->id);

        $overtime->approve($hr);

        try {
            $stale->reject($other, 'terlambat');
            $this->fail('keputusan kedua harus ditolak');
        } catch (DomainException) {
            $this->assertSame('approved', $overtime->fresh()->status);
            $this->assertSame($hr->id, $overtime->fresh()->decided_by);
        }
    }

    public function test_subordinates_come_from_one_recursive_query_and_survive_loops(): void
    {
        $boss = Employee::factory()->create();
        $mid = Employee::factory()->create(['manager_id' => $boss->id]);
        $leaf = Employee::factory()->create(['manager_id' => $mid->id]);
        $stranger = Employee::factory()->create();

        $this->assertEqualsCanonicalizing([$mid->id, $leaf->id], $boss->subordinateIds());
        $this->assertSame([$leaf->id], $mid->subordinateIds());
        $this->assertSame([], $stranger->subordinateIds());
        $this->assertTrue($boss->isSubordinate($leaf));
        $this->assertFalse($leaf->isSubordinate($boss));

        // Data yang saling menunjuk tidak membuat putaran tak berujung, dan diri sendiri bukan bawahan.
        Employee::whereKey($boss->id)->update(['manager_id' => $leaf->id]);
        $this->assertEqualsCanonicalizing([$mid->id, $leaf->id], $boss->fresh()->subordinateIds());
    }

    public function test_pending_counts_follow_who_may_decide(): void
    {
        $hr = $this->staff(Access::SDM);
        $managerUser = $this->user(Access::MANAJER);
        $manager = Employee::factory()->create(['user_id' => $managerUser->id]);
        $report = Employee::factory()->create(['manager_id' => $manager->id]);
        $outsider = Employee::factory()->create();
        $annual = LeaveType::where('code', 'ANNUAL')->firstOrFail();
        $day = today()->addDays(20);
        foreach ([[$report, 'pending_manager'], [$outsider, 'pending_manager'], [$outsider, 'pending_hr'], [$hr, 'pending_hr']] as [$who, $status]) {
            LeaveRequest::create(['employee_id' => $who->id, 'leave_type_id' => $annual->id, 'start_date' => $day, 'end_date' => $day, 'days' => 1, 'status' => $status]);
        }
        OvertimeRequest::create(['employee_id' => $report->id, 'date' => today(), 'start_time' => '17:00', 'end_time' => '18:00', 'hours' => 1, 'day_type' => 'workday', 'weighted_hours' => 1.5, 'reason' => 'x', 'status' => 'pending']);

        $this->assertSame(3, Staff::pendingLeave($hr->user), 'SDM: semua yang menunggu, kecuali miliknya sendiri');
        $this->assertSame(1, Staff::pendingLeave($managerUser), 'atasan: hanya bawahannya yang menunggu atasan');
        $this->assertSame(0, Staff::pendingLeave($this->staff(Access::KARYAWAN)->user));
        $this->assertSame(1, Staff::pendingOvertime($hr->user));
        $this->assertSame(1, Staff::pendingOvertime($managerUser));
        $this->assertSame(0, Staff::pendingCorrections($hr->user));
    }

    public function test_table_visits_can_skip_the_shared_menu(): void
    {
        $user = $this->user(Access::DIREKTUR);
        $first = $this->actingAs($user)->get(route('admin.hr.departments.index'));
        $page = $first->viewData('page');
        $this->assertArrayHasKey('admin', $page['props'], 'kunjungan pertama membawa menu');

        $partial = $this->get(route('admin.hr.departments.index'), [
            'X-Inertia' => 'true', 'X-Inertia-Version' => $page['version'], 'X-Inertia-Partial-Component' => $page['component'], 'X-Inertia-Partial-Except' => 'admin',
        ])->assertOk()->json('props');

        $this->assertArrayHasKey('table', $partial);
        $this->assertArrayHasKey('auth', $partial);
        $this->assertArrayNotHasKey('admin', $partial, 'menu dan lencananya tidak dihitung ulang');
    }
}
