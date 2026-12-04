<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('sales_promotions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('merchant_id')->constrained()->restrictOnDelete();
            $table->string('kind', 16);
            $table->string('name', 150);
            $table->string('code', 50)->nullable();
            $table->string('type', 16);
            $table->unsignedBigInteger('value_units');
            $table->unsignedBigInteger('min_purchase_minor')->default(0);
            $table->unsignedBigInteger('max_discount_minor')->nullable();
            $table->unsignedInteger('max_uses')->nullable();
            $table->unsignedInteger('used_count')->default(0);
            $table->timestamp('start_date')->nullable();
            $table->timestamp('end_date')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->unique(['merchant_id', 'code']);
            $table->index(['merchant_id', 'kind', 'id']);
        });
        Schema::table('sales_orders', function (Blueprint $table): void {
            $table->foreignId('promotion_id')->nullable()->constrained('sales_promotions')->restrictOnDelete();
            $table->unsignedBigInteger('subtotal_minor')->nullable();
            $table->unsignedBigInteger('discount_minor')->default(0);
            $table->json('promotion_snapshot')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sales_orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('promotion_id');
            $table->dropColumn(['subtotal_minor', 'discount_minor', 'promotion_snapshot']);
        });
        Schema::dropIfExists('sales_promotions');
    }
};
