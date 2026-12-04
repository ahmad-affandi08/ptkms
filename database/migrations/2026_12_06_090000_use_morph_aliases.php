<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom polimorfik semula menyimpan nama kelas (App\Models\Invoice); setelah refactor per domain, yang disimpan adalah
 * alias morph (invoice), lihat Relation::enforceMorphMap() di AppServiceProvider. Idempoten: baris yang sudah berupa alias tidak disentuh.
 * down() mengembalikan nama kelas LAMA (App\Models\*), hanya berguna bila kode sebelum refactor ikut dipulihkan.
 */
return new class extends Migration
{
    /** Nama kelas lama => alias. Sengaja ditulis lepas dari kelas yang ada, supaya tetap benar setelah model dipindah lagi. */
    private const ALIASES = [
        'App\\Models\\Certificate' => 'certificate',
        'App\\Models\\Faq' => 'faq',
        'App\\Models\\GalleryItem' => 'gallery_item',
        'App\\Models\\Inquiry' => 'inquiry',
        'App\\Models\\Post' => 'post',
        'App\\Models\\Product' => 'product',
        'App\\Models\\ProductCategory' => 'product_category',
        'App\\Models\\Project' => 'project',
        'App\\Models\\Service' => 'service',
        'App\\Models\\Testimonial' => 'testimonial',
        'App\\Models\\ServiceReport' => 'service_report',
        'App\\Models\\ServiceReportLog' => 'service_report_log',
        'App\\Models\\Partner' => 'partner',
        'App\\Models\\PartnerLocation' => 'partner_location',
        'App\\Models\\Customer' => 'customer',
        'App\\Models\\CustomerContact' => 'customer_contact',
        'App\\Models\\Opportunity' => 'opportunity',
        'App\\Models\\CrmActivity' => 'crm_activity',
        'App\\Models\\Quotation' => 'quotation',
        'App\\Models\\QuotationLine' => 'quotation_line',
        'App\\Models\\SalesOrder' => 'sales_order',
        'App\\Models\\SalesOrderLine' => 'sales_order_line',
        'App\\Models\\DeliveryOrder' => 'delivery_order',
        'App\\Models\\DeliveryOrderLine' => 'delivery_order_line',
        'App\\Models\\Invoice' => 'invoice',
        'App\\Models\\InvoiceLine' => 'invoice_line',
        'App\\Models\\InvoicePayment' => 'invoice_payment',
        'App\\Models\\Item' => 'item',
        'App\\Models\\Warehouse' => 'warehouse',
        'App\\Models\\StockBatch' => 'stock_batch',
        'App\\Models\\StockSerial' => 'stock_serial',
        'App\\Models\\StockMovement' => 'stock_movement',
        'App\\Models\\StockReceipt' => 'stock_receipt',
        'App\\Models\\StockReceiptLine' => 'stock_receipt_line',
        'App\\Models\\StockAdjustment' => 'stock_adjustment',
        'App\\Models\\StockAdjustmentLine' => 'stock_adjustment_line',
        'App\\Models\\Supplier' => 'supplier',
        'App\\Models\\PurchaseOrder' => 'purchase_order',
        'App\\Models\\PurchaseOrderLine' => 'purchase_order_line',
        'App\\Models\\SupplierBill' => 'supplier_bill',
        'App\\Models\\SupplierBillLine' => 'supplier_bill_line',
        'App\\Models\\SupplierPayment' => 'supplier_payment',
        'App\\Models\\SupplierPaymentAllocation' => 'supplier_payment_allocation',
        'App\\Models\\Account' => 'account',
        'App\\Models\\Journal' => 'journal',
        'App\\Models\\JournalLine' => 'journal_line',
        'App\\Models\\FinanceVoucher' => 'finance_voucher',
        'App\\Models\\FinanceVoucherItem' => 'finance_voucher_item',
        'App\\Models\\FinanceVoucherLog' => 'finance_voucher_log',
        'App\\Models\\Attendance' => 'attendance',
        'App\\Models\\AttendanceCorrection' => 'attendance_correction',
        'App\\Models\\Department' => 'department',
        'App\\Models\\Employee' => 'employee',
        'App\\Models\\EmployeeContract' => 'employee_contract',
        'App\\Models\\Holiday' => 'holiday',
        'App\\Models\\LeaveBalance' => 'leave_balance',
        'App\\Models\\LeaveRequest' => 'leave_request',
        'App\\Models\\LeaveType' => 'leave_type',
        'App\\Models\\OvertimeRequest' => 'overtime_request',
        'App\\Models\\WorkLocation' => 'work_location',
        'App\\Models\\WorkSchedule' => 'work_schedule',
        'App\\Models\\User' => 'user',
        'App\\Models\\Setting' => 'setting',
        'Spatie\\Permission\\Models\\Role' => 'role',
        'Spatie\\Permission\\Models\\Permission' => 'permission',
        'Spatie\\MediaLibrary\\MediaCollections\\Models\\Media' => 'media',
    ];

    /** Tabel => kolom yang menyimpan nama kelas model. */
    private const COLUMNS = [
        'journals' => ['source_type'],
        'stock_movements' => ['source_type'],
        'activity_log' => ['subject_type', 'causer_type'],
        'media' => ['model_type'],
        'model_has_roles' => ['model_type'],
        'model_has_permissions' => ['model_type'],
        'notifications' => ['notifiable_type'],
    ];

    /** Tabel pivot Spatie: model_type ikut kunci utama, jadi baris yang akan bentrok dengan kembarannya dibuang dulu. */
    private const PIVOTS = ['model_has_roles' => 'role_id', 'model_has_permissions' => 'permission_id'];

    public function up(): void
    {
        $this->rewrite(self::ALIASES);
    }

    public function down(): void
    {
        $this->rewrite(array_flip(self::ALIASES));
    }

    /** @param array<string, string> $map nilai lama => nilai baru */
    private function rewrite(array $map): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                    continue;
                }

                if (isset(self::PIVOTS[$table])) {
                    $this->dropTwins($table, self::PIVOTS[$table], $map);
                }

                $cases = implode(' ', array_fill(0, count($map), 'WHEN ? THEN ?'));
                $in = implode(',', array_fill(0, count($map), '?'));
                $bindings = [...array_merge(...array_map(fn ($from, $to) => [$from, $to], array_keys($map), $map)), ...array_keys($map)];
                $col = DB::getQueryGrammar()->wrap($column);

                DB::update('UPDATE '.DB::getQueryGrammar()->wrapTable($table)." SET $col = CASE $col $cases END WHERE $col IN ($in)", $bindings);
            }
        }
    }

    /**
     * Bila kode baru sempat menulis baris beralias sebelum migrasi ini jalan, baris lamanya dibuang agar kunci utama tidak bentrok.
     *
     * @param  array<string, string>  $map
     */
    private function dropTwins(string $table, string $fk, array $map): void
    {
        foreach ($map as $from => $to) {
            DB::table($table.' as old')
                ->join($table.' as new', fn ($j) => $j->on('new.model_id', '=', 'old.model_id')->on("new.$fk", '=', "old.$fk"))
                ->where('old.model_type', $from)->where('new.model_type', $to)
                ->delete();
        }
    }
};
