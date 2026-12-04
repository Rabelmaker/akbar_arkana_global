<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            $table->string('status', 32)->default('queued')->change();
        });
    }

    public function down(): void
    { /* Keep width to preserve existing fulfillment statuses. */
    }
};
