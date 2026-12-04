<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_promotions', function (Blueprint $t) {
            $t->unsignedTinyInteger('rules_version')->default(1);
        });
        Schema::create('sales_order_promotions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained('sales_orders')->cascadeOnDelete();
            $t->foreignId('promotion_id')->nullable()->constrained('sales_promotions');
            $t->json('snapshot');
            $t->unique(['order_id', 'promotion_id']);
        });
        Schema::create('order_notification_reads', function (Blueprint $t) {
            $t->id();
            $t->foreignId('merchant_id')->constrained('merchants')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->unsignedBigInteger('last_event_id')->default(0);
            $t->unique(['merchant_id', 'user_id']);
        });
        Schema::create('store_guide_progress', function (Blueprint $t) {
            $t->id();
            $t->foreignId('merchant_id')->constrained('merchants')->cascadeOnDelete();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->json('skipped');
            $t->boolean('dismissed')->default(false);
            $t->timestamps();
            $t->unique(['merchant_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_notification_reads');
        Schema::dropIfExists('store_guide_progress');
        Schema::dropIfExists('sales_order_promotions');
        Schema::table('sales_promotions', fn (Blueprint $t) => $t->dropColumn('rules_version'));
    }
};
