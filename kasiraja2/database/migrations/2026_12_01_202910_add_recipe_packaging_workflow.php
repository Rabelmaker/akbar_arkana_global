<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('inventory_units')) {
            Schema::create('inventory_units', function (Blueprint $table) {
                $table->string('code', 32)->primary();
                $table->string('name', 80);
            });
        }
        foreach (['g' => 'Gram', 'kg' => 'Kilogram', 'mg' => 'Miligram', 'ml' => 'Mililiter', 'l' => 'Liter', 'pcs' => 'Buah / pcs', 'butir' => 'Butir', 'porsi' => 'Porsi', 'lembar' => 'Lembar', 'pack' => 'Pak', 'botol' => 'Botol', 'sachet' => 'Sachet', 'ikat' => 'Ikat', 'sdt' => 'Sendok teh', 'sdm' => 'Sendok makan'] as $code => $name) {
            DB::table('inventory_units')->insertOrIgnore(compact('code', 'name'));
        }
        if (! Schema::hasColumn('inventory_items', 'is_asset')) {
            Schema::table('inventory_items', function (Blueprint $table) {
                $table->boolean('is_asset')->default(false);
                $table->string('size', 40)->nullable();
                $table->string('note', 1000)->nullable();
            });
        }
        if (! Schema::hasTable('product_packaging')) {
            Schema::create('product_packaging', function (Blueprint $table) {
                $table->id();
                $table->foreignId('merchant_id')->constrained()->cascadeOnDelete();
                $table->foreignId('product_id')->constrained()->cascadeOnDelete();
                $table->foreignId('inventory_item_id')->constrained()->restrictOnDelete();
                $table->decimal('quantity', 14, 4)->default(1);
                $table->unique(['merchant_id', 'product_id', 'inventory_item_id'], 'product_packaging_choice_uq');
            });
        }
        if (! Schema::hasIndex('product_packaging', 'product_packaging_choice_uq')) {
            Schema::table('product_packaging', fn (Blueprint $table) => $table->unique(['merchant_id', 'product_id', 'inventory_item_id'], 'product_packaging_choice_uq'));
        }
        foreach (DB::table('recipe_components as r')->join('inventory_items as i', 'i.id', '=', 'r.inventory_item_id')->where('i.kind', 'packaging')->whereNull('r.archived_at')->get(['r.*']) as $component) {
            DB::table('product_packaging')->insertOrIgnore(['merchant_id' => $component->merchant_id, 'product_id' => $component->product_id, 'inventory_item_id' => $component->inventory_item_id, 'quantity' => $component->quantity]);
        }
        if (! Schema::hasColumn('sales_order_lines', 'packaging_item_id')) {
            Schema::table('sales_order_lines', function (Blueprint $table) {
                $table->foreignId('packaging_item_id')->nullable()->constrained('inventory_items')->restrictOnDelete();
                $table->string('packaging_name', 200)->nullable();
                $table->boolean('packaging_is_asset')->default(false);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sales_order_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('packaging_item_id');
            $table->dropColumn(['packaging_name', 'packaging_is_asset']);
        });
        Schema::dropIfExists('product_packaging');
        Schema::table('inventory_items', fn (Blueprint $table) => $table->dropColumn(['is_asset', 'size', 'note']));
        Schema::dropIfExists('inventory_units');
    }
};
