<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_order_lines', fn (Blueprint $t) => $t->unsignedBigInteger('total_cost_minor')->nullable());
    }

    public function down(): void
    {
        Schema::table('sales_order_lines', fn (Blueprint $t) => $t->dropColumn('total_cost_minor'));
    }
};
