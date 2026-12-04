<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_specialty')->default(false);
        });
        Schema::table('merchants', function (Blueprint $table) {
            $table->boolean('tax_enabled')->default(true);
            $table->unsignedInteger('tax_rate_bps')->default(1100);
            $table->unsignedSmallInteger('receipt_width')->default(80);
            $table->string('qris_mode', 16)->default('manual');
        });
        Schema::table('sales_orders', function (Blueprint $table) {
            $table->unsignedBigInteger('tax_minor')->default(0);
            $table->unsignedInteger('tax_rate_bps')->default(0);
            $table->json('bill_snapshot')->nullable();
        });
        Schema::create('qris_payment_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('sales_orders')->cascadeOnDelete();
            $table->string('status', 20)->default('awaiting_proof');
            $table->string('request_id', 32);
            $table->string('proof_hash', 64)->nullable();
            $table->string('qr_path')->nullable();
            $table->string('proof_path')->nullable();
            $table->string('reason', 500)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['order_id', 'request_id']);
            $table->index(['order_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qris_payment_attempts');
        Schema::table('sales_orders', fn (Blueprint $t) => $t->dropColumn(['tax_minor', 'tax_rate_bps', 'bill_snapshot']));
        Schema::table('merchants', fn (Blueprint $t) => $t->dropColumn(['tax_enabled', 'tax_rate_bps', 'receipt_width', 'qris_mode']));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['is_featured', 'is_specialty']));
    }
};
