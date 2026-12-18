<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stores, their tills (registers) and each till's own invoice numbering.
 * A till numbers its own invoices offline, so two tills can never clash.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();           // DEL1, printed in invoice numbers
            $table->string('name');
            $table->string('address')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('gstin', 15)->nullable();
            $table->char('state_code', 2)->nullable();       // GST state code: same state = CGST + SGST
            $table->string('timezone', 40)->default('Asia/Kolkata');
            $table->text('receipt_header')->nullable();
            $table->text('receipt_footer')->nullable();
            $table->boolean('allow_negative_stock')->default(true);
            $table->unsignedSmallInteger('max_offline_hours')->default(72);
            $table->boolean('is_active')->default(true);
            $table->timestamps(3);
            $table->softDeletes('deleted_at', 3);
            $table->index('updated_at');
        });

        Schema::create('store_user', function (Blueprint $table) {
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['store_id', 'user_id']);
        });

        Schema::create('pos_registers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained();
            $table->string('code', 10);                       // T1
            $table->string('name', 60);
            $table->string('device_label', 120)->nullable();
            $table->string('status', 20)->default('active');  // active | disabled
            $table->string('activation_code_hash', 64)->nullable(); // one-time code shown in the back office
            $table->timestamp('activation_expires_at')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps(3);
            $table->unique(['store_id', 'code']);
        });

        Schema::create('pos_invoice_series', function (Blueprint $table) {
            $table->id();
            $table->foreignId('register_id')->constrained('pos_registers')->cascadeOnDelete();
            $table->string('kind', 20);                        // sale | credit_note
            $table->char('financial_year', 7);                 // 2026-27
            $table->string('prefix', 30);                      // DEL1-T1-2627-
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
            $table->unique(['register_id', 'kind', 'financial_year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_invoice_series');
        Schema::dropIfExists('pos_registers');
        Schema::dropIfExists('store_user');
        Schema::dropIfExists('stores');
    }
};
