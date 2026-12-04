<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_packaging', fn (Blueprint $table) => $table->decimal('selling_price', 12, 2)->nullable());
        Schema::create('variant_packaging', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inventory_item_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 4)->default(1);
            $table->decimal('selling_price', 12, 2)->nullable();
            $table->unique(['merchant_id', 'product_variant_id', 'inventory_item_id'], 'variant_packaging_choice_uq');
        });
        Schema::table('addon_options', fn (Blueprint $table) => $table->string('unit', 32)->default('pcs'));
        Schema::create('addon_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('addon_option_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inventory_item_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 4);
            $table->unique(['merchant_id', 'addon_option_id', 'inventory_item_id'], 'addon_component_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('addon_components');
        Schema::table('addon_options', fn (Blueprint $table) => $table->dropColumn('unit'));
        Schema::dropIfExists('variant_packaging');
        Schema::table('product_packaging', fn (Blueprint $table) => $table->dropColumn('selling_price'));
    }
};
