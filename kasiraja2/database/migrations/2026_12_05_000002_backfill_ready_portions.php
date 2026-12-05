<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('sales_order_lines')->whereIn('order_id', DB::table('sales_orders')->select('id')->whereIn('status', ['ready', 'completed']))->update(['ready_quantity' => DB::raw('quantity')]);
    }

    public function down(): void
    { /* Readiness cannot be safely inferred backwards after live kitchen updates. */
    }
};
