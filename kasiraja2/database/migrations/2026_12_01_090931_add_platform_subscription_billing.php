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
        Schema::table('subscription_plans', function (Blueprint $table): void {
            $table->unsignedBigInteger('price_minor')->default(0);
            $table->unsignedInteger('billing_days')->default(30);
            $table->timestamp('archived_at')->nullable();
        });
        Schema::create('platform_subscription_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('subscription_plan_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name', 255);
            $table->string('kind', 30);
            $table->string('request_key', 32)->nullable()->unique();
            $table->string('request_hash', 64)->nullable();
            $table->unsignedBigInteger('amount_minor')->default(0);
            $table->string('reference', 120)->nullable();
            $table->string('reference_hash', 64)->nullable()->unique();
            $table->string('notes', 1000)->nullable();
            $table->json('before_snapshot')->nullable();
            $table->json('after_snapshot');
            $table->timestamp('created_at');
            $table->index(['tenant_id', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('platform_subscription_events');
        Schema::table('subscription_plans', fn (Blueprint $table) => $table->dropColumn(['price_minor', 'billing_days', 'archived_at']));
    }
};
