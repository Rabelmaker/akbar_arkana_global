<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_stock_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('variant_key')->default(0);
            $table->foreignId('inventory_item_id')->unique()->constrained()->restrictOnDelete();
            $table->unique(['merchant_id', 'product_id', 'variant_key'], 'product_stock_scope_uq');
        });
        DB::table('products')->where('type', 'non_stock')->update(['type' => 'retail']);
    }

    public function down(): void
    {
        Schema::dropIfExists('product_stock_items');
    }
};
