<?php

use App\Domains\Operations\InventoryUnits;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_promotions', fn (Blueprint $t) => $t->json('gift_rules')->nullable());
        Schema::table('sales_order_lines', function (Blueprint $t) {
            $t->boolean('is_gift')->default(false);
            $t->unsignedBigInteger('gift_promotion_id')->nullable();
        });
        InventoryUnits::seed();
    }

    public function down(): void
    {
        Schema::table('sales_order_lines', fn (Blueprint $t) => $t->dropColumn(['is_gift', 'gift_promotion_id']));
        Schema::table('sales_promotions', fn (Blueprint $t) => $t->dropColumn('gift_rules'));
    }
};
