<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function money(Blueprint $table): void
    {
        foreach (['subtotal', 'discount_total', 'tax_total', 'total'] as $column) {
            $table->decimal($column, 15, 2)->default(0);
        }
    }

    private function line(Blueprint $table): void
    {
        $table->string('description');
        $table->decimal('qty', 12, 2);
        $table->string('unit', 16)->default('unit');
        $table->decimal('unit_price', 15, 2);
        $table->decimal('discount_pct', 5, 2)->default(0);
        $table->decimal('tax_rate', 5, 2)->default(0);
        $table->decimal('line_total', 15, 2)->default(0);
    }

    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();
            $table->string('name');
            $table->string('name_key')->index();
            $table->string('npwp', 40)->nullable();
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('email')->nullable();
            $table->string('contact_person')->nullable();
            $table->unsignedSmallInteger('payment_terms_days')->default(30);
            $table->string('bank_name')->nullable();
            $table->text('bank_account')->nullable();   // terenkripsi
            $table->string('bank_holder')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('supplier_id')->constrained();
            $table->foreignId('warehouse_id')->constrained();
            $table->date('order_date');
            $table->date('expected_date')->nullable();
            $table->string('status', 20)->default('draft'); // draft | pending_approval | approved | partial | received | closed | cancelled
            $table->string('subject')->nullable();
            $table->text('terms')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('approval_note')->nullable();
            $this->money($table);
            $table->timestamps();
            $table->index(['status', 'expected_date']);
        });

        Schema::create('purchase_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained();
            $this->line($table);
            $table->decimal('qty_received', 12, 2)->default(0);
            $table->decimal('qty_billed', 12, 2)->default(0);
            $table->unsignedSmallInteger('sort')->default(0);
        });

        Schema::table('stock_receipts', function (Blueprint $table) {
            $table->foreignId('purchase_order_id')->nullable()->after('warehouse_id')->constrained()->nullOnDelete();
        });
        Schema::table('stock_receipt_lines', function (Blueprint $table) {
            $table->foreignId('purchase_order_line_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::create('supplier_bills', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->string('supplier_invoice_no', 80);
            $table->foreignId('supplier_id')->constrained();
            $table->foreignId('purchase_order_id')->nullable()->constrained()->nullOnDelete();
            $table->date('bill_date');
            $table->date('due_date');
            $table->string('status', 8)->default('draft');   // draft | hold | open | void
            $table->string('tax_invoice_no')->nullable();      // faktur pajak masukan dari pemasok
            $table->decimal('variance', 15, 2)->default(0);    // selisih harga dibanding pesanan pembelian
            $table->string('hold_reason')->nullable();
            $table->string('void_reason')->nullable();
            $table->text('notes')->nullable();
            $this->money($table);
            $table->decimal('paid_total', 15, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('posted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['supplier_id', 'supplier_invoice_no']);
            $table->index(['status', 'due_date']);
        });

        Schema::create('supplier_bill_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_bill_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_order_line_id')->nullable()->constrained()->nullOnDelete();
            $this->line($table);
            $table->unsignedSmallInteger('sort')->default(0);
        });

        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('supplier_id')->constrained();
            $table->date('paid_on');
            $table->string('method', 12)->default('transfer');
            $table->string('reference')->nullable();
            $table->decimal('amount', 15, 2)->default(0);
            $table->string('status', 10)->default('pending'); // pending | paid | cancelled
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('supplier_payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_bill_id')->constrained();
            $table->decimal('amount', 15, 2);
        });
    }

    public function down(): void
    {
        Schema::table('stock_receipt_lines', fn (Blueprint $table) => $table->dropConstrainedForeignId('purchase_order_line_id'));
        Schema::table('stock_receipts', fn (Blueprint $table) => $table->dropConstrainedForeignId('purchase_order_id'));
        foreach (['supplier_payment_allocations', 'supplier_payments', 'supplier_bill_lines', 'supplier_bills', 'purchase_order_lines', 'purchase_orders', 'suppliers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
