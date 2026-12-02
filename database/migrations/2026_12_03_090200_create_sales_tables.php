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

    public function up(): void
    {
        Schema::create('quotations', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('contact_id')->nullable()->constrained('customer_contacts')->nullOnDelete();
            $table->foreignId('opportunity_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('quote_date');
            $table->date('valid_until');
            $table->string('subject')->nullable();
            $table->string('status', 20)->default('draft');   // draft | pending_approval | approved | sent | accepted | rejected | expired | cancelled
            $table->string('approval_level', 8)->default('none'); // none | manager | director
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->string('approval_note')->nullable();
            $table->text('terms')->nullable();
            $table->text('notes')->nullable();
            $this->money($table);
            $table->timestamps();
            $table->index(['status', 'owner_id']);
        });

        Schema::create('quotation_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->decimal('qty', 12, 2);
            $table->string('unit', 16)->default('unit');
            $table->decimal('unit_price', 15, 2);
            $table->decimal('discount_pct', 5, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('cost', 15, 2)->default(0);        // harga pokok saat dibuat, untuk margin
            $table->decimal('line_total', 15, 2)->default(0);  // setelah diskon, sebelum pajak
            $table->unsignedSmallInteger('sort')->default(0);
        });

        Schema::create('sales_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('quotation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->constrained();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('customer_po_no')->nullable();
            $table->date('customer_po_date')->nullable();
            $table->date('order_date');
            $table->text('delivery_address')->nullable();
            $table->string('status', 12)->default('confirmed'); // confirmed | partial | delivered | closed | cancelled
            $table->text('notes')->nullable();
            $this->money($table);
            $table->timestamps();
            $table->index(['status', 'owner_id']);
        });

        Schema::create('sales_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->decimal('qty', 12, 2);
            $table->decimal('qty_delivered', 12, 2)->default(0);
            $table->decimal('qty_invoiced', 12, 2)->default(0);
            $table->string('unit', 16)->default('unit');
            $table->decimal('unit_price', 15, 2);
            $table->decimal('discount_pct', 5, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('line_total', 15, 2)->default(0);
            $table->unsignedSmallInteger('sort')->default(0);
        });

        Schema::create('delivery_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('sales_order_id')->constrained();
            $table->foreignId('warehouse_id')->constrained();
            $table->date('delivery_date');
            $table->string('status', 8)->default('draft');     // draft | shipped
            $table->string('carrier')->nullable();
            $table->string('vehicle_no')->nullable();
            $table->string('driver')->nullable();
            $table->string('received_by')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('delivery_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sales_order_line_id')->constrained();
            $table->foreignId('item_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('qty', 12, 2);
            $table->foreignId('batch_id')->nullable()->constrained('stock_batches')->nullOnDelete();
            $table->json('serials')->nullable();               // nomor seri yang dikirim
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('sales_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('delivery_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('customer_id')->constrained();
            $table->date('invoice_date');
            $table->date('due_date');
            $table->string('status', 8)->default('issued');    // issued | void
            $table->string('tax_invoice_no')->nullable();      // nomor faktur pajak (e-Faktur/Coretax), diisi manual dulu
            $table->text('notes')->nullable();
            $table->string('void_reason')->nullable();
            $this->money($table);
            $table->decimal('paid_total', 15, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['customer_id', 'due_date']);
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sales_order_line_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->decimal('qty', 12, 2);
            $table->string('unit', 16)->default('unit');
            $table->decimal('unit_price', 15, 2);
            $table->decimal('discount_pct', 5, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('line_total', 15, 2)->default(0);
        });

        Schema::create('invoice_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->date('paid_on');
            $table->decimal('amount', 15, 2);
            $table->string('method', 12)->default('transfer'); // transfer | cash | giro | other
            $table->string('reference')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['invoice_payments', 'invoice_lines', 'invoices', 'delivery_order_lines', 'delivery_orders', 'sales_order_lines', 'sales_orders', 'quotation_lines', 'quotations'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
