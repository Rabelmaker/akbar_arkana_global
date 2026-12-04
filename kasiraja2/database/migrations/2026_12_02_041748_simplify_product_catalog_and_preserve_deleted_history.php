<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('has_variants')->default(false);
            $table->softDeletes();
        });
        foreach (['addon_groups', 'addon_options'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->softDeletes());
        }
        foreach (['product_packaging', 'variant_packaging'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->decimal('cost_price', 12, 2)->nullable());
        }
        Schema::table('sales_order_lines', fn (Blueprint $table) => $table->unsignedBigInteger('unit_cost_minor')->nullable());
        DB::table('products')->whereIn('id', DB::table('product_variants')->select('product_id')->where('is_active', true))->update(['has_variants' => true]);
    }

    public function down(): void
    {
        Schema::table('sales_order_lines', fn (Blueprint $table) => $table->dropColumn('unit_cost_minor'));
        foreach (['product_packaging', 'variant_packaging'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('cost_price'));
        }
        foreach (['addon_groups', 'addon_options'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropSoftDeletes());
        }
        Schema::table('products', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn('has_variants');
        });
    }
};
