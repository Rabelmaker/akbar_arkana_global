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
        Schema::create('customer_order_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('merchant_id')->constrained()->restrictOnDelete();
            $table->foreignId('public_menu_link_id')->constrained()->restrictOnDelete();
            $table->foreignId('table_id')->nullable()->constrained('dining_tables')->restrictOnDelete();
            $table->string('customer_name', 80);
            $table->string('notes', 500)->nullable();
            $table->json('items');
            $table->json('lines');
            $table->unsignedBigInteger('total_minor');
            $table->char('request_id', 32);
            $table->char('request_hash', 64);
            $table->char('tracking_hash', 64)->unique();
            $table->string('status', 16)->default('pending');
            $table->foreignId('order_id')->nullable()->unique()->constrained('sales_orders')->restrictOnDelete();
            $table->string('rejection_reason', 255)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['public_menu_link_id', 'request_id'], 'customer_requests_idempotency');
            $table->index(['merchant_id', 'status', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('customer_order_requests');
    }
};
