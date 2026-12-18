<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catalog for the POS: a product is what customers recognise, a variant is what is
 * scanned, priced and stocked. Money is whole paise (BIGINT), tax rates basis points.
 * updated_at has millisecond precision: tills pull "everything changed since".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('catalog_categories')->nullOnDelete();
            $table->string('name', 120);
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('color', 7)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps(3);
            $table->softDeletes('deleted_at', 3);
            $table->index('updated_at');
        });

        Schema::create('catalog_tax_rates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);                        // GST 18%
            $table->unsignedInteger('rate_bp');                // 18% = 1800
            $table->unsignedInteger('cess_bp')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps(3);
            $table->softDeletes('deleted_at', 3);
            $table->index('updated_at');
        });

        Schema::create('catalog_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->nullable()->constrained('catalog_categories')->nullOnDelete();
            $table->string('name');
            $table->string('hsn_code', 8)->nullable();
            $table->foreignId('tax_rate_id')->constrained('catalog_tax_rates');
            $table->string('unit', 10)->default('pcs');        // pcs | kg | ltr | m
            $table->boolean('sold_by_weight')->default(false);
            $table->boolean('track_stock')->default(true);
            $table->string('image_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps(3);
            $table->softDeletes('deleted_at', 3);
            $table->index('updated_at');
        });

        Schema::create('catalog_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('catalog_products')->cascadeOnDelete();
            $table->string('sku', 64)->unique();
            $table->string('name', 191)->default('');          // "Blue / M"; empty for single-variant products
            $table->unsignedBigInteger('price');               // paise
            $table->unsignedBigInteger('mrp')->nullable();
            $table->unsignedBigInteger('cost')->nullable();    // never sent to tills
            $table->boolean('prices_include_tax')->default(true);
            $table->foreignId('tax_rate_id')->nullable()->constrained('catalog_tax_rates');
            $table->boolean('is_active')->default(true);
            $table->timestamps(3);
            $table->softDeletes('deleted_at', 3);
            $table->index('updated_at');
        });

        Schema::create('catalog_barcodes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('variant_id')->constrained('catalog_variants')->cascadeOnDelete();
            $table->string('barcode', 64)->unique();
            $table->timestamps(3);
            $table->softDeletes('deleted_at', 3);
            $table->index('updated_at');
        });

        Schema::create('catalog_store_prices', function (Blueprint $table) {
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->constrained('catalog_variants')->cascadeOnDelete();
            $table->unsignedBigInteger('price');
            $table->timestamps(3);
            $table->primary(['store_id', 'variant_id']);
            $table->index('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_store_prices');
        Schema::dropIfExists('catalog_barcodes');
        Schema::dropIfExists('catalog_variants');
        Schema::dropIfExists('catalog_products');
        Schema::dropIfExists('catalog_tax_rates');
        Schema::dropIfExists('catalog_categories');
    }
};
