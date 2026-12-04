<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('stock_units')->default(0);
        });

        Schema::create('inventory_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inventory_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->char('request_id', 32);
            $table->bigInteger('delta_units');
            $table->unsignedBigInteger('balance_units');
            $table->string('unit', 32);
            $table->string('note', 255);
            $table->timestamp('created_at');
            $table->index(['inventory_item_id', 'id']);
            $table->unique(['inventory_item_id', 'request_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_movements');
        Schema::table('inventory_items', fn (Blueprint $table) => $table->dropColumn('stock_units'));
    }
};
