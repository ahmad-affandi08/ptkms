<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_sequences', function (Blueprint $table) {
            $table->id();
            $table->string('prefix', 12);
            $table->unsignedSmallInteger('year');
            $table->unsignedInteger('last')->default(0);
            $table->unique(['prefix', 'year']);
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 24)->unique();
            $table->string('name');
            $table->string('name_key')->index();               // nama tanpa tanda baca/huruf besar: cek dobel antar sales
            $table->string('type', 16)->default('hospital');   // hospital | clinic | puskesmas | lab | distributor | government | other
            $table->string('address')->nullable();
            $table->string('city')->nullable();
            $table->string('province_code', 4)->nullable();
            $table->string('postal_code', 8)->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('email')->nullable();
            $table->string('npwp', 24)->nullable();
            $table->text('billing_address')->nullable();
            $table->unsignedSmallInteger('payment_terms_days')->default(30);
            $table->decimal('credit_limit', 15, 2)->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 12)->default('prospect'); // prospect | active | inactive
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index('owner_id');
        });

        Schema::create('customer_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('position')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('email')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });

        Schema::create('opportunities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('stage', 16)->default('lead');      // lead | qualified | proposal | negotiation | won | lost
            $table->decimal('amount', 15, 2)->default(0);
            $table->date('expected_close')->nullable();
            $table->string('source', 24)->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('lost_reason')->nullable();
            $table->foreignId('inquiry_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['stage', 'owner_id']);
        });

        Schema::create('crm_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('opportunity_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 12);                        // call | visit | whatsapp | email | demo | other
            $table->string('summary');
            $table->timestamp('happened_at');
            $table->date('next_follow_up')->nullable();
            $table->boolean('follow_up_done')->default(false);
            $table->timestamps();
            $table->index(['user_id', 'next_follow_up']);
        });
    }

    public function down(): void
    {
        foreach (['crm_activities', 'opportunities', 'customer_contacts', 'customers', 'document_sequences'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
