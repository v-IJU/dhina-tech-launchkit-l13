<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every selling price a variant has had, and from when. Lets the back office tell which till
 * sales were charged a price that was no longer current (a till that was offline when it changed).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_price_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('variant_id')->constrained('catalog_variants')->cascadeOnDelete();
            $table->unsignedBigInteger('price');               // paise
            $table->unsignedBigInteger('previous_price')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('changed_at', 3);
            $table->index(['variant_id', 'changed_at']);
        });

        // Start the history with today's prices, dated when each variant was created.
        DB::table('catalog_variants')->orderBy('id')->chunkById(500, function ($variants) {
            DB::table('catalog_price_history')->insert($variants->map(fn ($v) => [
                'variant_id' => $v->id,
                'price' => $v->price,
                'previous_price' => null,
                'user_id' => null,
                'changed_at' => $v->created_at ?? now()->format('Y-m-d H:i:s.v'),
            ])->all());
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_price_history');
    }
};
