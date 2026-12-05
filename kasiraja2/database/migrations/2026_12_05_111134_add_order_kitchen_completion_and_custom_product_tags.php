<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            $table->timestamp('kitchen_completed_at')->nullable();
            $table->unsignedInteger('kitchen_version')->default(0);
            $table->index(['merchant_id', 'kitchen_completed_at'], 'orders_kitchen_history');
        });
        Schema::table('products', fn (Blueprint $table) => $table->json('custom_tags')->nullable());
    }

    public function down(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            $table->dropIndex('orders_kitchen_history');
            $table->dropColumn(['kitchen_completed_at', 'kitchen_version']);
        });
        Schema::table('products', fn (Blueprint $table) => $table->dropColumn('custom_tags'));
    }
};
