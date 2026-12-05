<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fulfillment_packaging', function (Blueprint $t) {
            $t->id();
            $t->foreignId('merchant_id')->constrained();
            $t->foreignId('product_id')->constrained();
            $t->unsignedBigInteger('variant_key')->default(0);
            $t->string('fulfillment', 16);
            $t->foreignId('inventory_item_id')->nullable()->constrained('inventory_items');
            $t->decimal('quantity', 14, 4)->default(1);
            $t->boolean('price_included')->default(true);
            $t->unique(['merchant_id', 'product_id', 'variant_key', 'fulfillment'], 'fulfillment_packaging_unique');
        });
        Schema::table('sales_order_lines', function (Blueprint $t) {
            $t->unsignedInteger('ready_quantity')->default(0);
            $t->unsignedInteger('kitchen_version')->default(0);
            $t->json('cost_snapshot')->nullable();
            $t->unsignedBigInteger('discount_minor')->default(0);
        });
        Schema::table('sales_orders', function (Blueprint $t) {
            $t->unsignedInteger('kitchen_print_count')->default(0);
        });
        Schema::table('inventory_items', function (Blueprint $t) {
            $t->string('asset_category', 80)->nullable();
            $t->string('asset_location', 120)->nullable();
            $t->unsignedInteger('asset_damaged')->default(0);
            $t->unsignedInteger('asset_missing')->default(0);
        });
        Schema::create('asset_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('merchant_id')->constrained();
            $t->foreignId('inventory_item_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->json('snapshot');
            $t->string('reason', 500);
            $t->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_events');
        Schema::table('inventory_items', fn (Blueprint $t) => $t->dropColumn(['asset_category', 'asset_location', 'asset_damaged', 'asset_missing']));
        Schema::table('sales_orders', fn (Blueprint $t) => $t->dropColumn('kitchen_print_count'));
        Schema::table('sales_order_lines', fn (Blueprint $t) => $t->dropColumn(['ready_quantity', 'kitchen_version', 'cost_snapshot', 'discount_minor']));
        Schema::dropIfExists('fulfillment_packaging');
    }
};
