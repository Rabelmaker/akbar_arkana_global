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
        Schema::create('platform_cash_entries', function (Blueprint $table) {
            $table->id();
            $table->string('request_key', 32)->unique();
            $table->string('request_hash', 64);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('user_name');
            $table->string('title', 150);
            $table->string('direction', 3);
            $table->string('method', 20);
            $table->string('category', 30);
            $table->unsignedBigInteger('amount_minor');
            $table->string('notes', 1000)->nullable();
            $table->boolean('is_demo')->default(false);
            $table->timestamp('occurred_at');
            $table->foreignId('replaces_id')->nullable()->unique()->constrained('platform_cash_entries')->restrictOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('voided_by_name')->nullable();
            $table->string('void_reason', 255)->nullable();
            $table->string('void_request_key', 32)->nullable()->unique();
            $table->timestamp('created_at');
            $table->index(['is_demo', 'occurred_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('platform_cash_entries');
    }
};
