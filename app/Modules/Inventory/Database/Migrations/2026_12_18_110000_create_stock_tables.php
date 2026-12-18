<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stock is a ledger: every change is one stock_movements row. stock_levels is the running
 * total, kept in the same transaction (inventory:rebuild recalculates it from the ledger).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->uuid('id')->primary();                     // made on the till for sales and returns
            $table->foreignId('store_id')->constrained();
            $table->foreignId('variant_id')->constrained('catalog_variants');
            $table->decimal('qty_change', 12, 3);              // negative = out
            $table->string('reason', 20);                      // opening sale return void adjustment damage transfer_in transfer_out purchase
            $table->string('source_type', 40)->nullable();
            $table->string('source_id', 36)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('register_id')->nullable()->constrained('pos_registers')->nullOnDelete();
            $table->string('note')->nullable();
            $table->dateTime('occurred_at', 3);
            $table->timestamp('created_at', 3)->nullable();
            $table->index(['store_id', 'variant_id', 'occurred_at']);
            $table->index(['source_type', 'source_id']);
        });

        Schema::create('stock_levels', function (Blueprint $table) {
            $table->foreignId('store_id')->constrained();
            $table->foreignId('variant_id')->constrained('catalog_variants')->cascadeOnDelete();
            $table->decimal('quantity', 12, 3)->default(0);    // can go below zero
            $table->decimal('low_stock_at', 12, 3)->nullable();
            $table->timestamp('updated_at', 3)->nullable();
            $table->primary(['store_id', 'variant_id']);
            $table->index('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_levels');
        Schema::dropIfExists('stock_movements');
    }
};
