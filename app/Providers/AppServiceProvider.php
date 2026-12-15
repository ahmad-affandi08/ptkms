<?php

namespace App\Providers;

use App\Domain\Accounting\Console\AccountingBackfill;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\BankReconciliation;
use App\Domain\Accounting\Models\Budget;
use App\Domain\Accounting\Models\ExchangeRate;
use App\Domain\Accounting\Models\FinanceVoucher;
use App\Domain\Accounting\Models\FinanceVoucherItem;
use App\Domain\Accounting\Models\FinanceVoucherLog;
use App\Domain\Accounting\Models\FixedAsset;
use App\Domain\Accounting\Models\FxRevaluation;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Models\JournalLine;
use App\Domain\FieldService\Models\Partner;
use App\Domain\FieldService\Models\PartnerLocation;
use App\Domain\FieldService\Models\ServiceReport;
use App\Domain\FieldService\Models\ServiceReportLog;
use App\Domain\Help\Models\HelpArticle;
use App\Domain\Hr\Console\HrReminders;
use App\Domain\Hr\Models\Announcement;
use App\Domain\Hr\Models\Attendance;
use App\Domain\Hr\Models\AttendanceCorrection;
use App\Domain\Hr\Models\BusinessTrip;
use App\Domain\Hr\Models\BusinessTripDay;
use App\Domain\Hr\Models\Candidate;
use App\Domain\Hr\Models\Department;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\EmployeeContract;
use App\Domain\Hr\Models\EmployeeLoan;
use App\Domain\Hr\Models\ExpenseClaim;
use App\Domain\Hr\Models\Holiday;
use App\Domain\Hr\Models\JobOpening;
use App\Domain\Hr\Models\LeaveBalance;
use App\Domain\Hr\Models\LeaveRequest;
use App\Domain\Hr\Models\LeaveType;
use App\Domain\Hr\Models\OvertimeRequest;
use App\Domain\Hr\Models\ReviewCycle;
use App\Domain\Hr\Models\WorkLocation;
use App\Domain\Hr\Models\WorkSchedule;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Models\StockAdjustmentLine;
use App\Domain\Inventory\Models\StockBatch;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Models\StockReceipt;
use App\Domain\Inventory\Models\StockReceiptLine;
use App\Domain\Inventory\Models\StockSerial;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Mobile\Console\ApprovalReminders;
use App\Domain\Payroll\Models\Compensation;
use App\Domain\Payroll\Models\PayrollAdjustment;
use App\Domain\Payroll\Models\PayrollComponent;
use App\Domain\Payroll\Models\PayrollRun;
use App\Domain\Payroll\Models\Payslip;
use App\Domain\Purchasing\Console\PurchasingReminders;
use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\PurchaseOrderLine;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\PurchaseReturnCreditUse;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Purchasing\Models\SupplierBillLine;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Purchasing\Models\SupplierPaymentAllocation;
use App\Domain\Sales\Console\SalesReminders;
use App\Domain\Sales\Models\CrmActivity;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\CustomerContact;
use App\Domain\Sales\Models\DeliveryOrder;
use App\Domain\Sales\Models\DeliveryOrderLine;
use App\Domain\Sales\Models\Invoice;
use App\Domain\Sales\Models\InvoiceLine;
use App\Domain\Sales\Models\InvoicePayment;
use App\Domain\Sales\Models\Opportunity;
use App\Domain\Sales\Models\Quotation;
use App\Domain\Sales\Models\QuotationLine;
use App\Domain\Sales\Models\SalesOrder;
use App\Domain\Sales\Models\SalesOrderLine;
use App\Domain\Sales\Models\SalesReturn;
use App\Domain\Sales\Models\SalesReturnCreditUse;
use App\Domain\Site\Models\Certificate;
use App\Domain\Site\Models\Faq;
use App\Domain\Site\Models\GalleryItem;
use App\Domain\Site\Models\Inquiry;
use App\Domain\Site\Models\Post;
use App\Domain\Site\Models\ProductCategory;
use App\Domain\Site\Models\Project;
use App\Domain\Site\Models\Service;
use App\Domain\Site\Models\Testimonial;
use App\Models\Setting;
use App\Models\User;
use App\Policies\ContentPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        // Laravel hanya menemukan perintah di app/Console/Commands; perintah domain didaftarkan di sini.
        $this->commands([AccountingBackfill::class, ApprovalReminders::class, HrReminders::class, PurchasingReminders::class, SalesReminders::class]);

        // Kolom polimorfik menyimpan alias ini, bukan nama kelas, sehingga model bebas dipindah namespace-nya. Model baru wajib didaftarkan di sini.
        Relation::enforceMorphMap([
            'help_article' => HelpArticle::class,
            'payroll_component' => PayrollComponent::class,
            'payroll_compensation' => Compensation::class,
            'payroll_run' => PayrollRun::class,
            'payroll_adjustment' => PayrollAdjustment::class,
            'payslip' => Payslip::class,
            'certificate' => Certificate::class,
            'faq' => Faq::class,
            'gallery_item' => GalleryItem::class,
            'inquiry' => Inquiry::class,
            'post' => Post::class,
            'product_category' => ProductCategory::class,
            'project' => Project::class,
            'service' => Service::class,
            'testimonial' => Testimonial::class,
            'service_report' => ServiceReport::class,
            'service_report_log' => ServiceReportLog::class,
            'partner' => Partner::class,
            'partner_location' => PartnerLocation::class,
            'customer' => Customer::class,
            'customer_contact' => CustomerContact::class,
            'opportunity' => Opportunity::class,
            'crm_activity' => CrmActivity::class,
            'quotation' => Quotation::class,
            'quotation_line' => QuotationLine::class,
            'sales_order' => SalesOrder::class,
            'sales_order_line' => SalesOrderLine::class,
            'delivery_order' => DeliveryOrder::class,
            'delivery_order_line' => DeliveryOrderLine::class,
            'invoice' => Invoice::class,
            'invoice_line' => InvoiceLine::class,
            'invoice_payment' => InvoicePayment::class,
            'item' => Item::class,
            'warehouse' => Warehouse::class,
            'stock_batch' => StockBatch::class,
            'stock_serial' => StockSerial::class,
            'stock_movement' => StockMovement::class,
            'stock_receipt' => StockReceipt::class,
            'stock_receipt_line' => StockReceiptLine::class,
            'stock_adjustment' => StockAdjustment::class,
            'stock_adjustment_line' => StockAdjustmentLine::class,
            'supplier' => Supplier::class,
            'purchase_order' => PurchaseOrder::class,
            'purchase_order_line' => PurchaseOrderLine::class,
            'supplier_bill' => SupplierBill::class,
            'supplier_bill_line' => SupplierBillLine::class,
            'supplier_payment' => SupplierPayment::class,
            'supplier_payment_allocation' => SupplierPaymentAllocation::class,
            'account' => Account::class,
            'journal' => Journal::class,
            'journal_line' => JournalLine::class,
            'finance_voucher' => FinanceVoucher::class,
            'finance_voucher_item' => FinanceVoucherItem::class,
            'fixed_asset' => FixedAsset::class,
            'fx_revaluation' => FxRevaluation::class,
            'exchange_rate' => ExchangeRate::class,
            'budget' => Budget::class,
            'bank_reconciliation' => BankReconciliation::class,
            'sales_return' => SalesReturn::class,
            'purchase_return' => PurchaseReturn::class,
            'sales_return_credit_use' => SalesReturnCreditUse::class,
            'purchase_return_credit_use' => PurchaseReturnCreditUse::class,
            'finance_voucher_log' => FinanceVoucherLog::class,
            'attendance' => Attendance::class,
            'attendance_correction' => AttendanceCorrection::class,
            'department' => Department::class,
            'employee' => Employee::class,
            'employee_contract' => EmployeeContract::class,
            'holiday' => Holiday::class,
            'leave_balance' => LeaveBalance::class,
            'leave_request' => LeaveRequest::class,
            'leave_type' => LeaveType::class,
            'overtime_request' => OvertimeRequest::class,
            'business_trip' => BusinessTrip::class,
            'expense_claim' => ExpenseClaim::class,
            'employee_loan' => EmployeeLoan::class,
            'announcement' => Announcement::class,
            'review_cycle' => ReviewCycle::class,
            'job_opening' => JobOpening::class,
            'candidate' => Candidate::class,
            'business_trip_day' => BusinessTripDay::class,
            'work_location' => WorkLocation::class,
            'work_schedule' => WorkSchedule::class,
            'user' => User::class,
            'setting' => Setting::class,
            'role' => Role::class,
            'permission' => Permission::class,
            'media' => Media::class,
        ]);

        foreach ([Certificate::class, Faq::class, GalleryItem::class, Inquiry::class, Partner::class, Post::class,
            ProductCategory::class, Project::class, Service::class, Testimonial::class] as $model) {
            Gate::policy($model, ContentPolicy::class);
        }

        Event::listen(Login::class, fn (Login $e) => activity('auth')->causedBy($e->user instanceof Model ? $e->user : null)->event('login')
            ->withProperties(['ip' => request()->ip()])->log('Masuk'));
        Event::listen(Failed::class, fn (Failed $e) => activity('auth')->event('login_failed')
            ->withProperties(['email' => $e->credentials['email'] ?? null, 'ip' => request()->ip()])->log('Gagal masuk'));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
