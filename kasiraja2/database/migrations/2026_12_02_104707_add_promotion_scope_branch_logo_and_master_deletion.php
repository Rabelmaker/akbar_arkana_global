<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_promotions', function (Blueprint $table) {
            $table->string('product_scope', 16)->default('all');
            $table->json('product_ids')->nullable();
            $table->softDeletes();
        });
        Schema::table('public_menu_links', fn (Blueprint $table) => $table->softDeletes());
        Schema::table('customers', fn (Blueprint $table) => $table->softDeletes());
        Schema::table('merchants', fn (Blueprint $table) => $table->uuid('logo_key')->nullable());
    }

    public function down(): void
    {
        Schema::table('sales_promotions', fn (Blueprint $table) => $table->dropColumn(['product_scope', 'product_ids', 'deleted_at']));
        Schema::table('public_menu_links', fn (Blueprint $table) => $table->dropSoftDeletes());
        Schema::table('customers', fn (Blueprint $table) => $table->dropSoftDeletes());
        Schema::table('merchants', fn (Blueprint $table) => $table->dropColumn('logo_key'));
    }
};
