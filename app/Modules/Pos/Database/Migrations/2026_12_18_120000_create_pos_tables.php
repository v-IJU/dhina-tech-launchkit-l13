<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sales made at the till. Every row gets a UUID on the device, is saved offline and pushed
 * later; the server stores it once (same UUID again = "duplicate", never a second row).
 * Money is whole paise. *_at = till time, synced_at = when the server received it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('pos_pin_hash', 128)->nullable();   // PBKDF2-SHA256, so the till can check a PIN offline
            $table->string('pos_pin_salt', 64)->nullable();
        });

        Schema::create('pos_shifts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('store_id')->constrained();
            $table->foreignId('register_id')->constrained('pos_registers');
            $table->foreignId('opened_by')->constrained('users');
            $table->foreignId('closed_by')->nullable()->constrained('users');
            $table->dateTime('opened_at', 3);
            $table->dateTime('closed_at', 3)->nullable();
            $table->bigInteger('opening_float')->default(0);
            $table->bigInteger('expected_cash')->nullable();
            $table->bigInteger('counted_cash')->nullable();
            $table->bigInteger('difference')->nullable();
            $table->string('status', 10)->default('open');
            $table->timestamp('synced_at', 3)->nullable();
            $table->index(['register_id', 'opened_at']);
        });

        Schema::create('pos_sales', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('store_id')->constrained();
            $table->foreignId('register_id')->constrained('pos_registers');
            $table->uuid('shift_id')->nullable();
            $table->string('invoice_no', 40);
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('customer_gstin', 15)->nullable();
            $table->foreignId('cashier_id')->constrained('users');
            $table->string('status', 20)->default('completed'); // completed voided partly_returned returned
            $table->bigInteger('subtotal');
            $table->bigInteger('discount_total')->default(0);
            $table->bigInteger('taxable_total')->default(0);
            $table->bigInteger('cgst_total')->default(0);
            $table->bigInteger('sgst_total')->default(0);
            $table->bigInteger('igst_total')->default(0);
            $table->bigInteger('cess_total')->default(0);
            $table->bigInteger('round_off')->default(0);
            $table->bigInteger('total');
            $table->bigInteger('paid_total');
            $table->bigInteger('change_given')->default(0);
            $table->string('note')->nullable();
            $table->dateTime('sold_at', 3);
            $table->dateTime('voided_at', 3)->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users');
            $table->string('void_reason')->nullable();
            $table->timestamp('synced_at', 3)->nullable();
            $table->unique(['register_id', 'invoice_no']);
            $table->index(['store_id', 'sold_at']);
            $table->index('shift_id');
        });

        Schema::create('pos_sale_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('sale_id');
            $table->unsignedSmallInteger('line_no');
            $table->foreignId('variant_id')->constrained('catalog_variants');
            $table->string('name');
            $table->string('sku', 64);
            $table->string('hsn_code', 8)->nullable();
            $table->decimal('quantity', 12, 3);
            $table->bigInteger('unit_price');
            $table->bigInteger('list_price');
            $table->bigInteger('discount')->default(0);
            $table->unsignedInteger('tax_rate_bp')->default(0);
            $table->unsignedInteger('cess_bp')->default(0);
            $table->bigInteger('taxable_value');
            $table->bigInteger('cgst')->default(0);
            $table->bigInteger('sgst')->default(0);
            $table->bigInteger('igst')->default(0);
            $table->bigInteger('cess')->default(0);
            $table->bigInteger('line_total');
            $table->decimal('returned_qty', 12, 3)->default(0);
            $table->foreign('sale_id')->references('id')->on('pos_sales')->cascadeOnDelete();
            $table->index(['variant_id', 'sale_id']);
        });

        Schema::create('pos_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('sale_id');
            $table->string('method', 20);                      // cash card upi store_credit other
            $table->bigInteger('amount');
            $table->string('reference', 80)->nullable();
            $table->dateTime('received_at', 3);
            $table->foreign('sale_id')->references('id')->on('pos_sales')->cascadeOnDelete();
            $table->index(['method', 'received_at']);
        });

        Schema::create('pos_returns', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('original_sale_id');
            $table->string('credit_note_no', 40);
            $table->foreignId('store_id')->constrained();
            $table->foreignId('register_id')->constrained('pos_registers');
            $table->uuid('shift_id')->nullable();
            $table->foreignId('cashier_id')->constrained('users');
            $table->string('reason', 120);
            $table->string('refund_method', 20);
            $table->bigInteger('taxable_total')->default(0);
            $table->bigInteger('cgst_total')->default(0);
            $table->bigInteger('sgst_total')->default(0);
            $table->bigInteger('igst_total')->default(0);
            $table->bigInteger('cess_total')->default(0);
            $table->bigInteger('total');
            $table->dateTime('returned_at', 3);
            $table->timestamp('synced_at', 3)->nullable();
            $table->foreign('original_sale_id')->references('id')->on('pos_sales');
            $table->unique(['register_id', 'credit_note_no']);
            $table->index(['store_id', 'returned_at']);
        });

        Schema::create('pos_return_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('return_id');
            $table->uuid('sale_line_id');
            $table->decimal('quantity', 12, 3);
            $table->bigInteger('taxable_value');
            $table->bigInteger('cgst')->default(0);
            $table->bigInteger('sgst')->default(0);
            $table->bigInteger('igst')->default(0);
            $table->bigInteger('cess')->default(0);
            $table->bigInteger('amount');
            $table->boolean('restock')->default(true);
            $table->foreign('return_id')->references('id')->on('pos_returns')->cascadeOnDelete();
            $table->foreign('sale_line_id')->references('id')->on('pos_sale_lines');
        });

        Schema::create('pos_sync_batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('register_id')->constrained('pos_registers')->cascadeOnDelete();
            $table->json('counts')->nullable();
            $table->unsignedInteger('duration_ms')->default(0);
            $table->timestamp('received_at', 3);
        });

        Schema::create('pos_sync_errors', function (Blueprint $table) {
            $table->id();
            $table->uuid('batch_id')->nullable();
            $table->foreignId('register_id')->nullable()->constrained('pos_registers')->nullOnDelete();
            $table->string('record_type', 20);
            $table->string('record_id', 36)->nullable();
            $table->string('error');
            $table->json('payload')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index('resolved_at');
        });
    }

    public function down(): void
    {
        foreach (['pos_sync_errors', 'pos_sync_batches', 'pos_return_lines', 'pos_returns', 'pos_payments', 'pos_sale_lines', 'pos_sales', 'pos_shifts'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['pos_pin_hash', 'pos_pin_salt']));
    }
};
