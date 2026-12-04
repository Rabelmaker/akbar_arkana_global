<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_items', function (Blueprint $table) {
            $table->decimal('selling_price', 12, 2)->default(0);
            $table->decimal('cost_price', 12, 2)->nullable();
        });
        foreach (['product_packaging', 'variant_packaging'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->boolean('use_master_price')->default(false);
                $table->boolean('price_included')->default(true);
            });
        }
        Schema::table('product_variants', fn (Blueprint $table) => $table->boolean('custom_configuration')->default(false));
        DB::table('product_variants')->where(fn ($q) => $q->whereNotNull('selling_price')->orWhereNotNull('cost_price')->orWhereIn('id', DB::table('variant_packaging')->select('product_variant_id')))->update(['custom_configuration' => true]);
    }

    public function down(): void
    {
        Schema::table('product_variants', fn (Blueprint $table) => $table->dropColumn('custom_configuration'));
        foreach (['product_packaging', 'variant_packaging'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn(['use_master_price', 'price_included']));
        }
        Schema::table('inventory_items', fn (Blueprint $table) => $table->dropColumn(['selling_price', 'cost_price']));
    }
};
