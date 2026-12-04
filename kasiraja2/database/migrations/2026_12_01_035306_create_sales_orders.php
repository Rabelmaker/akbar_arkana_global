<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('sales_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('merchant_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('cashier_name');
            $table->foreignId('opened_shift_id')->constrained('cashier_shifts')->restrictOnDelete();
            $table->foreignId('paid_shift_id')->nullable()->constrained('cashier_shifts')->restrictOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('customer_name')->nullable();
            $table->foreignId('table_id')->nullable()->constrained('dining_tables')->nullOnDelete();
            $table->string('table_name')->nullable();
            $table->string('method', 20);
            $table->string('status', 20)->default('queued');
            $table->string('payment_status', 20)->default('pending');
            $table->unsignedBigInteger('total_minor');
            $table->unsignedBigInteger('received_minor')->nullable();
            $table->text('notes')->nullable();
            $table->json('stock_snapshot');
            $table->char('request_id', 32);
            $table->char('request_hash', 64);
            $table->char('payment_request_id', 32)->nullable();
            $table->char('payment_hash', 64)->nullable();
            $table->char('reversal_request_id', 32)->nullable();
            $table->char('reversal_hash', 64)->nullable();
            $table->string('reversal_reason', 255)->nullable();
            $table->string('reversed_by_name')->nullable();
            $table->timestamp('created_at');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->timestamp('updated_at');
            $table->unique(['merchant_id', 'request_id']);
            $table->index(['merchant_id', 'created_at']);
        });
        Schema::create('sales_order_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('sales_orders')->cascadeOnDelete();
            $table->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $table->string('product_name', 150);
            $table->string('sku', 64);
            $table->string('variant_name', 120)->nullable();
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_minor');
            $table->unsignedBigInteger('total_minor');
            $table->json('addons');
        });
        Schema::table('cashflow_entries', function (Blueprint $table): void {
            $table->foreignId('order_id')->nullable()->constrained('sales_orders')->restrictOnDelete();
            $table->string('source', 20)->default('manual');
            $table->unique(['order_id', 'source']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('cashflow_entries', function (Blueprint $table): void {
            $table->dropUnique(['order_id', 'source']);
            $table->dropConstrainedForeignId('order_id');
            $table->dropColumn('source');
        });
        Schema::dropIfExists('sales_order_lines');
        Schema::dropIfExists('sales_orders');
    }
};
