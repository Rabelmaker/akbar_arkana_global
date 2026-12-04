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
        Schema::create('subscription_payment_reversals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_event_id')->unique()->constrained('platform_subscription_events')->restrictOnDelete();
            $table->foreignId('reversal_event_id')->unique()->constrained('platform_subscription_events')->restrictOnDelete();
            $table->foreignId('cash_entry_id')->nullable()->unique()->constrained('platform_cash_entries')->restrictOnDelete();
            $table->timestamp('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscription_payment_reversals');
    }
};
