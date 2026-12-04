<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_plans', function (Blueprint $t) {
            $t->string('code')->nullable()->index();
            $t->unsignedInteger('version')->default(1);
            $t->json('features')->nullable();
            $t->unsignedInteger('ai_daily_limit')->default(0);
            $t->boolean('published')->default(false);
            $t->boolean('recommended')->default(false);
        });
        Schema::table('tenants', function (Blueprint $t) {
            $t->boolean('is_sandbox')->default(false)->index();
        });
        Schema::table('tenant_subscriptions', function (Blueprint $t) {
            $t->foreignId('next_plan_id')->nullable()->constrained('subscription_plans');
        });
        Schema::create('platform_settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->json('value');
            $t->timestamps();
        });
        Schema::create('platform_audits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action');
            $t->json('details');
            $t->timestamp('created_at')->index();
        });
        Schema::create('platform_announcements', function (Blueprint $t) {
            $t->id();
            $t->string('title', 160);
            $t->text('body');
            $t->string('level', 20);
            $t->string('audience', 20);
            $t->timestamp('starts_at');
            $t->timestamp('ends_at')->nullable();
            $t->boolean('enabled')->default(true);
            $t->timestamps();
        });
        Schema::create('gateway_accounts', function (Blueprint $t) {
            $t->foreignId('tenant_id')->primary()->constrained()->cascadeOnDelete();
            $t->string('business_id')->nullable()->unique();
            $t->string('status')->default('not_connected');
            $t->text('onboarding_url')->nullable();
            $t->json('channels')->nullable();
            $t->timestamps();
        });
        Schema::create('gateway_payments', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('tenant_id')->constrained();
            $t->foreignId('plan_id')->nullable()->constrained('subscription_plans');
            $t->foreignId('order_id')->nullable()->constrained('sales_orders');
            $t->string('business_id');
            $t->string('provider_id')->nullable()->unique();
            $t->string('request_key', 32);
            $t->string('request_hash', 64);
            $t->string('purpose', 20);
            $t->string('status', 20)->default('created');
            $t->unsignedBigInteger('amount_minor');
            $t->string('currency', 3)->default('IDR');
            $t->text('checkout_url')->nullable();
            $t->json('snapshot');
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
            $t->unique(['tenant_id', 'request_key']);
            $t->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        foreach (['gateway_payments', 'gateway_accounts', 'platform_announcements', 'platform_audits', 'platform_settings'] as $table) {
            Schema::dropIfExists($table);
        }Schema::table('tenant_subscriptions', fn (Blueprint $t) => $t->dropConstrainedForeignId('next_plan_id'));
        Schema::table('tenants', fn (Blueprint $t) => $t->dropColumn('is_sandbox'));
        Schema::table('subscription_plans', fn (Blueprint $t) => $t->dropColumn(['code', 'version', 'features', 'ai_daily_limit', 'published', 'recommended']));
    }
};
