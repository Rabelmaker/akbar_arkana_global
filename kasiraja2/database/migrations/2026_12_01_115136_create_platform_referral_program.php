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
        Schema::table('platform_cash_entries', fn (Blueprint $table) => $table->string('source', 20)->default('manual'));
        Schema::create('referral_codes', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 120);
            $table->foreignId('referrer_tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->foreignId('referrer_user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('rate_bps');
            $table->boolean('is_demo')->default(false);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });
        Schema::create('tenant_referrals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('referral_code_id')->constrained()->restrictOnDelete();
            $table->string('code_snapshot', 32);
            $table->unsignedInteger('rate_bps');
            $table->boolean('is_demo');
            $table->timestamp('created_at');
        });
        Schema::create('referral_commissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('tenant_referral_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('platform_subscription_event_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('source_amount_minor');
            $table->unsignedBigInteger('amount_minor');
            $table->string('status', 16)->default('pending');
            $table->boolean('is_demo');
            $table->foreignId('cash_entry_id')->nullable()->unique()->constrained('platform_cash_entries')->restrictOnDelete();
            $table->string('payout_request_key', 32)->nullable()->unique();
            $table->string('payout_hash', 64)->nullable();
            $table->string('reference', 120)->nullable();
            $table->string('reference_hash', 64)->nullable()->unique();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('paid_by_name')->nullable();
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason', 255)->nullable();
            $table->timestamp('created_at');
            $table->index(['is_demo', 'status', 'id']);
        });
        Schema::create('referral_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('referral_code_id')->constrained()->restrictOnDelete();
            $table->foreignId('commission_id')->nullable()->constrained('referral_commissions')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name');
            $table->string('action', 40);
            $table->json('before_snapshot')->nullable();
            $table->json('after_snapshot');
            $table->string('reason', 255)->nullable();
            $table->timestamp('created_at');
            $table->index(['referral_code_id', 'id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('referral_events');
        Schema::dropIfExists('referral_commissions');
        Schema::dropIfExists('tenant_referrals');
        Schema::dropIfExists('referral_codes');
        Schema::table('platform_cash_entries', fn (Blueprint $table) => $table->dropColumn('source'));
    }
};
