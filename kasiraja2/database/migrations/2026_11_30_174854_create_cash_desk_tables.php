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
        Schema::create('cashier_shifts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('merchant_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('cashier_name');
            $table->foreignId('active_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 80);
            $table->unsignedBigInteger('opening_minor');
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('closed_by_name')->nullable();
            $table->unsignedBigInteger('actual_minor')->nullable();
            $table->bigInteger('difference_minor')->nullable();
            $table->text('notes')->nullable();
            $table->json('closing_summary')->nullable();
            $table->char('request_id', 32);
            $table->char('request_hash', 64);
            $table->char('close_request_id', 32)->nullable();
            $table->char('close_request_hash', 64)->nullable();
            $table->foreignId('next_shift_id')->nullable()->constrained('cashier_shifts')->restrictOnDelete();
            $table->unique(['merchant_id', 'active_user_id']);
            $table->unique(['merchant_id', 'request_id']);
            $table->index(['merchant_id', 'opened_at']);
        });

        Schema::create('cashflow_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('merchant_id')->constrained()->restrictOnDelete();
            $table->foreignId('shift_id')->nullable()->constrained('cashier_shifts')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name');
            $table->string('title', 150);
            $table->string('direction', 3);
            $table->string('method', 20);
            $table->string('category', 30);
            $table->unsignedBigInteger('amount_minor');
            $table->text('notes')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamp('created_at');
            $table->char('request_id', 32);
            $table->char('request_hash', 64);
            $table->foreignId('replaces_id')->nullable()->unique()->constrained('cashflow_entries')->restrictOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('voided_by_name')->nullable();
            $table->string('void_reason', 255)->nullable();
            $table->char('void_request_id', 32)->nullable();
            $table->unique(['merchant_id', 'request_id']);
            $table->index(['merchant_id', 'occurred_at']);
            $table->index(['shift_id', 'voided_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cashflow_entries');
        Schema::dropIfExists('cashier_shifts');
    }
};
